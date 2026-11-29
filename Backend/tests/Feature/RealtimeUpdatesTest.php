<?php

namespace Tests\Feature;

use App\Events\RealtimeUpdate;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ModerationNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RealtimeUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected User $moderator;

    protected User $member;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create(['role' => 'moderator']);
        $this->member = User::factory()->create(['role' => 'user']);
        $this->category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
    }

    protected function makePost(string $status = 'published', ?User $author = null): Post
    {
        return Post::create([
            'user_id' => ($author ?? $this->member)->id,
            'category_id' => $this->category->id,
            'title' => 'On contingency',
            'content' => 'Body text',
            'status' => $status,
        ]);
    }

    /**
     * Assert an update of the given type went out on the given channel, optionally checking its payload.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function assertPushed(string $channel, string $type, array $payload = []): void
    {
        Event::assertDispatched(RealtimeUpdate::class, function (RealtimeUpdate $event) use ($channel, $type, $payload) {
            return $event->channel->name === $channel
                && $event->type === $type
                && array_intersect_assoc($payload, $event->payload) === $payload;
        });
    }

    protected function assertNotPushed(string $channel, string $type): void
    {
        Event::assertNotDispatched(RealtimeUpdate::class, fn (RealtimeUpdate $event) => $event->channel->name === $channel && $event->type === $type);
    }

    public function test_post_lifecycle_updates_the_feed_and_the_moderation_dashboard(): void
    {
        Event::fake([RealtimeUpdate::class]);

        $pending = $this->makePost('pending');
        $this->assertNotPushed('feed', 'post.published');
        $this->assertPushed('private-moderation', 'posts.changed', ['post_id' => $pending->id]);

        $pending->update(['status' => 'published']);
        $this->assertPushed('feed', 'post.published', ['post_id' => $pending->id]);

        $pending->update(['title' => 'A sharper title']);
        $this->assertPushed('feed', 'post.updated', ['post_id' => $pending->id]);

        $pending->update(['status' => 'rejected']);
        $this->assertPushed('feed', 'post.removed', ['post_id' => $pending->id]);
    }

    public function test_reactions_and_comments_push_fresh_counts(): void
    {
        $post = $this->makePost();
        Event::fake([RealtimeUpdate::class]);
        Sanctum::actingAs($this->member);

        $this->postJson("/api/posts/{$post->id}/reactions", ['type' => 'insightful'])->assertOk();
        $this->assertPushed('feed', 'post.reacted', ['post_id' => $post->id, 'likes_count' => 0, 'insightfuls_count' => 1]);

        $this->postJson("/api/posts/{$post->id}/comments", ['content' => 'Thoughtful reply'])->assertCreated();
        $this->assertPushed('feed', 'comment.changed', ['post_id' => $post->id, 'comments_count' => 1]);
    }

    public function test_a_new_report_reaches_the_dashboard_and_the_staff_bell(): void
    {
        $post = $this->makePost();
        Event::fake([RealtimeUpdate::class]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reports', ['reportable_type' => 'post', 'reportable_id' => $post->id, 'reason' => 'Spam'])->assertCreated();

        $this->assertPushed('private-moderation', 'reports.changed', ['status' => 'pending']);
        $this->assertPushed("private-App.Models.User.{$this->moderator->id}", 'notification.created', ['kind' => 'report']);
    }

    public function test_moderation_actions_reach_the_member_right_away(): void
    {
        Event::fake([RealtimeUpdate::class]);

        $this->member->notify(new ModerationNotice(title: 'Heads up', body: 'Please cite sources.', sender: $this->moderator));
        $this->assertPushed("private-App.Models.User.{$this->member->id}", 'notification.created');

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->postJson("/api/moderation/users/{$this->member->id}/block", ['reason' => 'Spam'])->assertOk();

        $this->assertPushed("private-App.Models.User.{$this->member->id}", 'account.blocked', ['reason' => 'Spam']);
        $this->assertPushed('private-moderation', 'users.changed', ['user_id' => $this->member->id]);
    }

    public function test_follows_and_saved_posts_push_updates(): void
    {
        $post = $this->makePost(author: $this->moderator);
        Event::fake([RealtimeUpdate::class]);
        Sanctum::actingAs($this->member);

        $this->postJson("/api/users/{$this->moderator->id}/follow")->assertOk();
        $this->assertPushed('feed', 'user.follows', ['user_id' => $this->moderator->id, 'followers_count' => 1, 'follower_id' => $this->member->id, 'following_count' => 1]);

        $this->postJson("/api/posts/{$post->id}/bookmark")->assertOk();
        $this->assertPushed("private-App.Models.User.{$this->member->id}", 'bookmarks.changed', ['post_id' => $post->id, 'bookmarked' => true]);
    }

    public function test_private_channels_admit_only_the_right_people(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $authorise = fn (string $channel) => $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);

        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-moderation'])->assertUnauthorized();

        Sanctum::actingAs($this->member);
        $authorise('private-moderation')->assertForbidden();
        $authorise("private-App.Models.User.{$this->member->id}")->assertOk()->assertJsonStructure(['auth']);
        $authorise("private-App.Models.User.{$this->moderator->id}")->assertForbidden();

        // Staff signed in with only a password (no authenticator code) do not get the live moderation feed.
        Sanctum::actingAs($this->moderator, User::MEMBER_TOKEN_ABILITIES);
        $authorise('private-moderation')->assertForbidden();

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $authorise('private-moderation')->assertOk()->assertJsonStructure(['auth']);
    }
}
