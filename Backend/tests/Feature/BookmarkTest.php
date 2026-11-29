<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookmarkTest extends TestCase
{
    use RefreshDatabase;

    protected User $member;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = User::factory()->create(['role' => 'user']);
        $this->category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
    }

    protected function makePost(string $status = 'published'): Post
    {
        return Post::create([
            'user_id' => User::factory()->create()->id,
            'category_id' => $this->category->id,
            'title' => 'On contingency',
            'content' => 'Body text',
            'status' => $status,
        ]);
    }

    public function test_member_can_save_list_and_unsave_posts(): void
    {
        $first = $this->makePost();
        $second = $this->makePost();
        Sanctum::actingAs($this->member);

        $this->postJson("/api/posts/{$first->id}/bookmark")->assertOk()->assertJsonPath('bookmarked', true);
        $this->postJson("/api/posts/{$second->id}/bookmark")->assertOk();
        $this->postJson("/api/posts/{$second->id}/bookmark")->assertOk();

        $this->getJson('/api/bookmarks')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.author.id', $second->user_id)
            ->assertJsonPath('data.1.id', $first->id);

        $this->deleteJson("/api/posts/{$second->id}/bookmark")->assertOk()->assertJsonPath('bookmarked', false);

        $this->getJson('/api/bookmarks')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
    }

    public function test_saved_posts_are_private_to_each_member(): void
    {
        $post = $this->makePost();
        $this->member->bookmarkedPosts()->attach($post);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/bookmarks')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unpublished_posts_cannot_be_saved_and_drop_out_of_the_list(): void
    {
        $pending = $this->makePost('pending');
        $later = $this->makePost();
        Sanctum::actingAs($this->member);

        $this->postJson("/api/posts/{$pending->id}/bookmark")->assertNotFound();

        $this->postJson("/api/posts/{$later->id}/bookmark")->assertOk();
        $later->update(['status' => 'rejected']);
        $this->getJson('/api/bookmarks')->assertJsonCount(0, 'data');
    }

    public function test_saving_requires_authentication(): void
    {
        $post = $this->makePost();

        $this->getJson('/api/bookmarks')->assertUnauthorized();
        $this->postJson("/api/posts/{$post->id}/bookmark")->assertUnauthorized();
    }
}
