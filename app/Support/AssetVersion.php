<?php

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;

class AssetVersion
{
    /**
     * The asset version Inertia stamps on every page (a hash of the Vite manifest), so a browser can tell it runs an old build.
     */
    public static function current(?Request $request = null): string
    {
        return (string) app(HandleInertiaRequests::class)->version($request ?? request());
    }
}
