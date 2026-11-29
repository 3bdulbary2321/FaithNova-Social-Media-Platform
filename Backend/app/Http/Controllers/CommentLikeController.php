<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Support\CommunityNotifier;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentLikeController extends Controller
{
    /**
     * Like a comment, or remove the like when the member already liked it.
     */
    public function toggle(Request $request, Comment $comment): JsonResponse
    {
        abort_unless($comment->post?->status === 'published', 404);

        $changes = $comment->likers()->toggle($request->user()->id);
        $liked = ! empty($changes['attached']);
        $likesCount = $comment->likers()->count();

        if ($liked) {
            CommunityNotifier::commentLiked($comment, $request->user());
        }

        Realtime::feed('comment.liked', [
            'post_id' => $comment->post_id,
            'comment_id' => $comment->id,
            'likes_count' => $likesCount,
        ]);

        return response()->json([
            'status' => 'success',
            'liked' => $liked,
            'likes_count' => $likesCount,
        ]);
    }
}
