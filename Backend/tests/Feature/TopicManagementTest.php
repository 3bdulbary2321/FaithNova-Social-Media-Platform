<?php

namespace Tests\Feature;

use App\Events\RealtimeUpdate;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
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

    public function test_a_topic_with_posts_cannot_be_deleted_but_an_empty_one_can(): void
    {
        $used = Category::create(['name' => 'Biology', 'slug' => 'biology']);
        $empty = Category::create(['name' => 'Geology', 'slug' => 'geology']);
        $post = Post::create(['user_id' => User::factory()->create()->id, 'category_id' => $used->id, 'title' => 'Cells', 'content' => 'Body', 'status' => 'pending']);

        $this->deleteJson("/api/categories/{$used->id}")->assertStatus(422)->assertJsonPath('posts_count', 1);
        $this->assertModelExists($post);

        $this->deleteJson("/api/categories/{$empty->id}")->assertOk();
        $this->assertModelMissing($empty);
    }

    public function test_moderators_cannot_change_topics(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'moderator']), [User::STAFF_TOKEN_ABILITY]);

        $this->postJson('/api/categories', ['name' => 'Chemistry'])->assertForbidden();
    }
}
