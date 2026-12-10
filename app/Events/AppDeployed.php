<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class AppDeployed implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public string $version) {}

    public function broadcastOn(): Channel
    {
        return new Channel('deployments');
    }

    /**
     * @return array{version: string}
     */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
