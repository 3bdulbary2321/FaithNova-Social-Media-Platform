<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookmarkController extends Controller
{
    /**
     * List the signed-in member's saved posts that are still published, most recently saved first.
     */
    public function index(Request $request): JsonResponse
    {
        $posts = $request->user()->bookmarkedPosts()
            ->where('status', 'published')
            ->with(['user', 'category', 'media', 'tags'])
            ->withCount(['comments', 'reactions', 'likes', 'insightfuls'])
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => PostResource::collection($posts),
        ]);
    }

    /**
     * Save a published post for the signed-in member. Saving twice is harmless.
     */
    public function store(Request $request, Post $post): JsonResponse
    {
        abort_unless($post->status === 'published', 404);

        $request->user()->bookmarkedPosts()->syncWithoutDetaching([$post->id]);
        Realtime::user($request->user()->id, 'bookmarks.changed', ['post_id' => $post->id, 'bookmarked' => true]);

        return response()->json([
            'status' => 'success',
            'message' => 'Post saved.',
            'bookmarked' => true,
        ]);
    }

    /**
     * Remove a post from the signed-in member's saved posts.
     */
    public function destroy(Request $request, Post $post): JsonResponse
    {
        $request->user()->bookmarkedPosts()->detach($post->id);
        Realtime::user($request->user()->id, 'bookmarks.changed', ['post_id' => $post->id, 'bookmarked' => false]);

        return response()->json([
            'status' => 'success',
            'message' => 'Post removed from saved.',
            'bookmarked' => false,
        ]);
    }
}
