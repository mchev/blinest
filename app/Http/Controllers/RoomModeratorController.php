<?php

namespace App\Http\Controllers;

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
        } else {
            abort(403, __('Unauthorized action'));
        }

        return redirect()->back();
    }
}
