<?php

namespace App\Events;

use App\Models\Room;
use App\Models\Track;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TrackVoted implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public Room $room,
        public Track $track
    ) {}

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('rooms.'.$this->room->id);
    }

    /**
     * Only the new counts: the track model would expose its provider id while it may still be playing.
     *
     * @return array{track: array{id: int, upvotes: mixed, downvotes: mixed}}
     */
    public function broadcastWith(): array
    {
        return [
            'track' => [
                'id' => $this->track->id,
                'upvotes' => $this->track->upvotes,
                'downvotes' => $this->track->downvotes,
            ],
        ];
    }
}
