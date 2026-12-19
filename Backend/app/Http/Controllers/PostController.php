<?php

namespace App\Http\Controllers;

use App\Http\Requests\Post\StorePostRequest;
use App\Http\Requests\Post\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\PostMedia;
use App\Services\AiPostModeration;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PostController extends Controller
{
    /**
     * Display a paginated feed of published posts.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Post::where('status', 'published')
            ->with(['user', 'category', 'media', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls']);

        // Filter by category ID or slug
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        } elseif ($request->filled('category')) {
            $categoryIdentifier = $request->input('category');
            $query->whereHas('category', function ($q) use ($categoryIdentifier) {
                $q->where('slug', $categoryIdentifier)
                    ->orWhere('id', $categoryIdentifier);
            });
        }

        // Sorting: 'popular', 'insightful', or default 'latest'
        $sort = $request->input('sort', 'latest');
        if ($sort === 'popular') {
            $query->orderByDesc('reactions_count')->latest('id');
        } elseif ($sort === 'insightful') {
            $query->orderByDesc('insightfuls_count')->latest('id');
        } else {
            $query->latest('id');
        }

        $perPage = (int) $request->input('per_page', 10);
        $posts = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => PostResource::collection($posts)->response()->getData(true),
        ]);
    }

    /**
     * Search published posts using MySQL Full-Text search.
     */
    public function search(Request $request): JsonResponse
    {
        $searchTerm = trim((string) ($request->input('q') ?? $request->input('query', '')));

        if (empty($searchTerm)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please provide a non-empty search query parameter (e.g., ?q=quantum).',
            ], 422);
        }

        $query = Post::where('status', 'published')
            ->with(['user', 'category', 'media', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls']);

        // Check database driver: MySQL/MariaDB natively supports fulltext search
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $query->where(function ($q) use ($searchTerm) {
                $likeTerm = '%'.$searchTerm.'%';
                $q->where('title', 'like', $likeTerm)
                    ->orWhere('content', 'like', $likeTerm)
                    ->orWhere('religious_reference', 'like', $likeTerm)
                    ->orWhere('scientific_reference', 'like', $likeTerm)
                    ->orWhereHas('tags', fn ($tags) => $tags->where('name', 'like', $likeTerm));
            });
        } else {
            $query->where(function ($q) use ($searchTerm) {
                $q->whereFullText(['title', 'content', 'religious_reference', 'scientific_reference'], $searchTerm)
                    ->orWhereHas('tags', fn ($tags) => $tags->where('name', 'like', '%'.$searchTerm.'%'));
            });
        }

        $perPage = (int) $request->input('per_page', 10);
        $posts = $query->latest('id')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'query' => $searchTerm,
            'data' => PostResource::collection($posts)->response()->getData(true),
        ]);
    }

    /**
     * Display the specified post with author, media, counts, and nested discussion.
     */
    public function show(string|int $id, Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum') ?? $request->user();

        $post = Post::with([
            'user',
            'category',
            'media',
            'tags',
            'rootComments' => function ($query) use ($viewer) {
                $query->withLikeData($viewer)
                    ->with(['user', 'replies' => fn ($replies) => $replies->withLikeData($viewer)->with('user')])
                    ->latest('id');
            },
        ])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls'])
            ->find($id);

        if (! $post) {
            return response()->json([
                'status' => 'error',
                'message' => "Post #{$id} not found.",
            ], 404);
        }

        // Only allow author or moderator/admin to preview unpublished posts
        if ($post->status !== 'published') {
            $currentUser = $request->user('sanctum') ?? $request->user();
            if (! $currentUser || ($currentUser->id !== $post->user_id && ! $currentUser->isModerator())) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Post is currently under academic review or not publicly available.',
                ], 403);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => new PostResource($post),
        ]);
    }

    /**
     * Store a newly created post with optional multimedia attachments.
     */
    public function store(StorePostRequest $request, AiPostModeration $aiModeration): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        // Members may only publish or keep a draft; staff can set any status.
        $status = $validated['status'] ?? 'published';
        if (! $user->isModerator() && $status !== 'pending') {
            $status = 'published';
        }

        // Create post and store media attachments inside a DB Transaction
        $post = DB::transaction(function () use ($request, $validated, $user, $status) {
            $post = Post::create([
                'user_id' => $user->id,
                'category_id' => $validated['category_id'],
                'title' => $validated['title'],
                'content' => $validated['content'],
                'religious_reference' => $validated['religious_reference'] ?? null,
                'scientific_reference' => $validated['scientific_reference'] ?? null,
                'status' => $status,
            ]);

            $post->syncTagNames($validated['tags'] ?? []);

            $this->storeMedia($post, $request->file('media', []));

            return $post;
        });

        $moderation = $aiModeration->moderate($post);

        $post->load(['user', 'category', 'media', 'tags'])
            ->loadCount(['comments', 'reactions', 'likes', 'insightfuls']);

        return response()->json([
            'status' => 'success',
            'message' => $this->moderationMessage($moderation, 'Post published successfully.'),
            'data' => new PostResource($post),
            'moderation' => $this->moderationSummary($moderation),
        ], 201);
    }

    /**
     * Update the specified post.
     */
    public function update(UpdatePostRequest $request, Post $post, AiPostModeration $aiModeration): JsonResponse
    {
        $user = $request->user();

        // Authorization check: only post owner or staff can edit
        if ($user->id !== $post->user_id && ! $user->isModerator()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. You do not have permission to modify this post.',
            ], 403);
        }

        $validated = $request->validated();

        // Only staff may change a post's status, otherwise an author could republish a post held for review.
        $attributes = collect($validated)->except($user->isModerator() ? ['media', 'remove_media', 'tags'] : ['media', 'remove_media', 'status', 'tags'])->toArray();

        $removedFiles = [];
        DB::transaction(function () use ($request, $attributes, $validated, $post, &$removedFiles) {
            $post->update($attributes);

            // Tags and attachments live in their own tables, so the post observer does not see them change.
            $tagsChanged = array_key_exists('tags', $validated) && $post->syncTagNames($validated['tags'] ?? []);

            // Only the post's own attachments can be removed: ids of other posts' files are ignored.
            $removed = $post->media()->whereIn('id', $validated['remove_media'] ?? [])->get();
            $removedFiles = $removed->pluck('file_path')->all();
            PostMedia::whereKey($removed->modelKeys())->delete();

            $added = $this->storeMedia($post, $request->file('media', []));

            if (($tagsChanged || $removed->isNotEmpty() || $added > 0) && $post->status === 'published') {
                Realtime::feed('post.updated', ['post_id' => $post->id, 'author_id' => $post->user_id]);
            }
        });

        // Delete the files only once the database change is committed.
        $this->deleteStoredFiles($removedFiles);

        // Re-check the text when a member edits it, so an approved post cannot be swapped for spam later.
        $moderation = ['outcome' => 'skipped', 'score' => null, 'reason' => null];
        if (! $user->isModerator() && $post->wasChanged(['title', 'content', 'category_id', 'religious_reference', 'scientific_reference'])) {
            $moderation = $aiModeration->moderate($post);
        }

        $post->load(['user', 'category', 'media', 'tags'])
            ->loadCount(['comments', 'reactions', 'likes', 'insightfuls']);

        return response()->json([
            'status' => 'success',
            'message' => $this->moderationMessage($moderation, 'Post updated successfully.'),
            'data' => new PostResource($post),
            'moderation' => $this->moderationSummary($moderation),
        ]);
    }

    /**
     * Save uploaded files on the public disk and attach them to the post.
     *
     * @param  array<int, UploadedFile>  $files
     * @return int The number of files attached.
     */
    protected function storeMedia(Post $post, array $files): int
    {
        foreach ($files as $file) {
            $mime = (string) $file->getMimeType();
            $mediaType = match (true) {
                str_starts_with($mime, 'image/') => 'image',
                str_starts_with($mime, 'video/') => 'video',
                default => 'document',
            };

            $filename = 'post_'.$post->id.'_'.uniqid().'.'.$file->getClientOriginalExtension();

            PostMedia::create([
                'post_id' => $post->id,
                'file_path' => $file->storeAs('posts', $filename, 'public'),
                'media_type' => $mediaType,
            ]);
        }

        return count($files);
    }

    /**
     * Delete attachment files kept on the public disk. External URLs (seeded demo media) are left alone.
     *
     * @param  array<int, string>  $paths
     */
    protected function deleteStoredFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /**
     * What to tell the author after the AI check.
     *
     * @param  array{outcome: string, score: int|null, reason: string|null}  $moderation
     */
    protected function moderationMessage(array $moderation, string $default): string
    {
        return match ($moderation['outcome']) {
            'remove' => 'Your post was not published because it does not follow the community policy. '.$moderation['reason'],
            'review' => 'Your post was sent to the moderators and will appear once it has been reviewed.',
            'checking' => 'Your post is being checked against the community policy and will appear in a moment.',
            default => $default,
        };
    }

    /**
     * The part of the AI verdict the author is allowed to see (never the raw score).
     *
     * @param  array{outcome: string, score: int|null, reason: string|null}  $moderation
     * @return array{outcome: string, reason: string|null}
     */
    protected function moderationSummary(array $moderation): array
    {
        return [
            'outcome' => $moderation['outcome'],
            'reason' => $moderation['outcome'] === 'remove' ? $moderation['reason'] : null,
        ];
    }

    /**
     * Remove the specified post and its physical media files from storage.
     */
    public function destroy(Request $request, Post $post): JsonResponse
    {
        $user = $request->user();

        // Authorization check: only post owner or staff can delete
        if ($user->id !== $post->user_id && ! $user->isModerator()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. You do not have permission to delete this post.',
            ], 403);
        }

        $this->deleteStoredFiles($post->media->pluck('file_path')->all());

        $post->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Post and associated media deleted successfully.',
        ]);
    }
}
