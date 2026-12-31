<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\HomeCatalogService;
use Illuminate\Http\RedirectResponse;

class QuickPlayController extends Controller
{
    public function __construct(private HomeCatalogService $homeCatalog) {}

    /**
     * Send the player straight into the official room where the most people are playing.
     */
    public function __invoke(): RedirectResponse
    {
        $roomId = $this->homeCatalog->quickPlayRoomId();
        $room = $roomId !== null ? Room::query()->find($roomId) : null;

        if ($room === null) {
            return redirect()->route('home');
        }

        return redirect()->route('rooms.show', $room);
    }
}
