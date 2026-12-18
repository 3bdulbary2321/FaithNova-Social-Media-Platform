<?php

namespace Tests\Feature;

use App\Events\RealtimeUpdate;
use App\Models\Category;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TopicManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), [User::STAFF_TOKEN_ABILITY]);
    }

    public function test_an_admin_adds_a_topic_and_every_visitor_sees_it_live(): void
    {
        Event::fake([RealtimeUpdate::class]);

        $this->postJson('/api/categories', ['name' => 'Quantum Biology', 'description' => 'Life at the smallest scales.'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'quantum-biology');

        $this->getJson('/api/categories')->assertJsonPath('data.0.name', 'Quantum Biology');
        Event::assertDispatched(RealtimeUpdate::class, fn (RealtimeUpdate $event) => $event->channel->name === 'feed' && $event->type === 'categories.changed');
        Event::assertDispatched(RealtimeUpdate::class, fn (RealtimeUpdate $event) => $event->channel->name === 'private-moderation' && $event->type === 'categories.changed');
    }

    public function test_duplicate_topic_names_and_web_addresses_are_rejected_clearly(): void
    {
        Category::create(['name' => 'Physics', 'slug' => 'physics']);

        $this->postJson('/api/categories', ['name' => 'Physics'])->assertJsonValidationErrors(['name' => 'already exists']);
        $this->postJson('/api/categories', ['name' => 'Physics!'])->assertJsonValidationErrors(['slug' => '/topics/physics']);
        $this->postJson('/api/categories', ['name' => '!!!'])->assertJsonValidationErrors(['slug' => 'letter or number']);
    }

    public function test_renaming_a_topic_keeps_its_web_address(): void
    {
        $topic = Category::create(['name' => 'Astronomy', 'slug' => 'astronomy']);
        Category::create(['name' => 'Physics', 'slug' => 'physics']);

        $this->putJson("/api/categories/{$topic->id}", ['name' => 'Astronomy & Cosmology', 'description' => 'Stars and beyond.'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'astronomy');
        $this->putJson("/api/categories/{$topic->id}", ['name' => 'Physics'])->assertJsonValidationErrors(['name']);
    }

    public function test_deleting_a_topic_removes_its_posts_and_tells_each_author_once(): void
    {
        Event::fake([RealtimeUpdate::class]);
        Storage::fake('public');
        Storage::disk('public')->put('posts/cell.jpg', 'image');

        $topic = Category::create(['name' => 'Biology', 'slug' => 'biology']);
        $other = Category::create(['name' => 'Geology', 'slug' => 'geology']);
        $author = User::factory()->create();
        $published = Post::create(['user_id' => $author->id, 'category_id' => $topic->id, 'title' => 'Cells', 'content' => 'Body', 'status' => 'published']);
        $pending = Post::create(['user_id' => $author->id, 'category_id' => $topic->id, 'title' => 'DNA', 'content' => 'Body', 'status' => 'pending']);
        $kept = Post::create(['user_id' => $author->id, 'category_id' => $other->id, 'title' => 'Rocks', 'content' => 'Body', 'status' => 'published']);
        $published->media()->create(['file_path' => 'posts/cell.jpg', 'media_type' => 'image']);
        $report = Report::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => Post::class, 'reportable_id' => $published->id, 'reason' => 'Spam', 'status' => 'pending']);

        $this->deleteJson("/api/categories/{$topic->id}")->assertOk()->assertJsonPath('deleted_posts_count', 2);

        $this->assertModelMissing($topic);
        $this->assertModelMissing($published);
        $this->assertModelMissing($pending);
        $this->assertModelExists($kept);
        Storage::disk('public')->assertMissing('posts/cell.jpg');
        $this->assertSame('reviewed', $report->fresh()->status);
        $this->assertCount(1, $author->notifications);
        $this->assertStringContainsString('your 2 posts', $author->notifications->first()->data['body']);
        Event::assertDispatched(RealtimeUpdate::class, fn (RealtimeUpdate $event) => $event->type === 'post.removed' && $event->payload['post_id'] === $published->id);
    }

    public function test_moderators_can_delete_topics_but_not_add_or_edit_them(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'moderator']), [User::STAFF_TOKEN_ABILITY]);
        $topic = Category::create(['name' => 'Biology', 'slug' => 'biology']);
        Post::create(['user_id' => User::factory()->create()->id, 'category_id' => $topic->id, 'title' => 'Cells', 'content' => 'Body', 'status' => 'published']);

        $this->postJson('/api/categories', ['name' => 'Chemistry'])->assertForbidden();
        $this->putJson("/api/categories/{$topic->id}", ['name' => 'Life Sciences'])->assertForbidden();

        $this->deleteJson("/api/categories/{$topic->id}")->assertOk();
        $this->assertModelMissing($topic);
    }

    public function test_regular_members_cannot_delete_topics(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $topic = Category::create(['name' => 'Biology', 'slug' => 'biology']);

        $this->deleteJson("/api/categories/{$topic->id}")->assertForbidden();
        $this->assertModelExists($topic);
    }
}
