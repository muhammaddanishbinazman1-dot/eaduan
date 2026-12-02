<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class AssetInventoryUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('staff-notifications')];
    }

    public function broadcastAs(): string
    {
        return 'asset.inventory.updated';
    }

    /** @return array{} */
    public function broadcastWith(): array
    {
        return [];
    }
}
