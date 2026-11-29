<?php

namespace App\Observers;

use App\Models\Post;
use App\Support\Realtime;

class PostObserver
{
    /** Fields whose change alters what readers see on a published post. */
    protected const VISIBLE_FIELDS = ['title', 'content', 'category_id', 'religious_reference', 'scientific_reference'];

    /**
     * Handle the Post "created" event.
     */
    public function created(Post $post): void
    {
        if ($post->status === 'published') {
            Realtime::feed('post.published', ['post_id' => $post->id, 'author_id' => $post->user_id]);
        }

        $this->notifyModeration($post);
    }

    /**
     * Handle the Post "updated" event.
     */
    public function updated(Post $post): void
    {
        if ($post->wasChanged('status')) {
            if ($post->status === 'published') {
                Realtime::feed('post.published', ['post_id' => $post->id, 'author_id' => $post->user_id]);
            } elseif ($post->getOriginal('status') === 'published') {
                Realtime::feed('post.removed', ['post_id' => $post->id, 'author_id' => $post->user_id]);
            }
        } elseif ($post->status === 'published' && $post->wasChanged(self::VISIBLE_FIELDS)) {
            Realtime::feed('post.updated', ['post_id' => $post->id, 'author_id' => $post->user_id]);
        }

        $this->notifyModeration($post);
    }

    /**
     * Handle the Post "deleted" event.
     */
    public function deleted(Post $post): void
    {
        Realtime::feed('post.removed', ['post_id' => $post->id, 'author_id' => $post->user_id]);
        $this->notifyModeration($post);
    }

    protected function notifyModeration(Post $post): void
    {
        Realtime::moderation('posts.changed', ['post_id' => $post->id, 'status' => $post->exists ? $post->status : 'deleted']);
    }
}
