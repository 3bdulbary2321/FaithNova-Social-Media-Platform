<?php

namespace App\Models;

use App\Notifications\RegistrationCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * A sign-up that is waiting for its owner to confirm the emailed verification code.
 */
class PendingRegistration extends Model
{
    use MassPrunable;

    /** How long an emailed code stays valid. */
    public const CODE_LIFETIME_MINUTES = 10;

    /** How long a member must wait before another code can be emailed. */
    public const RESEND_COOLDOWN_SECONDS = 60;

    /** Wrong guesses allowed before the code stops working and a new one must be requested. */
    public const MAX_FAILED_ATTEMPTS = 5;

    protected $fillable = [
        'email',
        'name',
        'username',
        'password',
        'bio',
        'institution',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'code_sent_at' => 'datetime',
        ];
    }

    /**
     * Seconds left before another code may be emailed.
     */
    public function secondsUntilResend(): int
    {
        if (! $this->code_sent_at) {
            return 0;
        }

        return max(0, self::RESEND_COOLDOWN_SECONDS - (int) $this->code_sent_at->diffInSeconds(now()));
    }

    /**
     * Generate a fresh 6-digit code, store its hash and email it to the address being registered.
     */
    public function sendNewCode(): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->forceFill([
            'code_hash' => Hash::make($code),
            'failed_attempts' => 0,
            'code_expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
            'code_sent_at' => now(),
        ])->save();

        Notification::route('mail', $this->email)->notify(new RegistrationCode($code, $this->name));
    }

    public function codeIsUsable(): bool
    {
        return $this->code_expires_at->isFuture() && $this->failed_attempts < self::MAX_FAILED_ATTEMPTS;
    }

    public function codeMatches(string $code): bool
    {
        return Hash::check($code, $this->code_hash);
    }

    /**
     * Forget abandoned sign-ups a day after their last code expired.
     */
    public function prunable(): Builder
    {
        return static::where('code_expires_at', '<', now()->subDay());
    }
}
