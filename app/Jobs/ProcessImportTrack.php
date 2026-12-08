<?php

namespace App\Jobs;

use App\Models\Playlist;
use App\Models\Track;
use App\Services\Tracks\TrackTitleCleaner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessImportTrack implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Playlist $playlist,
        public object $track
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): ?Track
    {
        // Note: For Deezer, preview_url is a placeholder (deezer://{id}) that will be resolved
        // dynamically via getLiveTrackPreview() when the track is read (see Track::audio())
        if ($this->track->preview_url && $this->track->artwork_url) {
            if ($this->playlist->tracks()->where('provider', $this->track->provider)->where('provider_id', $this->track->provider_id)->doesntExist()) {
                $track = $this->playlist->tracks()->create([
                    'provider' => $this->track->provider,
                    'provider_id' => $this->track->provider_id,
                    'provider_url' => $this->track->provider_url,
                    'preview_url' => $this->track->preview_url,
                    'artwork_url' => $this->track->artwork_url,
                ]);
                $artist = $track->answers()->create([
                    'answer_type_id' => 1,
                    'value' => $this->track->artist_name,
                ]);
                $title = $track->answers()->create([
                    'answer_type_id' => 2,
                    'value' => app(TrackTitleCleaner::class)->clean($this->track->track_name),
                ]);
            }
        }

        return (isset($track)) ? $track : null;
    }
}
