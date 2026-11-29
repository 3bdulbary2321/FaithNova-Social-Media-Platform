<?php

namespace Tests\Feature;

use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\RegistrationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /**
     * @return array<string, string>
     */
    private function signUpDetails(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Dr. Layla Hakeem',
            'username' => 'Layla_Hakeem',
            'email' => 'Layla@FaithNova.com',
            'password' => 'password123',
            'institution' => 'University of Baghdad',
        ], $overrides);
    }

    /**
     * The most recent code emailed to the given address.
     */
    private function lastCodeSentTo(string $email): string
    {
        $codes = Notification::sent(
            new AnonymousNotifiable,
            RegistrationCode::class,
            fn (RegistrationCode $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $email,
        );

        $this->assertNotEmpty($codes, "No verification code was emailed to {$email}.");

        return $codes->last()->code;
    }

    public function test_signing_up_emails_a_code_and_creates_no_account_yet(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails())
            ->assertStatus(202)
            ->assertJsonPath('status', 'verification_required')
            ->assertJsonPath('email', 'layla@faithnova.com')
            ->assertJsonMissingPath('token');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->lastCodeSentTo('layla@faithnova.com'));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('pending_registrations', ['email' => 'layla@faithnova.com', 'username' => 'layla_hakeem']);
    }

    public function test_the_correct_code_creates_a_verified_account_and_signs_the_member_in(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());

        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $this->lastCodeSentTo('layla@faithnova.com')])
            ->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'username', 'email']])
            ->assertJsonPath('user.username', 'layla_hakeem')
            ->assertJsonPath('user.institution', 'University of Baghdad')
            ->assertJsonPath('user.needs_onboarding', true);

        $user = User::where('email', 'layla@faithnova.com')->sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseCount('pending_registrations', 0);
        $this->postJson('/api/auth/login', ['email' => 'layla@faithnova.com', 'password' => 'password123'])->assertOk();
    }

    public function test_a_wrong_code_is_rejected_and_too_many_wrong_guesses_disable_the_code(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());
        $code = $this->lastCodeSentTo('layla@faithnova.com');
        $wrongCode = $code === '000000' ? '111111' : '000000';

        foreach (range(1, PendingRegistration::MAX_FAILED_ATTEMPTS) as $attempt) {
            $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $wrongCode])
                ->assertJsonValidationErrors(['code' => 'incorrect']);
        }

        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $code])
            ->assertJsonValidationErrors(['code' => 'no longer valid']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_expired_code_is_rejected(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());
        $code = $this->lastCodeSentTo('layla@faithnova.com');

        $this->travel(PendingRegistration::CODE_LIFETIME_MINUTES + 1)->minutes();

        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $code])
            ->assertJsonValidationErrors(['code' => 'no longer valid']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_new_code_can_be_requested_after_the_cooldown_and_replaces_the_old_one(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());
        $firstCode = $this->lastCodeSentTo('layla@faithnova.com');

        $this->postJson('/api/auth/register/resend', ['email' => 'layla@faithnova.com'])
            ->assertJsonValidationErrors(['email' => 'Please wait']);

        $this->travel(PendingRegistration::RESEND_COOLDOWN_SECONDS)->seconds();
        $this->postJson('/api/auth/register/resend', ['email' => 'layla@faithnova.com'])->assertStatus(202);
        $secondCode = $this->lastCodeSentTo('layla@faithnova.com');
        Notification::assertSentOnDemandTimes(RegistrationCode::class, 2);

        if ($firstCode !== $secondCode) {
            $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $firstCode])
                ->assertJsonValidationErrors(['code' => 'incorrect']);
        }
        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $secondCode])->assertCreated();
    }

    public function test_editing_the_details_during_the_cooldown_keeps_the_same_code(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());
        $code = $this->lastCodeSentTo('layla@faithnova.com');

        $this->postJson('/api/auth/register', $this->signUpDetails(['username' => 'layla_h']))->assertStatus(202);

        Notification::assertSentOnDemandTimes(RegistrationCode::class, 1);
        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $code])
            ->assertCreated()
            ->assertJsonPath('user.username', 'layla_h');
    }

    public function test_verification_fails_when_the_username_was_taken_while_waiting(): void
    {
        $this->postJson('/api/auth/register', $this->signUpDetails());
        $code = $this->lastCodeSentTo('layla@faithnova.com');
        User::factory()->create(['username' => 'layla_hakeem']);

        $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $code])
            ->assertJsonValidationErrors(['code' => 'username was taken']);
        $this->assertDatabaseMissing('users', ['email' => 'layla@faithnova.com']);
    }
}
