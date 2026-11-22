<?php

namespace App\Services;

use App\Models\ModerationSetting;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ModerationNotice;
use App\Notifications\PostFlaggedByAi;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Scores a post with Gemini and applies the administrator's thresholds:
 * at or above the delete threshold the post is taken down at once, between the two thresholds
 * it is held for a moderator, and below the review threshold it stays published.
 *
 * The AI can only hide posts. Once it holds a post, only a moderator can publish it.
 */
class AiPostModeration
{
    public function __construct(protected GeminiModerator $gemini) {}

    /**
     * Whether posts are currently being checked.
     */
    public function isActive(): bool
    {
        return $this->gemini->isConfigured() && ModerationSetting::current()->ai_enabled;
    }

    /**
     * Check a member's post and act on the verdict.
     *
     * When Gemini is too slow to answer while the author waits, the post is hidden and the check
     * finishes in the background right after the response is sent.
     *
     * @param  bool  $inBackground  True for the follow-up check, which may wait longer.
     * @param  string|null  $statusIfAllowed  The status a post that passes should get (defaults to its current status).
     * @return array{outcome: 'allow'|'review'|'remove'|'checking'|'skipped'|'error', score: int|null, reason: string|null}
     */
    public function moderate(Post $post, bool $inBackground = false, ?string $statusIfAllowed = null): array
    {
        $settings = ModerationSetting::current();
        $post->loadMissing(['user', 'category']);
        $statusIfAllowed ??= $post->status;

        if (! $settings->ai_enabled || ! $this->gemini->isConfigured() || $post->user?->isModerator()) {
            return ['outcome' => 'skipped', 'score' => null, 'reason' => null];
        }

        try {
            $verdict = $this->score($post, $settings, $inBackground);
        } catch (GeminiRequestFailed $exception) {
            return $this->handleFailure($post, $exception, $inBackground, $statusIfAllowed);
        }

        return $this->apply($post, $settings, $verdict, $statusIfAllowed);
    }

    /**
     * A moderator asked for a fresh check. Waits longer, and leaves the post untouched if Gemini fails.
     *
     * @return array{outcome: 'allow'|'review'|'remove'|'skipped'|'error', score: int|null, reason: string|null}
     */
    public function recheck(Post $post): array
    {
        $settings = ModerationSetting::current();
        $post->loadMissing(['user', 'category']);

        if ($post->user?->isModerator()) {
            return ['outcome' => 'skipped', 'score' => null, 'reason' => null];
        }

        try {
            $verdict = $this->score($post, $settings, inBackground: true);
        } catch (GeminiRequestFailed $exception) {
            return ['outcome' => 'error', 'score' => null, 'reason' => Str::limit($exception->getMessage(), 300)];
        }

        return $this->apply($post, $settings, $verdict, $post->status);
    }

    /**
     * @return array{score: int|null, reason: string}
     *
     * @throws GeminiRequestFailed
     */
    protected function score(Post $post, ModerationSetting $settings, bool $inBackground): array
    {
        return $this->gemini->score($settings->effectivePolicy(), [
            'title' => $post->title,
            'content' => $post->content,
            'category' => $post->category?->name,
            'religious_reference' => $post->religious_reference,
            'scientific_reference' => $post->scientific_reference,
        ], $inBackground ? (int) config('services.gemini.background_timeout', 60) : null);
    }

    /**
     * Save the verdict, change the post's status according to the thresholds, and notify people.
     *
     * @param  array{score: int|null, reason: string}  $verdict
     * @return array{outcome: 'allow'|'review'|'remove', score: int|null, reason: string}
     */
    protected function apply(Post $post, ModerationSetting $settings, array $verdict, string $statusIfAllowed): array
    {
        // Gemini refused to read the content at all: never publish that unseen, let a person decide.
        $outcome = $verdict['score'] === null ? 'review' : $settings->outcomeFor($verdict['score']);

        $post->forceFill([
            'ai_score' => $verdict['score'],
            'ai_reason' => $verdict['reason'],
            'ai_checked_at' => now(),
            'status' => match ($outcome) {
                'remove' => 'rejected',
                'review' => 'pending',
                default => $statusIfAllowed,
            },
        ])->save();

        if ($outcome !== 'allow') {
            $this->notify($post, $outcome);
        }

        return ['outcome' => $outcome, 'score' => $verdict['score'], 'reason' => $verdict['reason']];
    }

    /**
     * @return array{outcome: 'review'|'checking'|'error', score: null, reason: null}
     */
    protected function handleFailure(Post $post, GeminiRequestFailed $exception, bool $inBackground, string $statusIfAllowed): array
    {
        Log::warning('AI moderation could not check a post.', [
            'post_id' => $post->id,
            'background' => $inBackground,
            'error' => $exception->getMessage(),
        ]);

        $error = Str::limit($exception->getMessage(), 300);

        // Slow or temporarily failing: hide the post now and try again, with more time, once the author has their answer.
        if ($exception->transient && ! $inBackground) {
            $post->forceFill([
                'status' => 'pending',
                'ai_score' => null,
                'ai_reason' => "The AI check is taking longer than usual and continues in the background. ({$error})",
                'ai_checked_at' => now(),
            ])->save();

            $postId = $post->id;
            dispatch(function () use ($postId, $statusIfAllowed) {
                if ($post = Post::find($postId)) {
                    app(AiPostModeration::class)->moderate($post, inBackground: true, statusIfAllowed: $statusIfAllowed);
                }
            })->afterResponse();

            return ['outcome' => 'checking', 'score' => null, 'reason' => null];
        }

        // The background retry failed as well: keep the post hidden and hand the decision to a moderator.
        if ($exception->transient) {
            $post->forceFill([
                'status' => 'pending',
                'ai_score' => null,
                'ai_reason' => "The AI could not check this post, so it is waiting for a moderator. ({$error})",
                'ai_checked_at' => now(),
            ])->save();

            $this->notify($post, 'review');

            return ['outcome' => 'review', 'score' => null, 'reason' => null];
        }

        // A configuration problem (bad key, quota) would otherwise block every post on the site, so publish and flag it.
        $post->forceFill([
            'ai_score' => null,
            'ai_reason' => "The AI check could not run. ({$error})",
            'ai_checked_at' => now(),
        ])->save();

        return ['outcome' => 'error', 'score' => null, 'reason' => null];
    }

    /**
     * Tell the author what happened and alert the moderation team.
     *
     * @param  'review'|'remove'  $outcome
     */
    protected function notify(Post $post, string $outcome): void
    {
        $title = Str::limit($post->title, 80);

        $post->user?->notify($outcome === 'remove'
            ? new ModerationNotice(
                title: 'Your post was removed',
                body: "Our automatic review found that your post \"{$title}\" does not follow the community policy. Reason: {$post->ai_reason} If you believe this is a mistake, reply to the moderation team.",
                kind: 'content_removed',
                context: ['post_id' => $post->id, 'automated' => true],
            )
            : new ModerationNotice(
                title: 'Your post is waiting for review',
                body: "Your post \"{$title}\" will appear once a moderator has reviewed it.",
                kind: 'content_under_review',
                context: ['post_id' => $post->id, 'automated' => true],
            ));

        $staff = User::whereIn('role', ['admin', 'moderator'])->whereNull('blocked_at')->get();
        Notification::send($staff, new PostFlaggedByAi($post, $outcome));
    }
}
