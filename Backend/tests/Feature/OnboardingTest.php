<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Notifications\RegistrationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function answers(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Curious Reader',
            'username' => 'Curious_Reader',
            'interests' => [Category::firstOrCreate(['slug' => 'astronomy'], ['name' => 'Astronomy'])->id],
            'institution' => 'University of Baghdad',
            'referral_source' => 'friend',
            'bio' => 'I love big questions.',
        ], $overrides);
    }

    public function test_new_accounts_need_onboarding_until_the_welcome_questions_are_answered(): void
    {
        Notification::fake();
        $this->postJson('/api/auth/register', [
            'name' => 'New Member',
            'username' => 'new_member',
            'email' => 'new@example.com',
            'password' => 'password123',
            'institution' => 'Al-Mustansiriya University',
        ])->assertStatus(202);
        $code = Notification::sent(new AnonymousNotifiable, RegistrationCode::class)->last()->code;

        $this->postJson('/api/auth/register/verify', ['email' => 'new@example.com', 'code' => $code])->assertCreated()->assertJsonPath('user.needs_onboarding', true)->assertJsonPath('user.institution', 'Al-Mustansiriya University');

        $member = User::factory()->create();
        $this->actingAs($member)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.needs_onboarding', false);
    }

    public function test_a_member_completes_onboarding_with_their_profile_and_interests(): void
    {
        Storage::fake('public');
        $member = User::factory()->notOnboarded()->create(['username' => 'member_x8k2']);
        $physics = Category::create(['name' => 'Physics', 'slug' => 'physics']);
        $answers = $this->answers(['avatar' => UploadedFile::fake()->image('me.png')]);
        $answers['interests'][] = $physics->id;

        $response = $this->actingAs($member)->post('/api/user/onboarding', $answers, ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('user.username', 'curious_reader')
            ->assertJsonPath('user.needs_onboarding', false)
            ->assertJsonCount(2, 'user.interests');
        $member->refresh();
        $this->assertNotNull($member->onboarded_at);
        $this->assertSame('friend', $member->referral_source);
        $this->assertSame('University of Baghdad', $member->institution);
        Storage::disk('public')->assertExists($member->avatar);
        $this->getJson('/api/auth/me')->assertJsonCount(2, 'user.interests');
    }

    public function test_answering_again_replaces_the_chosen_interests(): void
    {
        $member = User::factory()->notOnboarded()->create();
        $this->actingAs($member)->postJson('/api/user/onboarding', $this->answers())->assertOk();
        $history = Category::create(['name' => 'History', 'slug' => 'history']);

        $this->postJson('/api/user/onboarding', $this->answers(['interests' => [$history->id]]))->assertOk();

        $this->assertSame(['History'], $member->interests()->pluck('name')->all());
    }

    public function test_onboarding_rejects_a_taken_username_missing_interests_and_unknown_answers(): void
    {
        User::factory()->create(['username' => 'taken_name']);
        $member = User::factory()->notOnboarded()->create();

        $this->actingAs($member)->postJson('/api/user/onboarding', $this->answers([
            'username' => 'Taken_Name',
            'interests' => [],
            'referral_source' => 'billboard',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['username', 'interests', 'referral_source']);

        $this->postJson('/api/user/onboarding', $this->answers(['interests' => [999]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['interests.0']);
        $this->assertTrue($member->fresh()->needsOnboarding());
    }

    public function test_a_member_may_keep_their_own_username(): void
    {
        $member = User::factory()->notOnboarded()->create(['username' => 'curious_reader']);

        $this->actingAs($member)->postJson('/api/user/onboarding', $this->answers())->assertOk();
    }

    public function test_guests_cannot_complete_onboarding(): void
    {
        $this->postJson('/api/user/onboarding', $this->answers())->assertUnauthorized();
    }
}
