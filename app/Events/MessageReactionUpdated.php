<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageReactionUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  list<array{emoji: string, count: int, users: list<array{id: int, name: string}>}>  $reactions
     */
    public function __construct(public Message $message, public array $reactions) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel($this->message->channel);
    }

    /**
     * @return array{messageId: int, reactions: list<array{emoji: string, count: int, users: list<array{id: int, name: string}>}>}
     */
    public function broadcastWith(): array
    {
        return [
            'messageId' => $this->message->id,
            'reactions' => $this->reactions,
        ];
    }
}
