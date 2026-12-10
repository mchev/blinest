<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class ServerTimeController extends Controller
{
    /**
     * Server clock in milliseconds, so players can start each track at the same moment whatever their device's clock.
     */
    public function __invoke(): JsonResponse
    {
        return response()
            ->json(['now' => now()->getTimestampMs()])
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
