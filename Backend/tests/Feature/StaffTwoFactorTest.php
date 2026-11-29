<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'admin@faithnova.com', 'password' => 'secret-pass', 'role' => 'admin']);
    }

    private function currentCode(string $secret, int $stepOffset = 0): string
    {
        return Totp::codeAt(Totp::base32Decode($secret), Totp::currentStep() + $stepOffset);
    }

    /**
     * @return array<string, mixed>
     */
    private function signInWithPassword(): array
    {
        return $this->postJson('/api/auth/staff/login', ['email' => 'admin@faithnova.com', 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonMissingPath('token')
            ->json();
    }

    private function enableTwoFactor(): string
    {
        $setup = $this->signInWithPassword();
        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $setup['challenge'], 'code' => $this->currentCode($setup['secret'])])->assertOk();
        $this->travel(Totp::PERIOD_SECONDS)->seconds();

        return $setup['secret'];
    }

    public function test_first_sign_in_shows_a_qr_setup_and_the_first_code_turns_it_on(): void
    {
        $setup = $this->signInWithPassword();

        $this->assertSame('two_factor_setup', $setup['status']);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $setup['secret']);
        $this->assertStringStartsWith('otpauth://totp/FaithNova%20Admin%3Aadmin%40faithnova.com?secret='.$setup['secret'], $setup['otpauth_url']);
        $this->assertSame($setup['secret'], $this->signInWithPassword()['secret'], 'Signing in again before confirming keeps the scanned secret.');

        $token = $this->postJson('/api/auth/staff/two-factor', ['challenge' => $setup['challenge'], 'code' => $this->currentCode($setup['secret'])])
            ->assertOk()
            ->assertJsonPath('user.is_admin', true)
            ->json('token');

        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());
        $this->withToken($token)->getJson('/api/moderation/ping')->assertOk();
    }

    public function test_later_sign_ins_ask_only_for_the_code_and_never_reveal_the_secret(): void
    {
        $secret = $this->enableTwoFactor();

        $challenge = $this->signInWithPassword();
        $this->assertSame('two_factor_required', $challenge['status']);
        $this->assertArrayNotHasKey('secret', $challenge);
        $this->assertArrayNotHasKey('otpauth_url', $challenge);

        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $challenge['challenge'], 'code' => $this->currentCode($secret)])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $setup = $this->signInWithPassword();
        $code = $this->currentCode($setup['secret']);
        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $setup['challenge'], 'code' => $code])->assertOk();

        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $this->signInWithPassword()['challenge'], 'code' => $code])
            ->assertJsonValidationErrors(['code' => 'incorrect']);
    }

    public function test_wrong_codes_are_rejected_and_repeated_guesses_lock_the_account_briefly(): void
    {
        $secret = $this->enableTwoFactor();
        $challenge = $this->signInWithPassword()['challenge'];
        $correct = $this->currentCode($secret);
        $wrong = $correct === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $guess) {
            $this->postJson('/api/auth/staff/two-factor', ['challenge' => $challenge, 'code' => $wrong])->assertJsonValidationErrors(['code' => 'incorrect']);
        }

        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $challenge, 'code' => $correct])->assertJsonValidationErrors(['code' => 'Too many incorrect codes']);
    }

    public function test_the_code_step_expires_and_cannot_be_forged(): void
    {
        $setup = $this->signInWithPassword();

        $this->postJson('/api/auth/staff/two-factor', ['challenge' => 'not-a-real-challenge', 'code' => '123456'])->assertJsonValidationErrors(['challenge']);

        $this->travel(6)->minutes();
        $this->postJson('/api/auth/staff/two-factor', ['challenge' => $setup['challenge'], 'code' => $this->currentCode($setup['secret'])])->assertJsonValidationErrors(['challenge' => 'expired']);
    }

    public function test_only_staff_with_the_right_password_reach_the_code_step(): void
    {
        $member = User::factory()->create(['email' => 'member@example.com', 'password' => 'member-pass', 'role' => 'user']);

        $this->postJson('/api/auth/staff/login', ['email' => 'admin@faithnova.com', 'password' => 'wrong'])->assertJsonValidationErrors(['email']);
        $this->postJson('/api/auth/staff/login', ['email' => $member->email, 'password' => 'member-pass'])->assertForbidden();
    }

    public function test_a_password_only_sign_in_cannot_use_the_moderation_api(): void
    {
        $token = $this->postJson('/api/auth/login', ['email' => 'admin@faithnova.com', 'password' => 'secret-pass'])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/moderation/stats')->assertForbidden()->assertJsonPath('two_factor_required', true);
    }

    public function test_the_reset_command_removes_the_authenticator_and_staff_sessions(): void
    {
        $this->enableTwoFactor();
        $this->admin->refresh();
        $this->assertTrue($this->admin->hasTwoFactorEnabled());

        $this->artisan('staff:reset-two-factor', ['email' => 'ADMIN@faithnova.com'])->assertSuccessful();

        $this->admin->refresh();
        $this->assertFalse($this->admin->hasTwoFactorEnabled());
        $this->assertSame(0, $this->admin->tokens()->count());
        $this->assertSame('two_factor_setup', $this->signInWithPassword()['status']);
    }
}
