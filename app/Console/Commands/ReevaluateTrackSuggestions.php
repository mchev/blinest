<?php

namespace App\Console\Commands;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionStatus;
use App\Models\TrackSuggestion;
use App\Services\TrackSuggestions\TrackSuggestionService;
use Illuminate\Console\Command;

class ReevaluateTrackSuggestions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'suggestions:reevaluate';

    /**
     * @var string
     */
    protected $description = 'Re-run duplicate checks and auto-accept rules on suggestions waiting for review (daily limits, new requests, tracks added meanwhile)';

    public function handle(TrackSuggestionService $suggestions): int
    {
        $processed = 0;

        TrackSuggestion::query()
            ->where('status', TrackSuggestionStatus::NeedsReview)
            ->where('kind', TrackSuggestionKind::Track)
            ->whereNotNull('provider_id')
            ->with('room')
            ->lazyById(200)
            ->each(function (TrackSuggestion $suggestion) use ($suggestions, &$processed) {
                $suggestions->evaluate($suggestion);
                $processed++;
            });

        $this->info("{$processed} suggestions re-evaluated.");

        return self::SUCCESS;
    }
}
