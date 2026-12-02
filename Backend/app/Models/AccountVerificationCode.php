<?php

namespace App\Models;

use App\Notifications\AccountSecurityCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * An emailed one-time code a signed-in member must enter before a sensitive account change goes through.
 */
class AccountVerificationCode extends Model
{
    use MassPrunable;

    public const PURPOSE_PASSWORD = 'password';

    public const PURPOSE_EMAIL = 'email';

    public const PURPOSE_DELETE = 'delete';

    /** @var list<string> */
    public const PURPOSES = [self::PURPOSE_PASSWORD, self::PURPOSE_EMAIL, self::PURPOSE_DELETE];

    /** How long an emailed code stays valid. */
    public const CODE_LIFETIME_MINUTES = 10;

    /** How long a member must wait before another code for the same change can be emailed. */
    public const RESEND_COOLDOWN_SECONDS = 60;

    /** Wrong guesses allowed before the code stops working and a new one must be requested. */
    public const MAX_FAILED_ATTEMPTS = 5;

    protected $fillable = [
        'user_id',
        'purpose',
        'new_email',
    ];

    protected $hidden = [
        'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'code_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
     * Where the code is emailed: the new address for an email change (proving the member owns it), otherwise the current one.
     */
    public function recipientEmail(): string
    {
        return $this->purpose === self::PURPOSE_EMAIL ? $this->new_email : $this->user->email;
    }

    /**
     * Generate a fresh 6-digit code, store its hash and email it.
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

        Notification::route('mail', $this->recipientEmail())->notify(new AccountSecurityCode($code, $this->purpose, $this->user->name));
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
     * Forget codes a day after they expired.
     */
    public function prunable(): Builder
    {
        return static::where('code_expires_at', '<', now()->subDay());
    }
}
