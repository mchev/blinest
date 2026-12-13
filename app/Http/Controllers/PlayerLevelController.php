<?php

namespace App\Http\Controllers;

use App\Enums\PlayerLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayerLevelController extends Controller
{
    /**
     * The level the player chooses for the rooms with player levels. A round already started keeps the level it began with.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'player_level' => ['required', Rule::enum(PlayerLevel::class)],
        ]);

        $request->user()->update(['player_level' => (int) $validated['player_level']]);

        return response()->json(['player_level' => $request->user()->player_level->value]);
    }
}
