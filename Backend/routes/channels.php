<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// A member's own updates: new notifications, saved posts, account blocked.
Broadcast::channel('App.Models.User.{id}', function (User $user, int $id) {
    return $user->id === $id;
});

// Reports, review queues, member changes and dashboard counters for moderation staff.
Broadcast::channel('moderation', function (User $user) {
    return $user->hasStaffSession() && ! $user->isBlocked();
});
