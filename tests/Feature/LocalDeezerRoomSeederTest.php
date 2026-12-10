<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Database\Seeders\LocalDeezerRoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalDeezerRoomSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_a_playable_room_with_the_readable_deezer_previews_only_once(): void
    {
        $moderator = User::factory()->create(['is_guest' => false]);
        Http::fake(['api.deezer.com/chart/*' => Http::response(['data' => [
            $this->chartTrack(id: 111, title: 'One More Time (Radio Edit)', artist: 'Daft Punk'),
            $this->chartTrack(id: 222, title: 'Unreadable', artist: 'Nobody', readable: false),
        ]])]);

        $this->seed(LocalDeezerRoomSeeder::class);
        $this->seed(LocalDeezerRoomSeeder::class);

        $room = Room::query()->where('name', LocalDeezerRoomSeeder::ROOM_NAME)->sole();
        $tracks = $room->tracks()->with('answers.type')->get();

        $this->assertNull($room->password);
        $this->assertTrue($room->moderators->contains($moderator));
        $this->assertSame(['111'], $tracks->pluck('provider_id')->map(fn ($id): string => (string) $id)->all());
        $this->assertSame('deezer://111', $tracks->first()->preview_url);
        $this->assertSame(
            ['Artist' => 'Daft Punk', 'Title' => 'One More Time'],
            $tracks->first()->answers->mapWithKeys(fn ($answer): array => [$answer->type->name => $answer->value])->all(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function chartTrack(int $id, string $title, string $artist, bool $readable = true): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'link' => "https://www.deezer.com/track/{$id}",
            'rank' => 900000,
            'readable' => $readable,
            'preview' => "https://cdnt-preview.dzcdn.net/{$id}.mp3",
            'artist' => ['name' => $artist],
            'album' => ['title' => 'Album', 'cover_medium' => "https://cdn-images.dzcdn.net/{$id}.jpg"],
        ];
    }
}
