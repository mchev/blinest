<?php

namespace App\Http\Controllers\Moderation;

use App\Enums\TrackSuggestionRejectionReason;
use App\Enums\TrackSuggestionStatus;
use App\Http\Controllers\Controller;
use App\Models\TrackSuggestion;
use App\Services\Moderation\ModerationTrackSuggestionService;
use App\Services\MusicProviders\Exceptions\ProviderException;
use App\Services\TrackSuggestions\TrackSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TrackSuggestionController extends Controller
{
    public function __construct(
        private ModerationTrackSuggestionService $moderation,
        private TrackSuggestionService $suggestions,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(ModerationTrackSuggestionService::TABS)],
            'room_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $tab = $filters['tab'] ?? ModerationTrackSuggestionService::TAB_REVIEW;

        return Inertia::render('Moderation/TrackSuggestions', [
            ...$this->moderation->paginate(
                $request->user(),
                $tab,
                isset($filters['room_id']) ? (int) $filters['room_id'] : null,
                $filters['search'] ?? null,
                (int) ($filters['per_page'] ?? 20),
            ),
            'filters' => [...$filters, 'tab' => $tab],
        ]);
    }

    public function accept(Request $request, TrackSuggestion $suggestion): RedirectResponse
    {
        Gate::authorize('review', $suggestion);

        $validated = $request->validate(['playlist_id' => ['nullable', 'integer']]);

        $status = $this->suggestions->accept($suggestion, $request->user(), $validated['playlist_id'] ?? null);

        return back()->with('success', $status === TrackSuggestionStatus::Accepted
            ? __('Track suggestion accepted')
            : __('Track suggestion already in playlist'));
    }

    public function reject(Request $request, TrackSuggestion $suggestion): RedirectResponse
    {
        Gate::authorize('review', $suggestion);

        $validated = $request->validate(['reason' => ['required', Rule::enum(TrackSuggestionRejectionReason::class)]]);

        $this->suggestions->reject($suggestion, $request->user(), TrackSuggestionRejectionReason::from($validated['reason']));

        return back()->with('success', __('Track suggestion rejected'));
    }

    public function archive(Request $request, TrackSuggestion $suggestion): RedirectResponse
    {
        Gate::authorize('review', $suggestion);

        $this->suggestions->archive($suggestion, $request->user());

        return back()->with('success', __('Track suggestion archived'));
    }

    public function rematch(Request $request, TrackSuggestion $suggestion): RedirectResponse
    {
        Gate::authorize('review', $suggestion);

        $validated = $request->validate(['provider_id' => ['required', 'string', 'regex:/^\d{1,20}$/']]);

        try {
            $this->suggestions->rematch($suggestion, $validated['provider_id'], $request->user());
        } catch (ProviderException) {
            return back()->withErrors(['provider_id' => __('Track suggestion search unavailable')]);
        }

        return back()->with('success', __('Track suggestion rematched'));
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['term' => ['required', 'string', 'min:2', 'max:100']]);

        try {
            return response()->json($this->suggestions->searchCatalog($validated['term']));
        } catch (ProviderException) {
            return response()->json(['message' => __('Track suggestion search unavailable')], 503);
        }
    }
}
