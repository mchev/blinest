<?php

namespace App\Http\Controllers;

use App\Enums\PlayerLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayerLevelController extends Controller
{
    /**
     * The level the player chooses for a room with player levels, or their account level without a room.
     * A round already started keeps the level it began with.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'player_level' => ['required', Rule::enum(PlayerLevel::class)],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')->where('has_player_levels', true)],
        ]);

        $level = PlayerLevel::from((int) $validated['player_level']);
        $request->user()->choosePlayerLevel($level, $validated['room_id'] ?? null);

        return response()->json([
            'player_level' => $level->value,
            'room_id' => $validated['room_id'] ?? null,
        ]);
    }
}
