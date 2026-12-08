<?php

namespace App\Console\Commands;

use App\Models\Track;
use App\Models\TrackAnswer;
use App\Services\Tracks\TrackTitleCleaner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CleanTrackTitles extends Command
{
    /**
     * @var string
     */
    protected $signature = 'tracks:clean-titles
        {--apply : Write the changes (without it, only a preview is shown)}
        {--playlist= : Limit to one playlist id}';

    /**
     * @var string
     */
    protected $description = 'Remove release noise ("- Remastered 2011", "[Radio Edit]"...) from title answers; the old title is kept as an accepted alias';

    private const TITLE_ANSWER_TYPE = '2';

    public function handle(TrackTitleCleaner $cleaner): int
    {
        $apply = (bool) $this->option('apply');
        $changed = 0;
        $preview = [];

        TrackAnswer::query()
            ->where('answer_type_id', self::TITLE_ANSWER_TYPE)
            ->when($this->option('playlist'), fn ($query, $playlistId) => $query->whereIn(
                'track_id',
                Track::query()->where('playlist_id', (int) $playlistId)->select('id'),
            ))
            ->where(fn ($query) => $query->where('value', 'like', '% - %')->orWhere('value', 'like', '%(%')->orWhere('value', 'like', '%[%'))
            ->without('type')
            ->select(['id', 'track_id', 'value', 'aliases'])
            ->lazyById(1000)
            ->each(function (TrackAnswer $answer) use ($cleaner, $apply, &$changed, &$preview) {
                $cleaned = $cleaner->clean($answer->value);

                if ($cleaned === $answer->value) {
                    return;
                }

                $changed++;

                if (count($preview) < 30) {
                    $preview[] = [$answer->track_id, $answer->value, $cleaned];
                }

                if ($apply) {
                    $aliases = array_values(array_unique([...($answer->aliases ?? []), $answer->value]));
                    $answer->update(['value' => $cleaned, 'aliases' => $aliases]);
                    Cache::forget(Track::answersCacheKey($answer->track_id));
                }
            });

        if ($preview !== []) {
            $this->table(['Track', 'Before', 'After'], $preview);
        }

        $this->info($apply
            ? "{$changed} titles cleaned."
            : "{$changed} titles would be cleaned. Run again with --apply to write them.");

        return self::SUCCESS;
    }
}
