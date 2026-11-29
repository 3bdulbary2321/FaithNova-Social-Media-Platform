<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A small "something changed" message pushed to the SPAs over Reverb.
 *
 * Clients listen for the `update` event on a channel and react to `type`, usually by
 * re-fetching the affected data from the API so permissions and shapes stay in one place.
 */
class RealtimeUpdate implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public Channel $channel,
        public string $type,
        public array $payload = [],
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [$this->channel];
    }

    public function broadcastAs(): string
    {
        return 'update';
    }

    /**
     * @return array{type: string, payload: array<string, mixed>}
     */
    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'payload' => $this->payload];
    }
}
