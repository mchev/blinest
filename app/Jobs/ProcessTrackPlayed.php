<?php

namespace App\Jobs;

use App\Events\TrackEnded;
use App\Models\Round;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Ends the current track once its duration is over, then schedules the next one after the pause.
 */
class ProcessTrackPlayed implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  int|null  $trackNumber  the round's track counter when scheduled; null for jobs queued before it existed
     */
    public function __construct(
        public Round $round,
        public ?int $trackNumber = null,
    ) {}

    public function handle(): void
    {
        $this->round->load('room');

        if (! $this->round->isPlaying()) {
            return;
        }

        $currentTrackNumber = (int) $this->round->current;

        // Scheduled for a track that is over: the round already moved on.
        if ($this->trackNumber !== null && $currentTrackNumber !== $this->trackNumber) {
            return;
        }

        // A duplicate (stalled round recovery) must not end the track twice.
        if (! Cache::add(Round::trackEndedKey($this->round->id, $currentTrackNumber), true, now()->addHour())) {
            return;
        }

        broadcast(new TrackEnded($this->round));

        $isLastTrack = $currentTrackNumber >= count($this->round->tracks);

        ProcessTrackEnded::dispatch($this->round, $currentTrackNumber)
            ->delay($isLastTrack ? null : now()->addSeconds($this->round->room->pause_between_tracks));
    }
}
