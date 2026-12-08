<?php

namespace App\Services\Challenges;

use App\Models\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Freezes a set of 4-choice questions ("title — artist") from official playlists.
 */
class ChallengeQuestionBuilder
{
    public const QUESTION_COUNT = 10;

    private const ANSWER_TYPE_ARTIST = 1;

    private const ANSWER_TYPE_TITLE = 2;

    private const SAMPLE_BATCH = 40;

    private const MAX_SAMPLES = 12;

    /**
     * @param  array<int, int>  $excludeTrackIds
     * @return list<array{track_id: int, answer: int, options: list<array{track_id: int, title: string, artist: string}>}>
     */
    public function build(int $count = self::QUESTION_COUNT, array $excludeTrackIds = []): array
    {
        $tracks = $this->sampleTracks($count * 4, $excludeTrackIds);

        if ($tracks->count() < $count + 3) {
            throw new RuntimeException(__('No track available for this challenge.'));
        }

        $questionTracks = $tracks->take($count)->values();
        $distractorPool = $tracks->slice($count)->values();

        return $questionTracks
            ->map(function (array $track) use ($distractorPool, $questionTracks): array {
                $pool = $distractorPool->count() >= 3 ? $distractorPool : $questionTracks;

                $distractors = $pool
                    ->reject(fn (array $candidate): bool => $candidate['artist_key'] === $track['artist_key']
                        || Str::lower($candidate['title']) === Str::lower($track['title']))
                    ->shuffle()
                    ->take(3);

                $options = $distractors
                    ->push($track)
                    ->shuffle()
                    ->map(fn (array $option): array => [
                        'track_id' => $option['track_id'],
                        'title' => $option['title'],
                        'artist' => $option['artist'],
                    ])
                    ->values();

                return [
                    'track_id' => $track['track_id'],
                    'answer' => (int) $options->search(fn (array $option): bool => $option['track_id'] === $track['track_id']),
                    'options' => $options->all(),
                ];
            })
            ->all();
    }

    /**
     * Sample random playable tracks (one per artist) without ORDER BY RAND().
     *
     * @param  array<int, int>  $excludeTrackIds
     * @return Collection<int, array{track_id: int, title: string, artist: string, artist_key: string}>
     */
    private function sampleTracks(int $wanted, array $excludeTrackIds): Collection
    {
        $maxId = (int) Track::query()->max('id');
        $picked = collect();

        if ($maxId < 1) {
            return $picked;
        }

        for ($sample = 0; $sample < self::MAX_SAMPLES && $picked->count() < $wanted; $sample++) {
            $batch = $this->playableTracks($excludeTrackIds)
                ->where('tracks.id', '>=', random_int(1, $maxId))
                ->orderBy('tracks.id')
                ->limit(self::SAMPLE_BATCH)
                ->get()
                ->shuffle()
                ->take(max(4, intdiv(self::SAMPLE_BATCH, 4)));

            foreach ($batch as $track) {
                $entry = $this->toEntry($track);

                if ($entry !== null && ! $picked->contains(fn (array $existing): bool => $existing['track_id'] === $entry['track_id'] || $existing['artist_key'] === $entry['artist_key'])) {
                    $picked->push($entry);
                }
            }
        }

        return $picked->shuffle()->take($wanted)->values();
    }

    /**
     * @param  array<int, int>  $excludeTrackIds
     * @return Builder<Track>
     */
    private function playableTracks(array $excludeTrackIds): Builder
    {
        return Track::query()
            ->select('tracks.*')
            ->join('playlists', 'playlists.id', '=', 'tracks.playlist_id')
            ->where('playlists.is_public', true)
            ->where('tracks.provider', '!=', 'youtube')
            ->where(function (Builder $query): void {
                $query->whereNotNull('tracks.preview_url')
                    ->orWhereIn('tracks.provider', ['spotify', 'itunes', 'deezer', 'audius']);
            })
            ->whereHas('answers', fn (Builder $query) => $query->where('answer_type_id', self::ANSWER_TYPE_TITLE)->whereNotNull('value'))
            ->whereHas('answers', fn (Builder $query) => $query->where('answer_type_id', self::ANSWER_TYPE_ARTIST)->whereNotNull('value'))
            ->when($excludeTrackIds !== [], fn (Builder $query) => $query->whereNotIn('tracks.id', $excludeTrackIds))
            ->with(['answers' => fn ($query) => $query->whereIn('answer_type_id', [self::ANSWER_TYPE_ARTIST, self::ANSWER_TYPE_TITLE])]);
    }

    /**
     * @return array{track_id: int, title: string, artist: string, artist_key: string}|null
     */
    private function toEntry(Track $track): ?array
    {
        $title = trim((string) $track->answers->firstWhere('answer_type_id', self::ANSWER_TYPE_TITLE)?->value);
        $artist = trim((string) $track->answers->firstWhere('answer_type_id', self::ANSWER_TYPE_ARTIST)?->value);

        if ($title === '' || $artist === '') {
            return null;
        }

        return [
            'track_id' => $track->id,
            'title' => $title,
            'artist' => $artist,
            'artist_key' => Str::lower(Str::ascii($artist)),
        ];
    }
}
