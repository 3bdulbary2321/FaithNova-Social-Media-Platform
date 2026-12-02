<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\AccountVerificationCode;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AccountSecurityAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The member's own account settings: security changes confirmed by an emailed code, notification choices,
 * signed-in devices and deleting the account.
 */
class AccountSettingsController extends Controller
{
    /**
     * Email a one-time code that confirms a password change, an email change (sent to the new address) or account deletion.
     */
    public function sendCode(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'purpose' => ['required', 'string', Rule::in(AccountVerificationCode::PURPOSES)],
            'new_email' => [
                Rule::requiredIf($request->input('purpose') === AccountVerificationCode::PURPOSE_EMAIL),
                'nullable', 'string', 'email', 'max:255',
                Rule::unique('users', 'email'),
            ],
        ], [
            'new_email.unique' => 'This email address is already used by another account.',
        ]);

        if ($validated['purpose'] === AccountVerificationCode::PURPOSE_DELETE) {
            $this->ensureCanDeleteAccount($user);
        }

        $pending = $user->accountVerificationCodes()->firstOrNew(['purpose' => $validated['purpose']]);
        $wait = $pending->exists ? $pending->secondsUntilResend() : 0;
        if ($wait > 0) {
            throw ValidationException::withMessages(['code' => ["Please wait {$wait} seconds before requesting another code."]]);
        }

        $pending->new_email = $validated['purpose'] === AccountVerificationCode::PURPOSE_EMAIL ? strtolower($validated['new_email']) : null;
        $pending->setRelation('user', $user);
        $pending->sendNewCode();

        return response()->json([
            'status' => 'code_sent',
            'message' => "We sent a 6-digit code to {$pending->recipientEmail()}.",
            'email' => $pending->recipientEmail(),
            'code_expires_in' => AccountVerificationCode::CODE_LIFETIME_MINUTES * 60,
            'resend_available_in' => $pending->secondsUntilResend(),
        ]);
    }

    /**
     * Set a new password once the emailed code is confirmed. Every other signed-in device is signed out.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['Choose a password different from your current one.']]);
        }

        $this->consumeCode($user, AccountVerificationCode::PURPOSE_PASSWORD, $validated['code']);

        $user->password = $validated['password'];
        $user->save();
        $signedOut = $this->revokeOtherTokens($request);

        $user->notify(new AccountSecurityAlert(
            'Your FaithNova password was changed',
            'The password for your FaithNova account was just changed and your other devices were signed out.',
            $user->name,
        ));

        return response()->json([
            'status' => 'success',
            'message' => 'Your password has been changed.',
            'signed_out_sessions' => $signedOut,
        ]);
    }

    /**
     * Switch to the new email address once the code sent to that address is confirmed.
     */
    public function updateEmail(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $pending = $this->consumeCode($user, AccountVerificationCode::PURPOSE_EMAIL, $validated['code']);
        $previousEmail = $user->email;

        DB::transaction(function () use ($user, $pending): void {
            // The address may have been claimed by someone else while this code was waiting.
            if (User::where('email', $pending->new_email)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => ['This email address is now used by another account. Please choose another one.']]);
            }

            $user->forceFill(['email' => $pending->new_email, 'email_verified_at' => now()])->save();
        });

        Notification::route('mail', $previousEmail)->notify(new AccountSecurityAlert(
            'Your FaithNova email address was changed',
            "Your FaithNova account now uses {$user->email}. Emails will no longer be sent to this address.",
            $user->name,
        ));

        return response()->json([
            'status' => 'success',
            'message' => 'Your email address has been updated.',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Choose which kinds of community activity create a notification.
     */
    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'preferences' => ['required', 'array'],
            ...collect(User::NOTIFICATION_KINDS)->mapWithKeys(fn (string $kind): array => ["preferences.{$kind}" => ['sometimes', 'boolean']])->all(),
        ]);

        $chosen = collect($validated['preferences'])->only(User::NOTIFICATION_KINDS)->map(fn ($enabled): bool => (bool) $enabled);
        $user->notification_preferences = array_merge($user->notificationPreferences(), $chosen->all());
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Notification preferences saved.',
            'notification_preferences' => $user->notificationPreferences(),
        ]);
    }

    /**
     * List the devices and browsers currently signed in to the account.
     */
    public function sessions(Request $request): JsonResponse
    {
        $currentId = $this->currentTokenId($request);

        $sessions = $request->user()->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'label' => $token->name === 'faithnova_admin' ? 'Moderation dashboard' : 'FaithNova web',
                'is_current' => $token->id === $currentId,
                'created_at' => $token->created_at?->toISOString(),
                'last_used_at' => $token->last_used_at?->toISOString(),
            ])
            ->sortByDesc('is_current')
            ->values();

        return response()->json(['status' => 'success', 'sessions' => $sessions]);
    }

    /**
     * Sign out one other device.
     */
    public function destroySession(Request $request, int $session): JsonResponse
    {
        if ($session === $this->currentTokenId($request)) {
            throw ValidationException::withMessages(['session' => ['Use “Sign out” to end the session on this device.']]);
        }

        $deleted = $request->user()->tokens()->whereKey($session)->delete();
        abort_if($deleted === 0, 404, 'This session has already ended.');

        return response()->json(['status' => 'success', 'message' => 'That device has been signed out.']);
    }

    /**
     * Sign out every device except this one.
     */
    public function destroyOtherSessions(Request $request): JsonResponse
    {
        $count = $this->revokeOtherTokens($request);

        return response()->json([
            'status' => 'success',
            'message' => $count === 1 ? 'Signed out of 1 other device.' : "Signed out of {$count} other devices.",
            'signed_out_sessions' => $count,
        ]);
    }

    /**
     * Permanently delete the account and everything it published, once the emailed code is confirmed.
     */
    public function destroyAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $this->ensureCanDeleteAccount($user);
        $this->consumeCode($user, AccountVerificationCode::PURPOSE_DELETE, $validated['code']);

        $posts = $user->posts()->with('media')->get();
        $commentIds = $user->comments()->pluck('id');
        $mediaFiles = $posts->flatMap->media->pluck('file_path')
            ->push($user->avatar)
            ->filter(fn (?string $path): bool => $path !== null && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://'));

        DB::transaction(function () use ($user, $posts, $commentIds): void {
            // Reports about content that no longer exists are settled, as when moderators remove it.
            Report::where('status', 'pending')
                ->where(fn ($query) => $query
                    ->where(fn ($reports) => $reports->where('reportable_type', Post::class)->whereIn('reportable_id', $posts->modelKeys()))
                    ->orWhere(fn ($reports) => $reports->where('reportable_type', Comment::class)->whereIn('reportable_id', $commentIds)))
                ->update(['status' => 'reviewed']);

            // Deleted one by one so readers' feeds drop the posts live.
            $posts->each->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();
            $user->delete();
        });

        Storage::disk('public')->delete($mediaFiles->values()->all());

        return response()->json([
            'status' => 'success',
            'message' => 'Your account has been deleted.',
        ]);
    }

    /**
     * Check an emailed code and use it up. A wrong guess counts towards the limit even though the request fails.
     */
    protected function consumeCode(User $user, string $purpose, string $code): AccountVerificationCode
    {
        $pending = $user->accountVerificationCodes()->where('purpose', $purpose)->first();

        if (! $pending || ! $pending->codeIsUsable()) {
            throw ValidationException::withMessages(['code' => ['This code is no longer valid. Request a new code.']]);
        }
        if (! $pending->codeMatches($code)) {
            $pending->increment('failed_attempts');

            throw ValidationException::withMessages(['code' => ['That code is incorrect. Please check the email and try again.']]);
        }

        $pending->delete();

        return $pending;
    }

    /**
     * Administrators are removed by another administrator, so the platform is never left without one.
     */
    protected function ensureCanDeleteAccount(User $user): void
    {
        if ($user->isAdmin()) {
            throw ValidationException::withMessages(['purpose' => ['Administrator accounts can’t be deleted from settings. Ask another administrator to remove the account.']]);
        }
    }

    protected function currentTokenId(Request $request): ?int
    {
        $token = $request->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token->id : null;
    }

    /**
     * Delete every API token except the one making this request, returning how many were removed.
     */
    protected function revokeOtherTokens(Request $request): int
    {
        return $request->user()->tokens()
            ->when($this->currentTokenId($request), fn ($tokens, int $currentId) => $tokens->whereKeyNot($currentId))
            ->delete();
    }
}
