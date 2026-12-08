<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Tests\TestCase;

class RouteThrottleTest extends TestCase
{
    /**
     * "throttle:N,M" keys its counter by user alone, so without a prefix every such route
     * shares one counter: answering during a game would block presence updates or searches.
     */
    public function test_every_numeric_throttle_has_its_own_counter(): void
    {
        $sharedCounters = collect(Router::getRoutes()->getRoutes())
            ->flatMap(fn (Route $route) => collect($route->gatherMiddleware())
                ->filter(fn ($middleware) => is_string($middleware) && preg_match('/^throttle:\d+,\d+$/', $middleware))
                ->map(fn (string $middleware) => $route->uri().' ('.Str::after($middleware, 'throttle:').')'))
            ->values()
            ->all();

        $this->assertSame([], $sharedCounters, 'Add a key prefix (throttle:N,M,prefix) or use a named rate limiter.');
    }
}
