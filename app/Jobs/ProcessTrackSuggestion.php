<?php

namespace App\Jobs;

use App\Models\TrackSuggestion;
use App\Services\MusicProviders\Exceptions\ProviderException;
use App\Services\TrackSuggestions\TrackSuggestionService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTrackSuggestion implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public int $uniqueFor = 3600;

    public function __construct(public int $suggestionId)
    {
        $this->onQueue('imports');
    }

    public function uniqueId(): string
    {
        return (string) $this->suggestionId;
    }

    /**
     * Deezer pauses (quota, outage) release the job instead of failing it.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(TrackSuggestionService $suggestions): void
    {
        $suggestion = TrackSuggestion::query()->with('room')->find($this->suggestionId);

        if ($suggestion === null) {
            return;
        }

        try {
            $suggestions->process($suggestion);
        } catch (ProviderException) {
            $this->release(random_int(60, 180));
        }
    }
}
