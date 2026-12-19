<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostTagTest extends TestCase
{
    use RefreshDatabase;

    protected User $member;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = User::factory()->create();
        $this->category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
    }

    /**
     * @param  array<int, string>  $tags
     */
    protected function publish(array $tags): int
    {
        return $this->postJson('/api/posts', [
            'title' => 'The expanding universe',
            'content' => 'A long enough discussion of cosmic origins.',
            'category_id' => $this->category->id,
            'tags' => $tags,
        ])->assertCreated()->json('data.id');
    }

    public function test_tags_are_cleaned_saved_and_returned_with_the_post(): void
    {
        Sanctum::actingAs($this->member);

        $id = $this->publish(['#Cosmology', '  big   bang ', 'cosmology', '']);

        $this->getJson("/api/posts/{$id}")->assertJsonPath('data.tags', ['Cosmology', 'big bang']);
        $this->getJson('/api/posts')->assertJsonPath('data.data.0.tags', ['Cosmology', 'big bang']);
        $this->assertSame(2, Tag::count());

        // A second post reuses the existing tag instead of creating a duplicate.
        $this->publish(['COSMOLOGY']);
        $this->assertSame(2, Tag::count());
    }

    public function test_author_can_replace_or_clear_tags_when_editing(): void
    {
        Sanctum::actingAs($this->member);
        $id = $this->publish(['Cosmology']);

        $this->putJson("/api/posts/{$id}", ['tags' => ['Origins', 'Time']])->assertOk();
        $this->assertSame(['Origins', 'Time'], Post::find($id)->tags()->orderBy('name')->pluck('name')->all());

        $this->putJson("/api/posts/{$id}", ['tags' => []])->assertOk();
        $this->assertSame(0, Post::find($id)->tags()->count());

        // A multipart edit form cannot send an empty array, so it sends an empty field to clear the tags.
        $this->putJson("/api/posts/{$id}", ['tags' => ['Origins']])->assertOk();
        $this->post("/api/posts/{$id}", ['tags' => ''], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, Post::find($id)->tags()->count());
    }

    public function test_posts_are_searchable_by_tag_and_tag_count_is_limited(): void
    {
        Sanctum::actingAs($this->member);
        $id = $this->publish(['Singularity']);

        $this->getJson('/api/posts/search?q=singularity')->assertJsonPath('data.data.0.id', $id);

        $this->postJson('/api/posts', [
            'title' => 'Too many tags', 'content' => 'A long enough discussion here.', 'category_id' => $this->category->id,
            'tags' => ['a1', 'a2', 'a3', 'a4', 'a5', 'a6'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['tags']);
    }
}
