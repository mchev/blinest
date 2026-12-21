<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoomModeratorController extends Controller
{
    public function attach(Request $request, Room $room)
    {
        if (Auth::user()->isRoomOwner($room) || Auth::user()->isAdministrator()) {
            $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
            $room->moderators()->syncWithoutDetaching($request->user_id);
        } else {
            abort(403, __('Unauthorized action'));
        }

        return redirect()->back();
    }

    public function detach(Request $request, Room $room)
    {
        $request->validate(['user_id' => ['required', 'integer']]);
        $removesThemself = (int) $request->user_id === $request->user()->id;

        // The owner (or an administrator) removes anyone but the owner; another moderator only removes themself.
        if ((int) $request->user_id === $room->user_id) {
            abort(403, __('Unauthorized action'));
        }

        if ($request->user()->isRoomOwner($room) || $request->user()->isAdministrator() || ($removesThemself && $request->user()->isRoomModerator($room))) {
            $room->moderators()->detach($request->user_id);

            if ($removesThemself) {
                $this->leavePlaylists($request, $room);
            }
        } else {
            abort(403, __('Unauthorized action'));
        }

        return redirect()->back();
    }

    /**
     * A moderator leaving the room may leave, at the same time, the room's playlists they moderate but do not own.
     */
    private function leavePlaylists(Request $request, Room $room): void
    {
        $request->validate([
            'playlist_ids' => ['sometimes', 'array'],
            'playlist_ids.*' => ['integer'],
        ]);

        $playlistIds = $request->collect('playlist_ids')->map(fn (mixed $id): int => (int) $id);

        if ($playlistIds->isEmpty()) {
            return;
        }

        $room->playlists()
            ->whereIn('playlists.id', $playlistIds)
            ->where('playlists.user_id', '!=', $request->user()->id)
            ->get()
            ->each(fn (Playlist $playlist) => $playlist->moderators()->detach($request->user()->id));
    }
}
