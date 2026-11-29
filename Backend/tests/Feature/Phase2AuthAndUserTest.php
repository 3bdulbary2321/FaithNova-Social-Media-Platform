<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\RegistrationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase2AuthAndUserTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test user registration with valid data, confirmed with the emailed code.
     */
    public function test_user_can_register_successfully(): void
    {
        Notification::fake();
        $this->postJson('/api/auth/register', [
            'name' => 'Dr. Layla Hakeem',
            'username' => 'layla_hakeem',
            'email' => 'layla@faithnova.com',
            'password' => 'password123',
            'bio' => 'Neurobiologist researching synaptic plasticity.',
        ])->assertStatus(202);
        $code = Notification::sent(new AnonymousNotifiable, RegistrationCode::class)->last()->code;

        $response = $this->postJson('/api/auth/register/verify', ['email' => 'layla@faithnova.com', 'code' => $code]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'status',
                'message',
                'token',
                'token_type',
                'user' => [
                    'id',
                    'name',
                    'username',
                    'email',
                    'role',
                    'bio',
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'username' => 'layla_hakeem',
            'email' => 'layla@faithnova.com',
            'role' => 'user',
        ]);
    }

    /**
     * Test registration validation errors.
     */
    public function test_registration_requires_valid_data(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => '',
            'username' => 'ab', // too short
            'email' => 'not-an-email',
            'password' => '123', // too short
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'username', 'email', 'password']);
    }

    /**
     * Test login with email, and that a username is not accepted as a login identifier.
     */
    public function test_user_can_login_with_email_but_not_username(): void
    {
        User::factory()->create([
            'username' => 'galileo_g',
            'email' => 'galileo@faithnova.com',
            'password' => 'telescope123',
            'role' => 'user',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'Galileo@FaithNova.com',
            'password' => 'telescope123',
        ])->assertStatus(200)
            ->assertJsonStructure(['status', 'token', 'user']);

        $this->postJson('/api/auth/login', [
            'email' => 'galileo_g',
            'password' => 'telescope123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Test failed login.
     */
    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'nonexistent@faithnova.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Test 'me' endpoint returns authenticated user.
     */
    public function test_me_endpoint_returns_authenticated_user(): void
    {
        $user = User::factory()->create([
            'username' => 'ibnsina',
            'role' => 'user',
        ]);

        $response = $this->actingAs($user)->getJson('/api/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('user.username', 'ibnsina');
    }

    /**
     * Test logout revokes token.
     */
    public function test_user_can_logout_and_revoke_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertCount(0, $user->fresh()->tokens);
    }

    /**
     * Test public user profile show($username).
     */
    public function test_can_view_public_profile(): void
    {
        $user = User::factory()->create([
            'username' => 'copernicus',
            'name' => 'Nicolaus Copernicus',
            'bio' => 'Heliocentrism pioneer.',
        ]);

        $response = $this->getJson('/api/users/copernicus');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', 'Nicolaus Copernicus')
            ->assertJsonStructure([
                'status',
                'user',
                'stats' => [
                    'published_posts_count',
                    'reactions_received_count',
                ],
                'posts',
            ]);
    }

    /**
     * Test the public profile reports real follower counts and whether the viewer follows the member.
     */
    public function test_public_profile_includes_follow_counts_and_viewer_follow_state(): void
    {
        $scholar = User::factory()->create(['username' => 'kepler']);
        $viewer = User::factory()->create();
        $scholar->followers()->attach([$viewer->id, User::factory()->create()->id]);
        $scholar->following()->attach($viewer->id);

        $this->getJson('/api/users/kepler')
            ->assertJsonPath('stats.followers_count', 2)
            ->assertJsonPath('stats.following_count', 1)
            ->assertJsonPath('is_following', false);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/users/kepler')->assertJsonPath('is_following', true);
    }

    /**
     * Test profile update with avatar file upload.
     */
    public function test_authenticated_user_can_update_profile_and_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'name' => 'Original Name',
            'bio' => 'Original Bio',
        ]);

        $fakeAvatar = UploadedFile::fake()->image('avatar.jpg', 200, 200);

        $response = $this->actingAs($user)->postJson('/api/user/profile', [
            'name' => 'Updated Name',
            'bio' => 'Updated Academic Bio',
            'avatar' => $fakeAvatar,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', 'Updated Name')
            ->assertJsonPath('user.bio', 'Updated Academic Bio');

        $user->refresh();
        $this->assertEquals('Updated Name', $user->name);
        $this->assertEquals('Updated Academic Bio', $user->bio);
        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
    }

    /**
     * Test RoleMiddleware restricts access based on role.
     */
    public function test_role_middleware_restricts_unauthorized_roles(): void
    {
        $normalUser = User::factory()->create(['role' => 'user']);
        $adminUser = User::factory()->create(['role' => 'admin']);

        // Normal user should be rejected with 403 Forbidden
        $responseUser = $this->actingAs($normalUser)->getJson('/api/moderation/ping');
        $responseUser->assertStatus(403)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Forbidden. You do not have permission to access this resource.');

        // An admin signed in with only a password (member token) still needs the authenticator code
        Sanctum::actingAs($adminUser, User::MEMBER_TOKEN_ABILITIES);
        $this->getJson('/api/moderation/ping')->assertForbidden()->assertJsonPath('two_factor_required', true);

        // Admin user with a token issued after the authenticator code should be accepted with 200 OK
        Sanctum::actingAs($adminUser, [User::STAFF_TOKEN_ABILITY]);
        $responseAdmin = $this->getJson('/api/moderation/ping');
        $responseAdmin->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }
}
