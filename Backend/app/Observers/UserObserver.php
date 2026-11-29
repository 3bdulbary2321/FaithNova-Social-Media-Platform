<?php

namespace App\Observers;

use App\Models\User;
use App\Support\Realtime;

class UserObserver
{
    /** Profile fields shown next to a member's posts and comments. */
    protected const PUBLIC_FIELDS = ['name', 'username', 'avatar', 'bio', 'institution', 'role'];

    /**
     * Handle the User "created" event.
     */
    public function created(User $user): void
    {
        Realtime::moderation('users.changed', ['user_id' => $user->id]);
    }

    /**
     * Handle the User "updated" event.
     */
    public function updated(User $user): void
    {
        if ($user->wasChanged('blocked_at')) {
            Realtime::moderation('users.changed', ['user_id' => $user->id]);

            if ($user->blocked_at !== null) {
                Realtime::user($user->id, 'account.blocked', ['reason' => $user->block_reason]);
            }
        }

        if ($user->wasChanged(self::PUBLIC_FIELDS)) {
            Realtime::feed('user.updated', ['user_id' => $user->id]);
            Realtime::moderation('users.changed', ['user_id' => $user->id]);
        }
    }

    /**
     * Handle the User "deleted" event.
     */
    public function deleted(User $user): void
    {
        Realtime::moderation('users.changed', ['user_id' => $user->id]);
    }
}
