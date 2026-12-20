<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use App\Models\Room;
use App\Services\AssistedAnswerTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class RoomPlaylistController extends Controller
{
    private const SEARCH_LIMIT = 20;

    /**
     * The playlists the room's owner can attach, searched by name: the public ones and their own, not attached yet.
     */
    public function search(Request $request, Room $room): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isRoomOwner($room) || $user->isAdministrator(), 403);

        $search = trim((string) $request->query('search', ''));

        $playlists = Playlist::query()
            ->select('id', 'name', 'user_id', 'is_public')
            ->where(fn (Builder $query) => $query
                ->where('is_public', true)
                ->orWhere('user_id', $user->id)
                ->orWhereHas('moderators', fn (Builder $query) => $query->where('users.id', $user->id)))
            ->whereNotIn('id', $room->playlists()->select('playlists.id'))
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))
            ->withCount('tracks')
            ->with('owner:id,name')
            ->orderByRaw('user_id = ? desc', [$user->id])
            ->orderBy('name')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return response()->json([
            'playlists' => $playlists->map(fn (Playlist $playlist): array => [
                'id' => $playlist->id,
                'name' => $playlist->name,
                'is_public' => (bool) $playlist->is_public,
                'tracks_count' => $playlist->tracks_count,
                'owner' => $playlist->owner?->name,
                'is_mine' => $playlist->user_id === $user->id,
            ])->all(),
        ]);
    }

    public function attach(Request $request, Room $room)
    {
        if (Auth::user()->isRoomOwner($room) || Auth::user()->isAdministrator()) {
            $request->validate([
                'playlist_id' => ['required', 'integer', 'exists:playlists,id'],
            ]);
            $room->playlists()->syncWithoutDetaching($request->playlist_id);

            // Invalidate tracks_count cache
            Cache::forget("room_{$room->id}_tracks_count");
            AssistedAnswerTypes::forgetRoom($room->id);

            return redirect()->back();
        }

        return abort(403, __('Unauthorized action'));
    }

    public function detach(Request $request, Room $room)
    {
        if (Auth::user()->isRoomOwner($room) || Auth::user()->isAdministrator()) {
            $request->validate([
                'playlist_id' => ['required', 'integer', 'exists:playlists,id'],
            ]);
            $room->playlists()->detach($request->playlist_id);

            // Invalidate tracks_count cache
            Cache::forget("room_{$room->id}_tracks_count");
            AssistedAnswerTypes::forgetRoom($room->id);

            return redirect()->back();
        }

        return abort(403, __('Unauthorized action'));
    }
}
