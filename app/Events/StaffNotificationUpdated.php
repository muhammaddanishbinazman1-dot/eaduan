<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StaffNotificationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly bool $refreshLists = false) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('staff-notifications'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /**
     * Hantar jenis kemas kini sahaja. Pelayar mendapatkan data mengikut akses staf.
     */
    public function broadcastWith(): array
    {
        return ['refreshLists' => $this->refreshLists];
    }
}
