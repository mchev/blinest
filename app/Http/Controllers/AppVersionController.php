<?php

namespace App\Http\Controllers;

use App\Support\AssetVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppVersionController extends Controller
{
    /**
     * Current asset version, checked by browsers after a lost WebSocket connection, when they may have missed the deployment announcement.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return response()
            ->json(['version' => AssetVersion::current($request)])
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
