<?php

namespace App\Events;

use App\Models\Round;
use App\Models\Track;
use App\Services\Tracks\TrackAnswerCacheService;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sent right away (never queued) from the job that ends the track.
 */
class TrackEnded implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * The round instance.
     *
     * @var Round
     */
    public $round;

    /**
     * The track that ended.
     *
     * @var Track|null
     */
    public $track;

    /**
     * Create a new event instance.
     */
    public function __construct(Round $round)
    {
        $this->round = $round;
        $this->track = $this->getCurrentTrack();
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('rooms.'.$this->round->room_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->round->loadMissing('room');
        $room = $this->round->room;
        $tracks = array_values((array) ($this->round->tracks ?? []));
        $isLastTrack = $this->round->current >= count($tracks);
        $nextTrackId = ! $isLastTrack && isset($tracks[$this->round->current])
            ? (int) $tracks[$this->round->current]
            : null;
        $nextTrackAudioUrl = null;

        if ($nextTrackId !== null) {
            $nextTrack = Track::query()->find($nextTrackId);

            // A YouTube video id names the song: never hand it out before the track starts (it cannot be preloaded anyway).
            if ($nextTrack !== null && $nextTrack->provider !== 'youtube') {
                $nextTrackAudioUrl = $nextTrack->audio;
            }
        }

        $payload = [
            'round' => $this->round->broadcastPayload(),
            'next_track_at' => $isLastTrack
                ? null
                : now()
                    ->addSeconds((int) $room->pause_between_tracks)
                    ->addMilliseconds((int) config('blinest.track_start_lead_ms'))
                    ->format('Y-m-d\\TH:i:s.vP'),
            'next_round_at' => $isLastTrack ? $this->round->nextRoundStartsAt()?->format('Y-m-d\\TH:i:s.vP') : null,
            'next_track_id' => $nextTrackAudioUrl !== null ? $nextTrackId : null,
            'next_track_audio_url' => $nextTrackAudioUrl,
        ];

        if ($this->track !== null) {
            $payload['track'] = app(TrackAnswerCacheService::class)->playlistPayloadForRoom($this->track);
        }

        return $payload;
    }

    /**
     * Get the current track that just ended.
     */
    private function getCurrentTrack(): ?Track
    {
        $current = ($this->round->current ?? 1) - 1;

        if ($current < 0 || ! isset($this->round->tracks[$current])) {
            return null;
        }

        try {
            return Track::query()->findOrFail($this->round->tracks[$current]);
        } catch (ModelNotFoundException $e) {
            Log::error('Track not found', ['track_id' => $this->round->tracks[$current]]);

            return null;
        }
    }
}
