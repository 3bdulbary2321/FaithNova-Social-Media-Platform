<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Moderation dashboard sign-in: password first, then a Google Authenticator code. Only then is a staff token issued.
 */
class StaffAuthController extends Controller
{
    /** How long the step between the password and the authenticator code may take. */
    protected const CHALLENGE_LIFETIME_SECONDS = 300;

    /** Wrong authenticator codes allowed per staff account before a short lockout. */
    protected const MAX_CODE_ATTEMPTS = 5;

    protected const LOCKOUT_SECONDS = 300;

    /**
     * Step 1: check the password. Staff who have never set up the authenticator also get the secret to scan.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['The provided credentials do not match our records.']]);
        }
        if (! $user->isModerator()) {
            abort(403, 'This dashboard is only for moderators and administrators.');
        }
        if ($user->isBlocked()) {
            abort(403, 'This account has been blocked by the moderation team.');
        }

        $challenge = Crypt::encryptString(json_encode([
            'user_id' => $user->id,
            'expires_at' => now()->addSeconds(self::CHALLENGE_LIFETIME_SECONDS)->getTimestamp(),
        ]));

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'status' => 'two_factor_required',
                'challenge' => $challenge,
            ]);
        }

        // Keep an unconfirmed secret across attempts so a QR code that was already scanned keeps working.
        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => Totp::generateSecret()])->save();
        }

        return response()->json([
            'status' => 'two_factor_setup',
            'challenge' => $challenge,
            'secret' => $user->two_factor_secret,
            'otpauth_url' => Totp::provisioningUri($user->two_factor_secret, $user->email, 'FaithNova Admin'),
        ]);
    }

    /**
     * Step 2: check the authenticator code (which also confirms a first-time setup) and issue the staff token.
     */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $user = $this->userFromChallenge($validated['challenge']);
        $limiterKey = 'staff-two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_CODE_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($limiterKey);

            throw ValidationException::withMessages(['code' => ["Too many incorrect codes. Try again in {$seconds} seconds."]]);
        }

        $step = Totp::verify($user->two_factor_secret, $validated['code'], $user->two_factor_last_used_step);

        // Recording the step only if it is newer than the last one used stops the same code being used twice, even concurrently.
        $recorded = $step !== null && User::whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_used_step')->orWhere('two_factor_last_used_step', '<', $step))
            ->update([
                'two_factor_last_used_step' => $step,
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at ?? now(),
            ]) === 1;

        if (! $recorded) {
            RateLimiter::hit($limiterKey, self::LOCKOUT_SECONDS);

            throw ValidationException::withMessages(['code' => ['That code is incorrect. Enter the current 6-digit code from Google Authenticator.']]);
        }

        RateLimiter::clear($limiterKey);
        $user->refresh();

        return response()->json([
            'status' => 'success',
            'token' => $user->createToken('faithnova_admin', [User::STAFF_TOKEN_ABILITY])->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Read the signed hand-off from step 1 and re-check that the account may still use the dashboard.
     */
    protected function userFromChallenge(string $challenge): User
    {
        $expired = ValidationException::withMessages(['challenge' => ['Your sign-in expired. Please enter your email and password again.']]);

        try {
            $payload = json_decode(Crypt::decryptString($challenge), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw $expired;
        }

        if (! is_array($payload) || ($payload['expires_at'] ?? 0) < now()->getTimestamp()) {
            throw $expired;
        }

        $user = User::find($payload['user_id'] ?? null);
        if (! $user || ! $user->isModerator() || $user->isBlocked() || ! $user->two_factor_secret) {
            throw $expired;
        }

        return $user;
    }
}
