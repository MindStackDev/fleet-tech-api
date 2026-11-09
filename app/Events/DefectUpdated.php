<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DefectUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $defect;
    public $action;

    public function __construct($defect = null, string $action = 'updated')
    {
        $this->defect = $defect;
        $this->action = $action;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('fleet-defects'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'DefectUpdated';
    }
}
