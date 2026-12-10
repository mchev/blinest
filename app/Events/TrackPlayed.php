<?php

namespace App\Events;

use App\Models\Round;
use App\Models\Track;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent right away (never queued): players start the track at `starts_at`, server time, a moment after this event.
 */
class TrackPlayed implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Round $round, public Track $track) {}

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $startsAt = $this->round->current_track_started_at;

        return [
            'round' => $this->round->broadcastPayload(),
            'room' => $this->round->room->gameSettingsPayload(),
            'track' => [
                'id' => $this->track->id,
                'provider' => $this->track->provider,
                'preview_url' => $this->track->preview_url,
                'audio' => $this->track->audio,
                'hint' => $this->track->hint,
                'answers' => $this->track->answers->map(fn ($answer): array => [
                    'id' => $answer->id,
                    'name' => $answer->type?->name,
                ])->all(),
            ],
            'starts_at' => $startsAt?->format('Y-m-d\TH:i:s.vP'),
            'starts_in_ms' => $startsAt ? max(0, (int) round(now()->diffInMilliseconds($startsAt))) : 0,
        ];
    }

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('rooms.'.$this->round->room_id);
    }
}
