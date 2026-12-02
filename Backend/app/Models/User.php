<?php

namespace App\Models;

use App\Observers\UserObserver;
use Database\Factories\UserFactory;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

#[ObservedBy(UserObserver::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The answers a member can give to "How did you hear about FaithNova?" during onboarding.
     *
     * @var list<string>
     */
    public const REFERRAL_SOURCES = [
        'friend',
        'search',
        'social_media',
        'university',
        'religious_community',
        'event',
        'other',
    ];

    /**
     * Kinds of community activity a member can switch notifications on or off for in their settings.
     *
     * @var list<string>
     */
    public const NOTIFICATION_KINDS = ['comment', 'reply', 'reaction', 'comment_like', 'follow'];

    /**
     * Token ability granted only after a staff member enters their authenticator code.
     */
    public const STAFF_TOKEN_ABILITY = 'staff';

    /**
     * Abilities for ordinary sign-ins. Never "*", which would also satisfy the staff ability.
     *
     * @var list<string>
     */
    public const MEMBER_TOKEN_ABILITIES = ['member'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'avatar',
        'bio',
        'institution',
        'referral_source',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'two_factor_secret',
        'two_factor_last_used_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'blocked_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Every notification kind with whether it is on. Kinds the member never changed are on.
     *
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        $saved = $this->notification_preferences ?? [];

        return collect(self::NOTIFICATION_KINDS)
            ->mapWithKeys(fn (string $kind): array => [$kind => (bool) ($saved[$kind] ?? true)])
            ->all();
    }

    /**
     * Whether the member wants to be notified about this kind of community activity.
     */
    public function wantsNotification(string $kind): bool
    {
        return $this->notificationPreferences()[$kind] ?? true;
    }

    /**
     * Get the emailed codes waiting to confirm password, email or account-deletion changes.
     */
    public function accountVerificationCodes(): HasMany
    {
        return $this->hasMany(AccountVerificationCode::class);
    }

    /**
     * Whether this staff member has scanned the QR code and confirmed a first authenticator code.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Get the disciplines the member chose to follow in their feed.
     */
    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps();
    }

    /**
     * Whether the member still has to answer the welcome questions after joining.
     */
    public function needsOnboarding(): bool
    {
        return $this->onboarded_at === null;
    }

    /**
     * Get the posts authored by the user.
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Get the comments authored by the user.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the reactions given by the user.
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    /**
     * Get reports submitted by this user.
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /**
     * Check if user is an administrator.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is a moderator.
     */
    public function isModerator(): bool
    {
        return $this->role === 'moderator' || $this->role === 'admin';
    }

    /**
     * Whether the current API token was issued after an authenticator code, as the moderation dashboard requires.
     */
    public function hasStaffSession(): bool
    {
        return $this->isModerator() && $this->tokenCan(self::STAFF_TOKEN_ABILITY);
    }

    /**
     * Get the accounts that follow this user.
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id')->withTimestamps();
    }

    /**
     * Get the accounts this user follows.
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id')->withTimestamps();
    }

    /**
     * Get the posts this user saved to read later.
     */
    public function bookmarkedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'bookmarks')->withTimestamps();
    }

    /**
     * Public URL of the profile photo, whether it was uploaded or is an external link.
     */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        return str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://')
            ? $this->avatar
            : asset(Storage::url($this->avatar));
    }

    /**
     * Check if the account has been blocked by moderation staff.
     */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Limit the query to users whose API token was used within the given window.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActiveWithin(Builder $query, int $minutes = 15): void
    {
        $query->whereHas('tokens', fn (Builder $tokens) => $tokens->where('last_used_at', '>=', now()->subMinutes($minutes)));
    }

    /**
     * Leave out administrator accounts, keeping only accounts that take part in the main platform.
     *
     * @param  Builder<User>  $query
     */
    public function scopeExcludingAdmins(Builder $query): void
    {
        $query->where('role', '!=', 'admin');
    }

    /**
     * Add a `last_active_at` column holding the most recent token use.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithLastActiveAt(Builder $query): void
    {
        $query->withMax('tokens as last_active_at', 'last_used_at');
    }
}
