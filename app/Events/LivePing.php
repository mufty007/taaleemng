<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * "Something changed, fetch it": pushed over Reverb to each person's own private channel,
 * so an open chat or inbox page updates at once instead of at its next check. It carries
 * no message text, only which school and which conversation changed; the page then asks
 * the app, which checks access as usual.
 */
class LivePing implements ShouldBroadcastNow
{
    /**
     * @param  list<int>  $userIds
     * @param  array<string, int|string|null>  $data
     */
    public function __construct(public string $kind, public array $userIds, public array $data) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('App.Models.User.'.$id), array_values(array_unique($this->userIds)));
    }

    public function broadcastAs(): string
    {
        return $this->kind.'.activity';
    }

    /**
     * @return array<string, int|string|null>
     */
    public function broadcastWith(): array
    {
        return $this->data;
    }
}
