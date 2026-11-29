<?php

namespace App\Support;

use App\Events\RealtimeUpdate;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push live updates to the platform and the moderation dashboard.
 *
 * Messages go out only after the surrounding database transaction commits, so a client that
 * re-fetches on receipt always sees the change. If Reverb is unreachable the action itself still
 * succeeds; the failure is logged and clients catch up on their next refresh.
 */
class Realtime
{
    /** Public channel every visitor of the platform listens to. */
    public const FEED_CHANNEL = 'feed';

    /** Private channel for moderators and admins. */
    public const MODERATION_CHANNEL = 'moderation';

    /**
     * Something visible on the public platform changed (posts, comments, reactions, follows).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function feed(string $type, array $payload = []): void
    {
        static::send(new Channel(self::FEED_CHANNEL), $type, $payload);
    }

    /**
     * Something the moderation dashboard shows changed (reports, queues, members, counters).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function moderation(string $type, array $payload = []): void
    {
        static::send(new PrivateChannel(self::MODERATION_CHANNEL), $type, $payload);
    }

    /**
     * Something that concerns one signed-in member only (notifications, saved posts, their account).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function user(int $userId, string $type, array $payload = []): void
    {
        static::send(new PrivateChannel("App.Models.User.{$userId}"), $type, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function send(Channel $channel, string $type, array $payload): void
    {
        DB::afterCommit(function () use ($channel, $type, $payload): void {
            try {
                broadcast(new RealtimeUpdate($channel, $type, $payload));
            } catch (Throwable $exception) {
                Log::warning("Real-time update '{$type}' was not delivered: {$exception->getMessage()}");
            }
        });
    }
}
