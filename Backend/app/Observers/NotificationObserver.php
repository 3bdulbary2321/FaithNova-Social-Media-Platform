<?php

namespace App\Observers;

use App\Models\User;
use App\Support\Realtime;
use Illuminate\Notifications\DatabaseNotification;

class NotificationObserver
{
    /**
     * Tell the recipient a new notification arrived so their bell updates right away.
     */
    public function created(DatabaseNotification $notification): void
    {
        if ($notification->notifiable_type === User::class) {
            Realtime::user((int) $notification->notifiable_id, 'notification.created', ['kind' => $notification->data['kind'] ?? 'message']);
        }
    }
}
