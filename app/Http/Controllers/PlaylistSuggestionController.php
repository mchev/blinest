<?php

namespace App\Http\Controllers;

use App\Enums\TrackSuggestionRejectionReason;
use App\Enums\TrackSuggestionStatus;
use App\Models\Playlist;
use App\Models\TrackSuggestion;
use App\Services\MusicProviders\Exceptions\ProviderException;
use App\Services\Playlists\PlaylistSuggestionsService;
use App\Services\TrackSuggestions\TrackSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Handling of player suggestions from the playlist editor.
 */
class PlaylistSuggestionController extends Controller
{
    public function __construct(
        private PlaylistSuggestionsService $playlistSuggestions,
        private TrackSuggestionService $suggestions,
    ) {}

    public function accept(Request $request, Playlist $playlist, TrackSuggestion $suggestion): RedirectResponse
    {
        $this->authorizeSuggestion($request, $playlist, $suggestion);

        $status = $this->suggestions->accept($suggestion, $request->user(), $playlist->id);

        return $this->done($request, $status === TrackSuggestionStatus::Accepted
            ? __('Track suggestion accepted')
            : __('Track suggestion already in playlist'));
    }

    public function reject(Request $request, Playlist $playlist, TrackSuggestion $suggestion): RedirectResponse
    {
        $this->authorizeSuggestion($request, $playlist, $suggestion);

        $validated = $request->validate(['reason' => ['required', Rule::enum(TrackSuggestionRejectionReason::class)]]);

        $this->suggestions->reject($suggestion, $request->user(), TrackSuggestionRejectionReason::from($validated['reason']));

        return $this->done($request, __('Track suggestion rejected'));
    }

    public function archive(Request $request, Playlist $playlist, TrackSuggestion $suggestion): RedirectResponse
    {
        $this->authorizeSuggestion($request, $playlist, $suggestion);

        $this->suggestions->archive($suggestion, $request->user());

        return $this->done($request, __('Track suggestion archived'));
    }

    public function rematch(Request $request, Playlist $playlist, TrackSuggestion $suggestion): RedirectResponse
    {
        $this->authorizeSuggestion($request, $playlist, $suggestion);
        abort_unless($suggestion->status->isOpen(), 409);

        $validated = $request->validate(['provider_id' => ['required', 'string', 'regex:/^\d{1,20}$/']]);

        try {
            $this->suggestions->rematch($suggestion, $validated['provider_id'], $request->user());
        } catch (ProviderException) {
            return back()->withErrors(['provider_id' => __('Track suggestion search unavailable')]);
        }

        return $this->done($request, __('Track suggestion rematched'));
    }

    public function search(Request $request, Playlist $playlist): JsonResponse
    {
        abort_unless($this->playlistSuggestions->canManage($request->user(), $playlist), 403);

        $validated = $request->validate(['term' => ['required', 'string', 'min:2', 'max:100']]);

        try {
            return response()->json($this->suggestions->searchCatalog($validated['term']));
        } catch (ProviderException) {
            return response()->json(['message' => __('Track suggestion search unavailable')], 503);
        }
    }

    private function authorizeSuggestion(Request $request, Playlist $playlist, TrackSuggestion $suggestion): void
    {
        abort_unless($this->playlistSuggestions->canManage($request->user(), $playlist), 403);
        abort_unless($this->playlistSuggestions->concerns($playlist, $suggestion), 404);
    }

    private function done(Request $request, string $message): RedirectResponse
    {
        $this->playlistSuggestions->forgetActionableCount($request->user());

        return back()->with('success', $message);
    }
}
