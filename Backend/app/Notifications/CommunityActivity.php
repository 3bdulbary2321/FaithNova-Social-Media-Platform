<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Something another member did with your content: a comment, reply, like or follow.
 */
class CommunityActivity extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $context  e.g. post_id, comment_id
     */
    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public User $actor,
        public array $context = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'sender' => [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
                'username' => $this->actor->username,
                'avatar' => $this->actor->avatarUrl(),
            ],
            ...$this->context,
        ];
    }
}
