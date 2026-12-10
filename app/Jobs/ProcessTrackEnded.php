<?php

namespace App\Jobs;

use App\Models\Round;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * After the pause: plays the next track (or ends the round).
 */
class ProcessTrackEnded implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  int|null  $trackNumber  the track that ended; null for jobs queued before it existed
     */
    public function __construct(
        public Round $round,
        public ?int $trackNumber = null,
    ) {}

    public function handle(): void
    {
        if ($this->trackNumber !== null) {
            // Already moved on, or a duplicate (stalled round recovery): never skip a track.
            if ((int) $this->round->current !== $this->trackNumber
                || ! Cache::add("round:{$this->round->id}:track:{$this->trackNumber}:advanced", true, now()->addHour())) {
                return;
            }
        }

        $this->round->playNextTrack();
    }
}
