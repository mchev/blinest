<?php

namespace Tests\Feature;

use App\Events\AppDeployed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DeploymentAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_version_is_the_version_inertia_pages_are_checked_against(): void
    {
        $version = $this->getJson(route('app.version'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->json('version');

        $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
            ->get(route('docs.faq'));

        $this->assertNotSame('', $version);
        $response->assertOk();
    }

    public function test_deployment_announcement_broadcasts_the_current_version(): void
    {
        Event::fake([AppDeployed::class]);
        $version = $this->getJson(route('app.version'))->json('version');

        $this->artisan('app:announce-deployment')->assertSuccessful();

        Event::assertDispatched(AppDeployed::class, fn (AppDeployed $event): bool => $event->version === $version
            && $event->broadcastOn()->name === 'deployments');
    }
}
