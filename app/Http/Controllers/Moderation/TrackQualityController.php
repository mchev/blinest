<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Models\Track;
use App\Services\Moderation\ModerationTrackQualityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TrackQualityController extends Controller
{
    public function __construct(private ModerationTrackQualityService $quality) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Moderation/TrackQuality', [
            'tracks' => $this->quality->paginate($request->user(), max(1, (int) $request->input('page', 1))),
            'thresholds' => [
                'min_reason_downvotes' => config('track_suggestions.quality.min_reason_downvotes'),
                'min_find_rate' => config('track_suggestions.quality.min_find_rate'),
                'min_players' => config('track_suggestions.quality.min_players_for_stats'),
            ],
        ]);
    }

    public function dismiss(Track $track): RedirectResponse
    {
        Gate::authorize('manageQuality', $track);

        $this->quality->dismiss($track);

        return back()->with('success', __('Track quality dismissed'));
    }

    public function destroy(Request $request, Track $track): RedirectResponse
    {
        Gate::authorize('manageQuality', $track);

        $this->quality->delete($track, $request->user());

        return back()->with('success', __('Track quality deleted'));
    }
}
