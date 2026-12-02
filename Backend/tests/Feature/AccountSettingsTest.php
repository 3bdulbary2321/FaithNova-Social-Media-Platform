<?php

namespace Tests\Feature;

use App\Models\AccountVerificationCode;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Notifications\AccountSecurityAlert;
use App\Notifications\AccountSecurityCode;
use App\Notifications\CommunityActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /**
     * Sign in as the member with a real API token, as the web app does.
     */
    private function signIn(User $user): string
    {
        $token = $user->createToken('faithnova_spa_client', User::MEMBER_TOKEN_ABILITIES)->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token);

        return $token;
    }

    /**
     * Request a code and return the one emailed to the given address.
     *
     * @param  array<string, string>  $extra
     */
    private function requestCode(string $purpose, string $sentTo, array $extra = []): string
    {
        $this->postJson('/api/user/security-codes', ['purpose' => $purpose, ...$extra])
            ->assertOk()
            ->assertJsonPath('email', $sentTo);

        $codes = Notification::sent(
            new AnonymousNotifiable,
            AccountSecurityCode::class,
            fn (AccountSecurityCode $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $sentTo && $notification->purpose === $purpose,
        );
        $this->assertNotEmpty($codes, "No {$purpose} code was emailed to {$sentTo}.");

        return $codes->last()->code;
    }

    public function test_password_changes_only_with_the_emailed_code_and_signs_out_other_devices(): void
    {
        $user = User::factory()->create(['email' => 'layla@faithnova.com']);
        $otherDevice = $user->createToken('faithnova_spa_client', User::MEMBER_TOKEN_ABILITIES);
        $this->signIn($user);
        $code = $this->requestCode(AccountVerificationCode::PURPOSE_PASSWORD, 'layla@faithnova.com');
        $wrongCode = $code === '000000' ? '111111' : '000000';

        $this->putJson('/api/user/password', ['code' => $wrongCode, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertJsonValidationErrors(['code' => 'incorrect']);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->putJson('/api/user/password', ['code' => $code, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertOk()
            ->assertJsonPath('signed_out_sessions', 1);

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
        $this->assertModelMissing($otherDevice->accessToken);
        $this->assertSame(1, $user->tokens()->count());
        Notification::assertSentTo($user, AccountSecurityAlert::class);

        // The code is used up.
        $this->putJson('/api/user/password', ['code' => $code, 'password' => 'new-password-2', 'password_confirmation' => 'new-password-2'])
            ->assertJsonValidationErrors(['code' => 'no longer valid']);
    }

    public function test_a_code_stops_working_after_too_many_wrong_guesses(): void
    {
        $user = User::factory()->create();
        $this->signIn($user);
        $code = $this->requestCode(AccountVerificationCode::PURPOSE_PASSWORD, $user->email);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        foreach (range(1, AccountVerificationCode::MAX_FAILED_ATTEMPTS) as $attempt) {
            $this->putJson('/api/user/password', ['code' => $wrongCode, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1']);
        }

        $this->putJson('/api/user/password', ['code' => $code, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertJsonValidationErrors(['code' => 'no longer valid']);
    }

    public function test_another_code_cannot_be_requested_during_the_cooldown(): void
    {
        $user = User::factory()->create();
        $this->signIn($user);
        $this->requestCode(AccountVerificationCode::PURPOSE_PASSWORD, $user->email);

        $this->postJson('/api/user/security-codes', ['purpose' => AccountVerificationCode::PURPOSE_PASSWORD])
            ->assertJsonValidationErrors(['code' => 'Please wait']);

        $this->travel(AccountVerificationCode::RESEND_COOLDOWN_SECONDS + 1)->seconds();
        $this->postJson('/api/user/security-codes', ['purpose' => AccountVerificationCode::PURPOSE_PASSWORD])->assertOk();
    }

    public function test_email_changes_after_confirming_the_code_sent_to_the_new_address(): void
    {
        $user = User::factory()->create(['email' => 'old@faithnova.com']);
        $this->signIn($user);
        $code = $this->requestCode(AccountVerificationCode::PURPOSE_EMAIL, 'new@faithnova.com', ['new_email' => 'New@FaithNova.com']);
        $this->assertSame('old@faithnova.com', $user->fresh()->email);

        $this->putJson('/api/user/email', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('user.email', 'new@faithnova.com');

        $this->assertSame('new@faithnova.com', $user->fresh()->email);
        Notification::assertSentOnDemand(
            AccountSecurityAlert::class,
            fn (AccountSecurityAlert $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'old@faithnova.com',
        );
    }

    public function test_email_cannot_be_changed_to_an_address_another_account_uses(): void
    {
        User::factory()->create(['email' => 'taken@faithnova.com']);
        $this->signIn(User::factory()->create());

        $this->postJson('/api/user/security-codes', ['purpose' => AccountVerificationCode::PURPOSE_EMAIL, 'new_email' => 'taken@faithnova.com'])
            ->assertJsonValidationErrors(['new_email' => 'already used']);
        Notification::assertNothingSent();
    }

    public function test_member_can_delete_their_account_and_content_with_the_emailed_code(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Cosmology', 'slug' => 'cosmology']);
        $post = Post::create(['user_id' => $user->id, 'category_id' => $category->id, 'title' => 'On time', 'content' => 'Body', 'status' => 'published']);
        $this->signIn($user);
        $code = $this->requestCode(AccountVerificationCode::PURPOSE_DELETE, $user->email);

        $this->deleteJson('/api/user/account', ['code' => $code])->assertOk();

        $this->assertModelMissing($user);
        $this->assertModelMissing($post);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_administrators_cannot_delete_their_account_from_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->signIn($admin);

        $this->postJson('/api/user/security-codes', ['purpose' => AccountVerificationCode::PURPOSE_DELETE])
            ->assertJsonValidationErrors(['purpose' => 'Administrator accounts']);
        $this->assertModelExists($admin);
    }

    public function test_switched_off_notification_kinds_are_not_sent(): void
    {
        $member = User::factory()->create();
        $follower = User::factory()->create();
        $this->signIn($member);

        $this->putJson('/api/user/notification-preferences', ['preferences' => ['follow' => false]])
            ->assertOk()
            ->assertJsonPath('notification_preferences.follow', false)
            ->assertJsonPath('notification_preferences.comment', true);

        $this->signIn($follower);
        $this->postJson("/api/users/{$member->id}/follow")->assertOk();

        Notification::assertNotSentTo($member, CommunityActivity::class);
    }

    public function test_member_can_see_and_sign_out_their_other_sessions(): void
    {
        $user = User::factory()->create();
        $user->createToken('faithnova_spa_client', User::MEMBER_TOKEN_ABILITIES);
        $user->createToken('faithnova_spa_client', User::MEMBER_TOKEN_ABILITIES);
        $this->signIn($user);

        $this->getJson('/api/user/sessions')
            ->assertOk()
            ->assertJsonCount(3, 'sessions')
            ->assertJsonPath('sessions.0.is_current', true);

        $this->deleteJson('/api/user/sessions/others')
            ->assertOk()
            ->assertJsonPath('signed_out_sessions', 2);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_username_can_be_changed_but_not_to_one_already_taken(): void
    {
        User::factory()->create(['username' => 'taken_name']);
        $user = User::factory()->create();
        $this->signIn($user);

        $this->putJson('/api/user/profile', ['username' => 'Taken_Name'])
            ->assertJsonValidationErrors(['username' => 'already taken']);

        $this->putJson('/api/user/profile', ['username' => 'Fresh_Name', 'institution' => 'University of Baghdad'])
            ->assertOk()
            ->assertJsonPath('user.username', 'fresh_name')
            ->assertJsonPath('user.institution', 'University of Baghdad');
    }
}
