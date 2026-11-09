<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\ToolHandover;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class ToolHandoverCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $handover;

    public function __construct($handover)
    {
        $this->handover = $handover;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('tool-handovers'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ToolHandoverCreated';
    }
}
