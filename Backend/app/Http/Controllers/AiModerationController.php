<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Models\ModerationSetting;
use App\Models\Post;
use App\Notifications\ModerationNotice;
use App\Services\AiPostModeration;
use App\Services\GeminiModerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class AiModerationController extends Controller
{
    /**
     * The current AI moderation settings and connection status.
     */
    public function settings(GeminiModerator $gemini): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->settingsPayload(ModerationSetting::current(), $gemini),
        ]);
    }

    /**
     * Change the policy, thresholds or on/off switch (administrators only).
     */
    public function updateSettings(Request $request, GeminiModerator $gemini): JsonResponse
    {
        $validated = $request->validate([
            'ai_enabled' => ['sometimes', 'boolean'],
            'policy' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'delete_threshold' => ['sometimes', 'integer', 'between:2,100'],
            'review_threshold' => ['sometimes', 'integer', 'between:1,99'],
        ]);

        $settings = ModerationSetting::current();
        $deleteAt = $validated['delete_threshold'] ?? $settings->delete_threshold;
        $reviewAt = $validated['review_threshold'] ?? $settings->review_threshold;

        if ($reviewAt >= $deleteAt) {
            return response()->json([
                'status' => 'error',
                'message' => 'The review threshold must be lower than the delete threshold.',
                'errors' => ['review_threshold' => ['The review threshold must be lower than the delete threshold.']],
            ], 422);
        }

        $settings->fill([...$validated, 'updated_by' => $request->user()->id])->save();

        return response()->json([
            'status' => 'success',
            'message' => 'AI moderation settings saved.',
            'data' => $this->settingsPayload($settings->fresh(), $gemini),
        ]);
    }

    /**
     * Score sample text without saving anything, so staff can try the policy and thresholds.
     */
    public function test(Request $request, GeminiModerator $gemini): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:20000'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        if (! $gemini->isConfigured()) {
            return response()->json(['status' => 'error', 'message' => 'GEMINI_API_KEY is not set on the server.'], 503);
        }

        $settings = ModerationSetting::current();

        try {
            $verdict = $gemini->score($settings->effectivePolicy(), $validated);
        } catch (Throwable $exception) {
            return response()->json(['status' => 'error', 'message' => Str::limit($exception->getMessage(), 300)], 502);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                ...$verdict,
                'outcome' => $verdict['score'] === null ? 'review' : $settings->outcomeFor($verdict['score']),
            ],
        ]);
    }

    /**
     * Posts the AI has checked, filtered by what happened to them.
     */
    public function posts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filter' => ['nullable', 'string', 'in:review,passed,removed,failed,all'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $reviewThreshold = ModerationSetting::current()->review_threshold;
        // Published posts the AI scored below the review threshold, i.e. it let them through on its own.
        $passed = fn ($query) => $query->where('status', 'published')->whereNotNull('ai_score')->where('ai_score', '<', $reviewThreshold);

        $query = Post::query()
            ->whereNotNull('ai_checked_at')
            ->with(['user', 'category', 'media', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls']);

        match ($validated['filter'] ?? 'review') {
            'review' => $query->where('status', 'pending'),
            'passed' => $passed($query),
            'removed' => $query->where('status', 'rejected'),
            'failed' => $query->whereNull('ai_score')->where('status', 'published'),
            default => null,
        };

        $posts = $query->latest('ai_checked_at')->latest('id')->paginate($validated['per_page'] ?? 10);

        return response()->json([
            'status' => 'success',
            'data' => PostResource::collection($posts)->response()->getData(true),
            'counts' => [
                'review' => Post::whereNotNull('ai_checked_at')->where('status', 'pending')->count(),
                'passed' => $passed(Post::whereNotNull('ai_checked_at'))->count(),
                'removed' => Post::whereNotNull('ai_checked_at')->where('status', 'rejected')->count(),
                'failed' => Post::whereNotNull('ai_checked_at')->whereNull('ai_score')->where('status', 'published')->count(),
            ],
        ]);
    }

    /**
     * A moderator's final decision on a post the AI flagged or removed.
     */
    public function decide(Request $request, Post $post): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:approve,delete'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'notify_author' => ['sometimes', 'boolean'],
        ]);

        $author = $post->user;
        $title = Str::limit($post->title, 80);
        $notifyAuthor = $author && ($validated['notify_author'] ?? true);

        if ($validated['action'] === 'approve') {
            $post->update(['status' => 'published']);

            if ($notifyAuthor) {
                $author->notify(new ModerationNotice(
                    title: 'Your post is now published',
                    body: "A moderator reviewed your post \"{$title}\" and published it.".(isset($validated['reason']) ? " Note: {$validated['reason']}" : ''),
                    sender: $request->user(),
                    kind: 'content_approved',
                    context: ['post_id' => $post->id],
                ));
            }

            return response()->json([
                'status' => 'success',
                'message' => "Post #{$post->id} approved and published.",
                'data' => new PostResource($post->load(['user', 'category', 'media', 'tags'])),
            ]);
        }

        $postId = $post->id;
        $wasAlreadyRemoved = $post->status === 'rejected';
        $post->deleteWithMedia();

        // An author whose post the AI removed was already told; only write again if the moderator adds something.
        if ($notifyAuthor && (! $wasAlreadyRemoved || isset($validated['reason']))) {
            $author->notify(new ModerationNotice(
                title: 'Your post was removed',
                body: "A moderator removed your post \"{$title}\".".(isset($validated['reason']) ? " Moderator note: {$validated['reason']}" : ''),
                sender: $request->user(),
                kind: 'content_removed',
                context: ['post_title' => $post->title],
            ));
        }

        return response()->json([
            'status' => 'success',
            'message' => "Post #{$postId} deleted permanently.",
        ]);
    }

    /**
     * Run the AI check again, for example after changing the policy or when the first check failed.
     */
    public function rescan(Post $post, AiPostModeration $moderation): JsonResponse
    {
        if (! $moderation->isActive()) {
            return response()->json(['status' => 'error', 'message' => 'AI moderation is turned off or GEMINI_API_KEY is not set.'], 503);
        }

        $result = $moderation->recheck($post);

        if ($result['outcome'] === 'error') {
            return response()->json(['status' => 'error', 'message' => $result['reason']], 502);
        }

        return response()->json([
            'status' => 'success',
            'message' => match ($result['outcome']) {
                'remove' => "Score {$result['score']}: the post was removed.",
                'review' => 'The post is held for review.',
                'allow' => "Score {$result['score']}: the post is fine.",
                default => 'Posts by staff are not checked by the AI.',
            },
            'data' => new PostResource($post->fresh(['user', 'category', 'media', 'tags'])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function settingsPayload(ModerationSetting $settings, GeminiModerator $gemini): array
    {
        return [
            'ai_enabled' => $settings->ai_enabled,
            'policy' => $settings->policy,
            'default_policy' => ModerationSetting::DEFAULT_POLICY,
            'delete_threshold' => $settings->delete_threshold,
            'review_threshold' => $settings->review_threshold,
            'updated_at' => $settings->updated_at?->toISOString(),
            'gemini_configured' => $gemini->isConfigured(),
            'model' => $gemini->model(),
        ];
    }
}
