<?php

namespace App\Services\TrackSuggestions;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionSource;
use App\Enums\TrackSuggestionStatus;
use App\Jobs\ProcessTrackSuggestion;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns what a player sends (picked catalogue tracks and/or free text) into suggestions to process.
 */
class TrackSuggestionSubmissionService
{
    public function __construct(
        private SuggestionTextParser $parser,
        private TrackSuggestionService $suggestions,
    ) {}

    /**
     * @param  list<string>  $deezerIds  Tracks picked in the catalogue search
     */
    public function submit(Room $room, User $user, array $deezerIds, ?string $message): void
    {
        foreach (array_unique($deezerIds) as $deezerId) {
            $this->submitCatalogTrack($room, $user, (string) $deezerId);
        }

        if (filled($message)) {
            foreach ($this->submitText($room, $user, (string) $message) as $suggestion) {
                ProcessTrackSuggestion::dispatch($suggestion->id)->afterCommit();
            }
        }
    }

    /**
     * @param  array{source?: TrackSuggestionSource, created_at?: Carbon, legacy_key_prefix?: string}  $options
     * @return list<TrackSuggestion> Created track suggestions waiting for catalogue matching (the caller dispatches them)
     */
    public function submitText(Room $room, ?User $user, string $text, array $options = []): array
    {
        $parsed = $this->parser->parse($text);
        $source = $options['source'] ?? TrackSuggestionSource::User;
        $createdAt = $options['created_at'] ?? now();
        $legacyPrefix = $options['legacy_key_prefix'] ?? null;
        $pending = [];

        foreach ($parsed->queries as $query) {
            $suggestion = $this->create($room, $user, [
                'source' => $source,
                'kind' => TrackSuggestionKind::Track,
                'query' => mb_substr($query, 0, 255),
                'created_at' => $createdAt,
                'legacy_key' => $legacyPrefix !== null ? sha1($legacyPrefix.'|'.$query) : null,
            ]);

            if ($suggestion !== null) {
                $pending[] = $suggestion;
            }
        }

        if ($parsed->hasMessage) {
            $message = $this->create($room, $user, [
                'source' => $source,
                'kind' => TrackSuggestionKind::Message,
                'status' => TrackSuggestionStatus::NeedsReview,
                'body' => mb_substr($text, 0, 5000),
                'created_at' => $createdAt,
                'legacy_key' => $legacyPrefix !== null ? sha1($legacyPrefix.'|message') : null,
            ]);

            if ($message !== null) {
                DB::afterCommit(fn () => $this->suggestions->askModerators($message));
            }
        }

        return $pending;
    }

    private function submitCatalogTrack(Room $room, User $user, string $deezerId): void
    {
        $existing = TrackSuggestion::query()
            ->where('room_id', $room->id)
            ->where('provider', 'deezer')
            ->where('provider_id', $deezerId)
            ->first();

        if ($existing !== null) {
            $this->suggestions->addRequester($existing, $user);
            $this->suggestions->evaluate($existing->refresh());

            return;
        }

        $suggestion = $this->create($room, $user, [
            'kind' => TrackSuggestionKind::Track,
            'provider' => 'deezer',
            'provider_id' => $deezerId,
        ]);

        ProcessTrackSuggestion::dispatch($suggestion->id)->afterCommit();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(Room $room, ?User $user, array $attributes): ?TrackSuggestion
    {
        if (isset($attributes['legacy_key']) && TrackSuggestion::query()->where('legacy_key', $attributes['legacy_key'])->exists()) {
            return null;
        }

        return DB::transaction(function () use ($room, $user, $attributes) {
            $suggestion = TrackSuggestion::query()->create([
                'room_id' => $room->id,
                'user_id' => $user?->id,
                ...$attributes,
            ]);

            if ($user !== null) {
                DB::table('track_suggestion_requests')->insert([
                    'track_suggestion_id' => $suggestion->id,
                    'user_id' => $user->id,
                    'created_at' => $attributes['created_at'] ?? now(),
                ]);
            }

            return $suggestion;
        });
    }
}
