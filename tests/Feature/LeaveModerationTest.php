<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_moderator_leaves_a_playlist(): void
    {
        $playlist = Playlist::create(['name' => 'Rock', 'user_id' => User::factory()->create()->id, 'is_public' => true]);
        $moderator = User::factory()->create();
        $playlist->moderators()->attach($moderator);

        $this->actingAs($moderator)
            ->delete(route('playlists.moderators.detach', $playlist), ['user_id' => $moderator->id])
            ->assertRedirect(route('playlists'));

        $this->assertFalse($moderator->isPlaylistModerator($playlist));
    }

    public function test_a_moderator_cannot_remove_another_moderator_or_the_owner_of_a_playlist(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::create(['name' => 'Rock', 'user_id' => $owner->id, 'is_public' => true]);
        [$moderator, $other] = User::factory()->count(2)->create();
        $playlist->moderators()->attach([$owner->id, $moderator->id, $other->id]);

        $this->actingAs($moderator)
            ->delete(route('playlists.moderators.detach', $playlist), ['user_id' => $other->id])
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete(route('playlists.moderators.detach', $playlist), ['user_id' => $owner->id])
            ->assertForbidden();

        $this->assertTrue($other->isPlaylistModerator($playlist));
        $this->assertTrue($owner->isPlaylistModerator($playlist));
    }

    public function test_leaving_a_room_also_leaves_the_chosen_playlists_of_that_room(): void
    {
        $roomOwner = User::factory()->create();
        $moderator = User::factory()->create();
        $room = Room::create([
            'name' => 'Shared Room',
            'user_id' => $roomOwner->id,
            'category_id' => Category::create(['name' => 'Pop'])->id,
            'is_public' => false,
            'is_featured' => false,
        ]);
        $room->moderators()->attach([$roomOwner->id, $moderator->id]);

        $chosen = Playlist::create(['name' => 'Chosen', 'user_id' => $roomOwner->id, 'is_public' => true]);
        $kept = Playlist::create(['name' => 'Kept', 'user_id' => $roomOwner->id, 'is_public' => true]);
        $own = Playlist::create(['name' => 'Own', 'user_id' => $moderator->id, 'is_public' => true]);
        $elsewhere = Playlist::create(['name' => 'Elsewhere', 'user_id' => $roomOwner->id, 'is_public' => true]);
        $room->playlists()->attach([$chosen->id, $kept->id, $own->id]);

        foreach ([$chosen, $kept, $own, $elsewhere] as $playlist) {
            $playlist->moderators()->attach($moderator);
        }

        $this->actingAs($moderator)
            ->get(route('rooms.edit', $room->id))
            ->assertInertia(fn ($page) => $page->where('leavable_playlists', fn ($playlists) => collect($playlists)->pluck('name')->sort()->values()->all() === ['Chosen', 'Kept']));

        $this->actingAs($moderator)
            ->delete(route('rooms.moderators.detach', $room->id), [
                'user_id' => $moderator->id,
                'playlist_ids' => [$chosen->id, $own->id, $elsewhere->id],
            ])
            ->assertRedirect();

        $this->assertFalse($moderator->isRoomModerator($room));
        $this->assertFalse($moderator->isPlaylistModerator($chosen));
        $this->assertTrue($moderator->isPlaylistModerator($kept));
        $this->assertTrue($moderator->isPlaylistModerator($own));
        $this->assertTrue($moderator->isPlaylistModerator($elsewhere));
    }
}
