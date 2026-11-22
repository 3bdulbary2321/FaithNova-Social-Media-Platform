<?php

namespace App\Notifications;

use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Alerts moderation staff that the AI removed a post or is holding one for a human decision.
 */
class PostFlaggedByAi extends Notification
{
    use Queueable;

    /**
     * @param  'review'|'remove'  $outcome
     */
    public function __construct(public Post $post, public string $outcome) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, title: string, body: string, outcome: string, post_id: int, ai_score: int|null, author: array{id: int|null, name: string|null, username: string|null}}
     */
    public function toArray(object $notifiable): array
    {
        $author = $this->post->user;
        $score = $this->post->ai_score === null ? 'not scored' : "score {$this->post->ai_score}/100";

        return [
            'kind' => 'ai_flag',
            'title' => $this->outcome === 'remove' ? 'AI removed a post' : 'AI flagged a post for review',
            'body' => '"'.Str::limit($this->post->title, 70)."\" by {$author?->name} ({$score}): {$this->post->ai_reason}",
            'outcome' => $this->outcome,
            'post_id' => $this->post->id,
            'ai_score' => $this->post->ai_score,
            'author' => [
                'id' => $author?->id,
                'name' => $author?->name,
                'username' => $author?->username,
            ],
        ];
    }
}
