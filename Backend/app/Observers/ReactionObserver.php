<?php

namespace App\Observers;

use App\Models\Reaction;
use App\Support\CommunityNotifier;
use App\Support\Realtime;

class ReactionObserver
{
    /**
     * Handle the Reaction "created" event.
     */
    public function created(Reaction $reaction): void
    {
        $this->broadcast($reaction);
        CommunityNotifier::reacted($reaction);
    }

    /**
     * Handle the Reaction "updated" event.
     */
    public function updated(Reaction $reaction): void
    {
        $this->broadcast($reaction);

        if ($reaction->wasChanged('type')) {
            CommunityNotifier::reacted($reaction);
        }
    }

    /**
     * Handle the Reaction "deleted" event.
     */
    public function deleted(Reaction $reaction): void
    {
        $this->broadcast($reaction);
    }

    /**
     * Send the post's fresh like and insightful totals.
     */
    protected function broadcast(Reaction $reaction): void
    {
        $counts = Reaction::where('post_id', $reaction->post_id)
            ->selectRaw("sum(type = 'like') as likes, sum(type = 'insightful') as insightfuls")
            ->first();

        Realtime::feed('post.reacted', [
            'post_id' => $reaction->post_id,
            'likes_count' => (int) $counts?->likes,
            'insightfuls_count' => (int) $counts?->insightfuls,
        ]);
    }
}
