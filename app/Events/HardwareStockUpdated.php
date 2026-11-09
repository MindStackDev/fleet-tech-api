<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HardwareStockUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $item;
    public $action;

    public function __construct($item = null, string $action = 'updated')
    {
        $this->item = $item;
        $this->action = $action;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('telematics-inventory'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'HardwareStockUpdated';
    }
}
