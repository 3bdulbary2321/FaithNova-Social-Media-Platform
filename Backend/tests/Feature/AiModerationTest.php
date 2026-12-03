<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModerationSetting;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ModerationNotice;
use App\Notifications\PostFlaggedByAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiModerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $moderator;

    protected User $member;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test', 'services.gemini.fallback_models' => 'gemini-backup']);
        Http::preventStrayRequests();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->moderator = User::factory()->create(['role' => 'moderator']);
        $this->member = User::factory()->create(['role' => 'user']);
        $this->category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
    }

    protected function fakeGeminiScore(int $score, string $reason = 'Because.'): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiBody($score, $reason))]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function geminiBody(int $score, string $reason = 'Because.'): array
    {
        return [
            'candidates' => [[
                'content' => ['parts' => [['text' => json_encode(['score' => $score, 'reason' => $reason])]]],
                'finishReason' => 'STOP',
            ]],
        ];
    }

    protected function createPostAsMember(): TestResponse
    {
        Sanctum::actingAs($this->member);

        return $this->postJson('/api/posts', [
            'title' => 'Cheap sneakers',
            'content' => 'Buy now at my shop.',
            'category_id' => $this->category->id,
        ]);
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function scoreOutcomes(): array
    {
        return [
            'score 50 is removed' => [50, 'rejected', 'remove'],
            'score 95 is removed' => [95, 'rejected', 'remove'],
            'score 40 is held' => [40, 'pending', 'review'],
            'score 49 is held' => [49, 'pending', 'review'],
            'score 39 is published' => [39, 'published', 'allow'],
        ];
    }

    #[DataProvider('scoreOutcomes')]
    public function test_new_posts_are_handled_by_score(int $score, string $expectedStatus, string $expectedOutcome): void
    {
        Notification::fake();
        $this->fakeGeminiScore($score, 'Advertising unrelated to the community.');

        $response = $this->createPostAsMember()->assertCreated()
            ->assertJsonPath('data.status', $expectedStatus)
            ->assertJsonPath('moderation.outcome', $expectedOutcome)
            ->assertJsonMissingPath('data.ai_score');

        $post = Post::findOrFail($response->json('data.id'));
        $this->assertSame($score, $post->ai_score);
        $this->assertNotNull($post->ai_checked_at);

        if ($expectedOutcome === 'allow') {
            Notification::assertNothingSent();

            return;
        }

        Notification::assertSentTo([$this->admin, $this->moderator], PostFlaggedByAi::class,
            fn (PostFlaggedByAi $notification) => $notification->outcome === $expectedOutcome && $notification->post->is($post));
        Notification::assertSentTo($this->member, ModerationNotice::class);
    }

    public function test_the_prompt_contains_the_policy_and_post_but_no_account_data(): void
    {
        Notification::fake();
        $this->fakeGeminiScore(10);
        ModerationSetting::current()->update(['policy' => 'Only astronomy please.']);

        $this->createPostAsMember()->assertCreated();

        Http::assertSent(function (Request $request) {
            $prompt = data_get($request->data(), 'contents.0.parts.0.text');

            return str_contains($request->url(), 'models/gemini-test:generateContent')
                && $request->header('x-goog-api-key')[0] === 'test-key'
                && str_contains($prompt, 'Only astronomy please.')
                && str_contains($prompt, 'Cheap sneakers')
                && ! str_contains($prompt, $this->member->email)
                && ! str_contains($prompt, $this->member->name);
        });
    }

    public function test_admin_thresholds_change_the_outcome(): void
    {
        Notification::fake();
        ModerationSetting::current()->update(['delete_threshold' => 80, 'review_threshold' => 60]);
        $this->fakeGeminiScore(70);

        $this->createPostAsMember()->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    public function test_post_stays_published_when_gemini_fails(): void
    {
        Notification::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403)]);

        $response = $this->createPostAsMember()->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('moderation.outcome', 'error');

        $post = Post::findOrFail($response->json('data.id'));
        $this->assertNull($post->ai_score);
        $this->assertStringContainsString('Quota exceeded', $post->ai_reason);
        Notification::assertNothingSent();
    }

    public function test_slow_gemini_hides_the_post_and_finishes_the_check_after_the_response(): void
    {
        Notification::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->pushFailedConnection('Operation timed out')
            ->push($this->geminiBody(12, 'On topic.'))]);

        $response = $this->createPostAsMember()->assertCreated()
            ->assertJsonPath('moderation.outcome', 'checking')
            ->assertJsonPath('data.status', 'pending');

        // The follow-up check runs when the request terminates and restores the post.
        $post = Post::findOrFail($response->json('data.id'));
        $this->assertSame('published', $post->status);
        $this->assertSame(12, $post->ai_score);
        Notification::assertNothingSent();
    }

    public function test_post_waits_for_a_moderator_when_the_background_check_also_fails(): void
    {
        Notification::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection('Operation timed out')]);

        $response = $this->createPostAsMember()->assertCreated()->assertJsonPath('moderation.outcome', 'checking');

        $post = Post::findOrFail($response->json('data.id'));
        $this->assertSame('pending', $post->status);
        $this->assertNull($post->ai_score);
        Notification::assertSentTo($this->admin, PostFlaggedByAi::class, fn (PostFlaggedByAi $n) => $n->outcome === 'review');
    }

    public function test_overloaded_model_falls_back_to_the_next_model(): void
    {
        Notification::fake();
        Sleep::fake();
        Http::fake([
            'generativelanguage.googleapis.com/*/models/gemini-test:*' => Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503),
            'generativelanguage.googleapis.com/*/models/gemini-backup:*' => Http::response($this->geminiBody(8, 'On topic.')),
        ]);

        $response = $this->createPostAsMember()->assertCreated()
            ->assertJsonPath('moderation.outcome', 'allow')
            ->assertJsonPath('data.status', 'published');

        $this->assertSame(8, Post::findOrFail($response->json('data.id'))->ai_score);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'models/gemini-backup:generateContent'));
    }

    public function test_post_waits_for_a_moderator_when_every_model_is_overloaded(): void
    {
        Notification::fake();
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'High demand.']], 503)]);

        $response = $this->createPostAsMember()->assertCreated()->assertJsonPath('moderation.outcome', 'checking');

        $post = Post::findOrFail($response->json('data.id'));
        $this->assertSame('pending', $post->status);
        $this->assertStringContainsString('Also tried: gemini-backup', $post->ai_reason);
    }

    public function test_failed_recheck_leaves_the_post_untouched(): void
    {
        $post = Post::forceCreate([
            'user_id' => $this->member->id,
            'category_id' => $this->category->id,
            'title' => 'Published earlier',
            'content' => 'Body',
            'status' => 'published',
            'ai_checked_at' => now(),
        ]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection('Operation timed out')]);

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->postJson("/api/moderation/ai/posts/{$post->id}/rescan")->assertStatus(502);

        $this->assertSame('published', $post->fresh()->status);
    }

    public function test_content_gemini_refuses_to_read_is_held_for_review(): void
    {
        Notification::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);

        $this->createPostAsMember()->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    public function test_staff_posts_and_disabled_moderation_skip_the_ai(): void
    {
        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->postJson('/api/posts', ['title' => 'Notice', 'content' => 'Staff text', 'category_id' => $this->category->id])
            ->assertCreated()->assertJsonPath('moderation.outcome', 'skipped');

        ModerationSetting::current()->update(['ai_enabled' => false]);
        $this->createPostAsMember()->assertCreated()->assertJsonPath('moderation.outcome', 'skipped');

        Http::assertNothingSent();
    }

    public function test_editing_a_post_is_checked_again_and_authors_cannot_change_status(): void
    {
        Notification::fake();
        $post = Post::create([
            'user_id' => $this->member->id,
            'category_id' => $this->category->id,
            'title' => 'Held post',
            'content' => 'Body',
            'status' => 'pending',
        ]);
        $this->fakeGeminiScore(90);

        Sanctum::actingAs($this->member);
        $this->putJson("/api/posts/{$post->id}", ['content' => 'Now it is spam', 'status' => 'published'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_only_admins_can_change_settings_and_thresholds_must_be_ordered(): void
    {
        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->getJson('/api/moderation/ai/settings')->assertOk()
            ->assertJsonPath('data.delete_threshold', 50)
            ->assertJsonPath('data.review_threshold', 40)
            ->assertJsonPath('data.gemini_configured', true);
        $this->putJson('/api/moderation/ai/settings', ['delete_threshold' => 70])->assertForbidden();

        Sanctum::actingAs($this->admin, [User::STAFF_TOKEN_ABILITY]);
        $this->putJson('/api/moderation/ai/settings', ['delete_threshold' => 30])->assertUnprocessable();
        $this->putJson('/api/moderation/ai/settings', ['delete_threshold' => 70, 'review_threshold' => 55, 'policy' => 'Be kind.'])
            ->assertOk()
            ->assertJsonPath('data.delete_threshold', 70)
            ->assertJsonPath('data.policy', 'Be kind.');

        Sanctum::actingAs($this->member);
        $this->getJson('/api/moderation/ai/settings')->assertForbidden();
    }

    public function test_moderator_can_approve_or_delete_a_flagged_post(): void
    {
        Notification::fake();
        $make = fn (string $status) => Post::forceCreate([
            'user_id' => $this->member->id,
            'category_id' => $this->category->id,
            'title' => 'Flagged',
            'content' => 'Body',
            'status' => $status,
            'ai_score' => 45,
            'ai_reason' => 'Borderline',
            'ai_checked_at' => now(),
        ]);
        $held = $make('pending');
        $removed = $make('rejected');

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->getJson('/api/moderation/ai/posts?filter=review')->assertOk()
            ->assertJsonPath('data.data.0.id', $held->id)
            ->assertJsonPath('data.data.0.ai_score', 45)
            ->assertJsonPath('counts.review', 1)
            ->assertJsonPath('counts.removed', 1);

        $this->postJson("/api/moderation/ai/posts/{$held->id}/decision", ['action' => 'approve'])->assertOk();
        $this->assertSame('published', $held->fresh()->status);
        Notification::assertSentTo($this->member, ModerationNotice::class, fn (ModerationNotice $n) => $n->kind === 'content_approved');

        $this->postJson("/api/moderation/ai/posts/{$removed->id}/decision", ['action' => 'delete'])->assertOk();
        $this->assertModelMissing($removed);
    }

    public function test_passed_filter_lists_only_posts_the_ai_let_through(): void
    {
        $make = fn (string $status, ?int $score) => Post::forceCreate([
            'user_id' => $this->member->id,
            'category_id' => $this->category->id,
            'title' => 'Checked',
            'content' => 'Body',
            'status' => $status,
            'ai_score' => $score,
            'ai_reason' => 'Reason',
            'ai_checked_at' => now(),
        ]);
        $passed = $make('published', 15);
        $make('published', 45);
        $make('published', null);
        $make('pending', 20);

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->getJson('/api/moderation/ai/posts?filter=passed')->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $passed->id)
            ->assertJsonPath('counts.passed', 1);
    }

    public function test_test_endpoint_scores_sample_text_without_saving(): void
    {
        $this->fakeGeminiScore(45, 'Possibly off-topic.');

        Sanctum::actingAs($this->moderator, [User::STAFF_TOKEN_ABILITY]);
        $this->postJson('/api/moderation/ai/test', ['content' => 'What do you think about football?'])
            ->assertOk()
            ->assertJsonPath('data.score', 45)
            ->assertJsonPath('data.outcome', 'review');

        $this->assertSame(0, Post::count());
    }
}
