<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\Auth\GuestAuthService;
use Illuminate\Http\RedirectResponse;

class GuestJoinController extends Controller
{
    public function __invoke(Room $room, GuestAuthService $guestAuth): RedirectResponse
    {
        abort_if($room->hasBannedOwner(), 404);

        $guestAuth->ensureGuestSession();

        return redirect()->route('rooms.show', $room->slug);
    }
}
