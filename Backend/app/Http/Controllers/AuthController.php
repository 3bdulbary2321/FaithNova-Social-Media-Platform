<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Services\GoogleIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Start a sign-up: hold the details and email a verification code. No account exists until the code is confirmed.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = strtolower($validated['email']);

        $pending = PendingRegistration::firstOrNew(['email' => $email]);
        $pending->fill([
            'name' => $validated['name'],
            'username' => strtolower($validated['username']),
            'password' => Hash::make($validated['password']),
            'bio' => $validated['bio'] ?? null,
            'institution' => $validated['institution'] ?? null,
            'avatar' => $validated['avatar'] ?? null,
        ]);

        // Editing the details right after a code was sent keeps that code valid instead of emailing another one.
        if ($pending->exists && $pending->secondsUntilResend() > 0 && $pending->codeIsUsable()) {
            $pending->save();
        } else {
            $pending->sendNewCode();
        }

        return $this->verificationPendingResponse($pending, "We sent a 6-digit code to {$email}.");
    }

    /**
     * Confirm the emailed code, then create the account and sign the new member in.
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $email = strtolower($validated['email']);
        $expired = ValidationException::withMessages(['code' => ['This sign-up has expired. Please create your account again.']]);

        // Checked outside the transaction so a wrong guess is still counted when the request fails.
        $pending = PendingRegistration::where('email', $email)->first() ?? throw $expired;
        if (! $pending->codeIsUsable()) {
            throw ValidationException::withMessages(['code' => ['This code is no longer valid. Request a new code.']]);
        }
        if (! $pending->codeMatches($validated['code'])) {
            $pending->increment('failed_attempts');

            throw ValidationException::withMessages(['code' => ['That code is incorrect. Please check the email and try again.']]);
        }

        $user = DB::transaction(function () use ($email, $expired): User {
            // Re-read under a lock so two simultaneous confirmations cannot both create the account.
            $pending = PendingRegistration::where('email', $email)->lockForUpdate()->first() ?? throw $expired;

            // The email or username may have been claimed by someone else while this code was waiting.
            if (User::where('email', $pending->email)->exists()) {
                $pending->delete();

                throw ValidationException::withMessages(['code' => ['An account with this email address already exists. Please log in.']]);
            }
            if (User::where('username', $pending->username)->exists()) {
                $pending->delete();

                throw ValidationException::withMessages(['code' => ['This username was taken while you were verifying. Please sign up again with another username.']]);
            }

            $user = new User([
                'name' => $pending->name,
                'username' => $pending->username,
                'email' => $pending->email,
                'bio' => $pending->bio,
                'institution' => $pending->institution,
                'avatar' => $pending->avatar,
                'role' => 'user',
            ]);
            // The password was hashed when the sign-up started, so it is copied as-is rather than hashed again.
            $user->forceFill(['password' => $pending->password, 'email_verified_at' => now()]);
            $user->save();
            $pending->delete();

            return $user;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Email verified. Your account is ready.',
            'token' => $user->createToken('auth_token', User::MEMBER_TOKEN_ABILITIES)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Email a fresh verification code for a sign-up that is still waiting.
     */
    public function resendRegistrationCode(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $pending = PendingRegistration::where('email', strtolower($validated['email']))->first();

        if (! $pending) {
            throw ValidationException::withMessages(['email' => ['This sign-up has expired. Please create your account again.']]);
        }

        $wait = $pending->secondsUntilResend();
        if ($wait > 0) {
            throw ValidationException::withMessages(['email' => ["Please wait {$wait} seconds before requesting another code."]]);
        }

        $pending->sendNewCode();

        return $this->verificationPendingResponse($pending, "We sent a new code to {$pending->email}.");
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
        $token = $user->createToken($deviceName, User::MEMBER_TOKEN_ABILITIES)->plainTextToken;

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
            'token' => $user->createToken('faithnova_spa_client', User::MEMBER_TOKEN_ABILITIES)->plainTextToken,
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

    protected function verificationPendingResponse(PendingRegistration $pending, string $message): JsonResponse
    {
        return response()->json([
            'status' => 'verification_required',
            'message' => $message,
            'email' => $pending->email,
            'code_expires_in' => PendingRegistration::CODE_LIFETIME_MINUTES * 60,
            'resend_available_in' => $pending->secondsUntilResend(),
        ], 202);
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
