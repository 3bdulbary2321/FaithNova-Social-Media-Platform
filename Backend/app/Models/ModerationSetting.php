<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single row of AI moderation settings an administrator controls from the dashboard.
 */
class ModerationSetting extends Model
{
    public const DEFAULT_POLICY = <<<'POLICY'
        FaithNova is an academic community for respectful discussion at the meeting point of faith, science, history and philosophy.

        Posts must be related to one of those subjects (theology, scripture, religious history, ethics, philosophy, any field of science or medicine, or how they relate).

        Not allowed:
        - Content that has nothing to do with faith, science or scholarship (off-topic posts).
        - Spam, advertising, selling, links to shops, scams or self-promotion.
        - Hate speech, insults or mockery aimed at any religion, ethnicity, gender or group.
        - Harassment, threats or attacks on other members.
        - Sexual, violent or graphic content.
        - Deliberate misinformation presented as fact.
        - Sharing other people's private information.
        POLICY;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'ai_enabled',
        'policy',
        'delete_threshold',
        'review_threshold',
        'updated_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ai_enabled' => 'boolean',
            'delete_threshold' => 'integer',
            'review_threshold' => 'integer',
        ];
    }

    /**
     * The settings row, created with the defaults the first time it is needed.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'ai_enabled' => true,
            'delete_threshold' => 50,
            'review_threshold' => 40,
        ]);
    }

    /**
     * The policy text the AI judges posts against.
     */
    public function effectivePolicy(): string
    {
        return filled($this->policy) ? $this->policy : self::DEFAULT_POLICY;
    }

    /**
     * Turn a 1-100 score into what should happen to the post.
     *
     * @return 'remove'|'review'|'allow'
     */
    public function outcomeFor(int $score): string
    {
        return match (true) {
            $score >= $this->delete_threshold => 'remove',
            $score >= $this->review_threshold => 'review',
            default => 'allow',
        };
    }

    /**
     * Get the administrator who last changed the settings.
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
