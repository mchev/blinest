<?php

namespace App\Events;

use App\Models\Message;
use App\Services\Chat\ChatMessagePresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NewMessage implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel($this->message->channel);
    }

    /**
     * @return array{message: array<string, mixed>|null}
     */
    public function broadcastWith(): array
    {
        return [
            'message' => app(ChatMessagePresenter::class)->presentOne($this->message),
        ];
    }
}
