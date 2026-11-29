<?php

namespace Tests\Feature;

use App\Events\RealtimeUpdate;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentLikeTest extends TestCase
{
    use RefreshDatabase;

    protected Post $post;

    protected Comment $comment;

    protected Comment $reply;

    protected function setUp(): void
    {
        parent::setUp();

        $author = User::factory()->create();
        $category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
        $this->post = Post::create(['user_id' => $author->id, 'category_id' => $category->id, 'title' => 'On time', 'content' => 'Body text', 'status' => 'published']);
        $this->comment = Comment::create(['post_id' => $this->post->id, 'user_id' => $author->id, 'content' => 'First thought']);
        $this->reply = Comment::create(['post_id' => $this->post->id, 'user_id' => $author->id, 'parent_id' => $this->comment->id, 'content' => 'A reply']);
    }

    public function test_member_can_like_and_unlike_a_comment_and_everyone_is_told(): void
    {
        Event::fake([RealtimeUpdate::class]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/comments/{$this->comment->id}/like")->assertOk()->assertJson(['liked' => true, 'likes_count' => 1]);
        Event::assertDispatched(RealtimeUpdate::class, fn (RealtimeUpdate $event) => $event->type === 'comment.liked'
            && $event->payload === ['post_id' => $this->post->id, 'comment_id' => $this->comment->id, 'likes_count' => 1]);

        $this->postJson("/api/comments/{$this->comment->id}/like")->assertOk()->assertJson(['liked' => false, 'likes_count' => 0]);
    }

    public function test_post_discussion_reports_like_counts_and_the_viewers_own_likes(): void
    {
        $fan = User::factory()->create();
        $this->comment->likers()->attach([$fan->id, User::factory()->create()->id]);
        $this->reply->likers()->attach($fan->id);

        $this->getJson("/api/posts/{$this->post->id}")
            ->assertJsonPath('data.comments.0.likes_count', 2)
            ->assertJsonPath('data.comments.0.liked', false)
            ->assertJsonPath('data.comments.0.replies.0.likes_count', 1);

        Sanctum::actingAs($fan);
        $this->getJson("/api/posts/{$this->post->id}")
            ->assertJsonPath('data.comments.0.liked', true)
            ->assertJsonPath('data.comments.0.replies.0.liked', true);
    }

    public function test_comments_on_unpublished_posts_cannot_be_liked_and_guests_cannot_like(): void
    {
        $this->postJson("/api/comments/{$this->comment->id}/like")->assertUnauthorized();

        $this->post->update(['status' => 'rejected']);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/comments/{$this->comment->id}/like")->assertNotFound();
    }
}
