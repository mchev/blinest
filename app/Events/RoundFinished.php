<?php

namespace App\Events;

use App\Models\Round;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoundFinished implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public Round $round
    ) {}

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('rooms.'.$this->round->room->id);
    }

    /**
     * Get the data to broadcast.
     *
     * @return array
     */
    public function broadcastWith()
    {
        $usersPodium = $this->round->usersPodium();
        $teamsPodium = $this->round->teamsPodium();

        return [
            'round' => [
                ...$this->round->broadcastPayload(),
                'next_round_at' => $this->round->nextRoundStartsAt()?->format('Y-m-d\TH:i:s.vP'),
                'room' => [
                    'id' => $this->round->room->id,
                    'name' => $this->round->room->name,
                    'slug' => $this->round->room->slug,
                    'photo' => $this->round->room->photo,
                ],
            ],
            'users_podium' => $usersPodium,
            'teams_podium' => $teamsPodium,
        ];
    }
}
