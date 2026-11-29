<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\GoogleIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a new user and generate a Sanctum API token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'username' => strtolower($validated['username']),
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'bio' => $validated['bio'] ?? null,
            'institution' => $validated['institution'] ?? null,
            'avatar' => $validated['avatar'] ?? null,
            'role' => 'user',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Account registered successfully.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Authenticate an existing user and return a Sanctum API token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        $this->ensureNotBlocked($user);

        $deviceName = $validated['device_name'] ?? 'faithnova_spa_client';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Logged in successfully.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    public function google(Request $request, GoogleIdentity $identity): JsonResponse
    {
        $validated = $request->validate(['credential' => ['required', 'string', 'max:10000']]);
        $claims = $identity->verify($validated['credential']);
        $email = strtolower($claims['email']);

        $user = DB::transaction(function () use ($claims, $email): User {
            $user = User::where('google_id', $claims['sub'])->first();
            if ($user) {
                return $user;
            }

            $user = User::where('email', $email)->lockForUpdate()->first();
            if ($user) {
                $googleOwnsEmail = str_ends_with($email, '@gmail.com') || ! empty($claims['hd']);
                if ($user->google_id || ! $googleOwnsEmail) {
                    throw ValidationException::withMessages(['credential' => ['This email already has an account. Please sign in with your email and password.']]);
                }
            } else {
                $user = new User([
                    'name' => Str::limit($claims['name'] ?? 'Community member', 100, ''),
                    'username' => 'member_'.Str::lower(Str::random(16)),
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'role' => 'user',
                ]);
            }
            $user->google_id = $claims['sub'];
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });

        $this->ensureNotBlocked($user);

        return response()->json([
            'status' => 'success',
            'token' => $user->createToken('faithnova_spa_client')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Get the authenticated user's profile with aggregated counts.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('interests')->loadCount(['posts', 'comments', 'reactions']);

        return response()->json([
            'status' => 'success',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Record that the signed-in user still has the platform open.
     *
     * Sanctum stamps the token's `last_used_at` while authenticating this request, which is what marks the user as active.
     */
    public function heartbeat(): Response
    {
        return response()->noContent();
    }

    /**
     * Revoke the current access token for logout.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token) {
            $token->delete();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Token revoked successfully. Logged out.',
        ]);
    }

    /**
     * Refuse to issue tokens to accounts blocked by moderation staff.
     */
    protected function ensureNotBlocked(User $user): void
    {
        if ($user->isBlocked()) {
            abort(403, 'This account has been blocked by the moderation team.');
        }
    }
}
