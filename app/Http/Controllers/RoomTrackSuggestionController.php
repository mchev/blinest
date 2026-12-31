<?php

namespace App\Http\Controllers;

use App\Enums\TrackSuggestionKind;
use App\Http\Requests\SendTrackSuggestionRequest;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Notifications\NewSuggestion;
use App\Services\DTO\CatalogTrack;
use App\Services\MusicProviders\DeezerCatalog;
use App\Services\MusicProviders\Exceptions\ProviderException;
use App\Services\TrackSuggestions\PlaylistTrackIndex;
use App\Services\TrackSuggestions\TrackMatcher;
use App\Services\TrackSuggestions\TrackSuggestionSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class RoomTrackSuggestionController extends Controller
{
    private const int MINE_LIMIT = 20;

    /**
     * Public rooms feed the moderation queue; private rooms keep notifying their moderators directly.
     */
    public function store(SendTrackSuggestionRequest $request, Room $room, TrackSuggestionSubmissionService $submissions): RedirectResponse
    {
        if ($room->is_public) {
            $submissions->submit($room, $request->user(), $request->trackIds(), $request->validated('suggestion'));

            return back()->with('success', __('Understood!'));
        }

        foreach ($room->moderators as $moderator) {
            $moderator->notify(new NewSuggestion($room, $request->validated('suggestion'), $request->user()));
            Cache::forget($moderator->id.'_unread_notifications');
        }

        return back()->with('success', __('Understood!'));
    }

    /**
     * Catalogue search for the suggestion modal, flagging songs the room already has or already received.
     */
    public function search(Request $request, Room $room, DeezerCatalog $catalog, PlaylistTrackIndex $trackIndex, TrackMatcher $matcher): JsonResponse
    {
        Gate::authorize('sendSuggestion');

        $validated = $request->validate(['term' => ['required', 'string', 'min:2', 'max:100']]);

        try {
            $tracks = collect($catalog->search($validated['term'], 15))
                ->filter(fn (CatalogTrack $track) => $track->playable)
                ->values();
        } catch (ProviderException) {
            return response()->json(['message' => __('Track suggestion search unavailable')], 503);
        }

        $suggestedIds = TrackSuggestion::query()
            ->where('room_id', $room->id)
            ->where('provider', 'deezer')
            ->whereIn('provider_id', $tracks->pluck('providerId'))
            ->pluck('provider_id')
            ->flip();

        return response()->json($tracks->map(fn (CatalogTrack $track) => [
            'provider_id' => $track->providerId,
            'artist_name' => $track->artistName,
            'track_name' => $track->trackName,
            'album_name' => $track->albumName,
            'artwork_url' => $track->artworkUrl,
            'preview_url' => $track->previewUrl,
            'status' => match (true) {
                $trackIndex->roomContains($room, 'deezer', $track->providerId, $matcher->matchKey($track->artistName, $track->trackName)) => 'in_room',
                $suggestedIds->has($track->providerId) => 'suggested',
                default => null,
            },
        ]));
    }

    /**
     * What became of the last songs the player asked for, in every room.
     */
    public function mine(Request $request): JsonResponse
    {
        return response()->json($request->user()
            ->requestedTrackSuggestions()
            ->where('kind', TrackSuggestionKind::Track)
            ->with('room:id,name')
            ->orderByDesc('track_suggestion_requests.created_at')
            ->orderByDesc('track_suggestions.id')
            ->limit(self::MINE_LIMIT)
            ->get()
            ->map(fn (TrackSuggestion $suggestion) => [
                'id' => $suggestion->id,
                'artist_name' => $suggestion->artist_name,
                'track_name' => $suggestion->track_name,
                'query' => $suggestion->query,
                'artwork_url' => $suggestion->artwork_url,
                'room' => ['name' => $suggestion->room?->name],
                'status' => $suggestion->status->isOpen() ? 'in_review' : $suggestion->status->value,
                'rejection_reason' => $suggestion->rejection_reason?->value,
            ]));
    }
}
