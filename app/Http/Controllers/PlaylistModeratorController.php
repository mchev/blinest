<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlaylistModeratorController extends Controller
{
    public function attach(Request $request, Playlist $playlist)
    {
        if (Auth::user()->id === $playlist->owner->id || Auth::user()->isAdministrator()) {
            $playlist->moderators()->syncWithoutDetaching($request->user_id);

            return redirect()->back();
        }

        abort(403, __('Unauthorized action'));
    }

    /**
     * The owner (or an administrator) removes anyone but the owner; another moderator only removes themself.
     */
    public function detach(Request $request, Playlist $playlist)
    {
        $request->validate(['user_id' => ['required', 'integer']]);
        $removesThemself = (int) $request->user_id === $request->user()->id;

        if ((int) $request->user_id === $playlist->user_id) {
            abort(403, __('Unauthorized action'));
        }

        if ($request->user()->id === $playlist->user_id || $request->user()->isAdministrator() || ($removesThemself && $request->user()->isPlaylistModerator($playlist))) {
            $playlist->moderators()->detach($request->user_id);

            return $removesThemself
                ? redirect()->route('playlists')->with('success', __('You no longer moderate :name', ['name' => $playlist->name]))
                : redirect()->back();
        }

        abort(403, __('Unauthorized action'));
    }
}
