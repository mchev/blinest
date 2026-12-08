<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HomeLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_home_serves_crawlable_links_to_official_categories_and_rooms(): void
    {
        $category = Category::create(['name' => 'Rap FR', 'slug' => 'rap-fr']);
        $this->createRoom($category, 'Rap FR Room', isPublic: true);
        $this->createRoom($category, 'Secret Party', isPublic: false);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('id="seo-landing-server"', false);
        $response->assertSee('href="'.route('categories.show', 'rap-fr').'"', false);
        $response->assertSee('href="'.route('rooms.show', 'rap-fr-room').'"', false);
        $response->assertDontSee('Secret Party');
    }

    public function test_search_results_do_not_serve_the_landing(): void
    {
        $category = Category::create(['name' => 'Rap FR', 'slug' => 'rap-fr']);
        $this->createRoom($category, 'Rap FR Room', isPublic: true);

        $response = $this->get(route('home', ['search' => 'rap']));

        $response->assertOk();
        $response->assertDontSee('id="seo-landing-server"', false);
    }

    private function createRoom(Category $category, string $name, bool $isPublic): Room
    {
        return Room::create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'user_id' => User::factory()->create()->id,
            'category_id' => $category->id,
            'is_public' => $isPublic,
            'is_featured' => false,
            'track_duration' => 30,
            'tracks_by_round' => 10,
        ]);
    }
}
