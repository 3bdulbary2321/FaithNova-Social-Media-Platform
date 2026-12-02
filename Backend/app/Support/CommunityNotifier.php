<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\CommunityActivity;
use Illuminate\Support\Str;

/**
 * Tell members when others interact with them: comments, replies, likes and follows.
 * Nobody is notified about their own actions, and toggling a like or follow on and off
 * does not stack up repeated notifications.
 */
class CommunityNotifier
{
    /**
     * Notify the post author about a new comment, and the parent comment's author about a reply.
     */
    public static function commented(Comment $comment): void
    {
        $actor = $comment->user;
        $post = $comment->post;
        if (! $actor || ! $post) {
            return;
        }

        $context = ['post_id' => $post->id, 'comment_id' => $comment->id];
        $excerpt = Str::limit($comment->content, 140);
        $parentAuthor = $comment->parent_id ? $comment->parent?->user : null;

        if ($parentAuthor && ! $parentAuthor->is($actor) && $parentAuthor->wantsNotification('reply')) {
            $parentAuthor->notify(new CommunityActivity('reply', "{$actor->name} replied to your comment", $excerpt, $actor, $context));
        }

        $postAuthor = $post->user;
        if ($postAuthor && ! $postAuthor->is($actor) && ! $postAuthor->is($parentAuthor) && $postAuthor->wantsNotification('comment')) {
            $postAuthor->notify(new CommunityActivity('comment', "{$actor->name} commented on “".Str::limit($post->title, 60).'”', $excerpt, $actor, $context));
        }
    }

    /**
     * Notify the post author about a like or an "insightful" reaction.
     */
    public static function reacted(Reaction $reaction): void
    {
        $actor = $reaction->user;
        $post = $reaction->post;
        $author = $post?->user;
        if (! $actor || ! $author || $author->is($actor)) {
            return;
        }

        $verb = $reaction->type === 'insightful' ? 'found your post insightful' : 'liked your post';
        static::sendOnce($author, new CommunityActivity('reaction', "{$actor->name} {$verb}", Str::limit($post->title, 120), $actor, ['post_id' => $post->id, 'reaction' => $reaction->type]));
    }

    /**
     * Notify a comment's author that someone liked it.
     */
    public static function commentLiked(Comment $comment, User $actor): void
    {
        $author = $comment->user;
        if (! $author || $author->is($actor)) {
            return;
        }

        static::sendOnce($author, new CommunityActivity('comment_like', "{$actor->name} liked your comment", Str::limit($comment->content, 140), $actor, ['post_id' => $comment->post_id, 'comment_id' => $comment->id]));
    }

    /**
     * Notify a member about a new follower.
     */
    public static function followed(User $actor, User $followed): void
    {
        if ($followed->is($actor)) {
            return;
        }

        static::sendOnce($followed, new CommunityActivity('follow', "{$actor->name} started following you", 'See their profile and posts.', $actor, ['user_id' => $actor->id, 'username' => $actor->username]));
    }

    /**
     * Skip the notification when an unread one for the same action by the same person already exists.
     */
    protected static function sendOnce(User $recipient, CommunityActivity $notification): void
    {
        if (! $recipient->wantsNotification($notification->kind)) {
            return;
        }

        $duplicate = $recipient->unreadNotifications()
            ->where('data->kind', $notification->kind)
            ->where('data->sender->id', $notification->actor->id)
            ->when(isset($notification->context['post_id']), fn ($query) => $query->where('data->post_id', $notification->context['post_id']))
            ->when(isset($notification->context['comment_id']), fn ($query) => $query->where('data->comment_id', $notification->context['comment_id']))
            ->when(isset($notification->context['reaction']), fn ($query) => $query->where('data->reaction', $notification->context['reaction']))
            ->exists();

        if (! $duplicate) {
            $recipient->notify($notification);
        }
    }
}
