<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommunityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected User $author;

    protected User $reader;

    protected Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['name' => 'Author Ana']);
        $this->reader = User::factory()->create(['name' => 'Reader Rami']);
        $category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
        $this->post = Post::create(['user_id' => $this->author->id, 'category_id' => $category->id, 'title' => 'On time', 'content' => 'Body text', 'status' => 'published']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function notificationsOf(User $user): array
    {
        return $user->notifications()->get()->pluck('data')->all();
    }

    public function test_post_author_hears_about_comments_and_comment_authors_about_replies(): void
    {
        Sanctum::actingAs($this->reader);
        $commentId = $this->postJson("/api/posts/{$this->post->id}/comments", ['content' => 'Great question'])->assertCreated()->json('data.id');

        $notice = $this->notificationsOf($this->author)[0];
        $this->assertSame('comment', $notice['kind']);
        $this->assertSame('Reader Rami commented on “On time”', $notice['title']);
        $this->assertSame(['id' => $this->reader->id, 'name' => 'Reader Rami', 'username' => $this->reader->username, 'avatar' => null], $notice['sender']);
        $this->assertSame($this->post->id, $notice['post_id']);

        // The author replies: the commenter is told, and nobody is told about their own action.
        Sanctum::actingAs($this->author);
        $this->postJson("/api/posts/{$this->post->id}/comments", ['content' => 'Thank you', 'parent_id' => $commentId])->assertCreated();

        $this->assertSame('reply', $this->notificationsOf($this->reader)[0]['kind']);
        $this->assertCount(1, $this->notificationsOf($this->author));
    }

    public function test_likes_and_follows_notify_once_even_when_toggled(): void
    {
        $comment = Comment::create(['post_id' => $this->post->id, 'user_id' => $this->author->id, 'content' => 'My own note']);
        Sanctum::actingAs($this->reader);

        foreach (range(1, 3) as $attempt) {
            $this->postJson("/api/posts/{$this->post->id}/reactions", ['type' => 'like']);
            $this->postJson("/api/comments/{$comment->id}/like");
            $this->postJson("/api/users/{$this->author->id}/follow");
        }
        $this->postJson("/api/posts/{$this->post->id}/reactions", ['type' => 'insightful']);

        $kinds = collect($this->notificationsOf($this->author))->pluck('kind')->sort()->values()->all();
        $this->assertSame(['comment_like', 'follow', 'reaction', 'reaction'], $kinds);
        $this->assertContains('Reader Rami found your post insightful', collect($this->notificationsOf($this->author))->pluck('title'));
    }

    public function test_members_are_not_notified_about_their_own_activity(): void
    {
        Sanctum::actingAs($this->author);
        $this->postJson("/api/posts/{$this->post->id}/reactions", ['type' => 'like']);
        $this->postJson("/api/posts/{$this->post->id}/comments", ['content' => 'Adding context'])->assertCreated();

        $this->assertSame([], $this->notificationsOf($this->author));
    }
}
