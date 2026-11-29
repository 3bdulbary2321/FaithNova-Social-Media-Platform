<?php

namespace App\Observers;

use App\Models\Comment;
use App\Support\CommunityNotifier;
use App\Support\Realtime;

class CommentObserver
{
    /**
     * Handle the Comment "created" event.
     */
    public function created(Comment $comment): void
    {
        $this->broadcast($comment);
        CommunityNotifier::commented($comment);
    }

    /**
     * Handle the Comment "updated" event.
     */
    public function updated(Comment $comment): void
    {
        if ($comment->wasChanged('content')) {
            $this->broadcast($comment);
        }
    }

    /**
     * Handle the Comment "deleted" event.
     */
    public function deleted(Comment $comment): void
    {
        $this->broadcast($comment);
    }

    protected function broadcast(Comment $comment): void
    {
        Realtime::feed('comment.changed', [
            'post_id' => $comment->post_id,
            'comment_id' => $comment->id,
            'comments_count' => Comment::where('post_id', $comment->post_id)->count(),
        ]);
        Realtime::moderation('comments.changed', ['comment_id' => $comment->id]);
    }
}
