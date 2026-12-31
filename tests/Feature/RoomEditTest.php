<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RoomEditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->room = Room::create([
            'name' => 'Edited Room',
            'user_id' => $this->owner->id,
            'category_id' => Category::create(['name' => 'Pop'])->id,
            'is_public' => false,
            'is_featured' => false,
        ]);
        $this->room->moderators()->attach($this->owner);
    }

    public function test_another_player_cannot_delete_the_room(): void
    {
        $this->actingAs(User::factory()->create())
            ->delete(route('rooms.destroy', $this->room->id))
            ->assertForbidden();

        $this->assertNotSoftDeleted($this->room);
    }

    public function test_a_moderator_cannot_delete_the_room(): void
    {
        $moderator = User::factory()->create();
        $this->room->moderators()->attach($moderator);

        $this->actingAs($moderator)
            ->delete(route('rooms.destroy', $this->room->id))
            ->assertForbidden();

        $this->assertNotSoftDeleted($this->room);
    }

    public function test_the_owner_deletes_the_room(): void
    {
        $this->actingAs($this->owner)
            ->delete(route('rooms.destroy', $this->room->id))
            ->assertRedirect(route('rooms.index'));

        $this->assertSoftDeleted($this->room);
    }

    public function test_another_player_cannot_remove_the_room_picture(): void
    {
        $this->room->forceFill(['photo_path' => 'rooms/picture.webp'])->save();

        $this->actingAs(User::factory()->create())
            ->delete(route('rooms.picture.delete', $this->room->id))
            ->assertForbidden();

        $this->assertSame('rooms/picture.webp', $this->room->fresh()->photo_path);
    }

    public function test_the_edit_page_sends_the_room_without_its_live_state(): void
    {
        $this->actingAs($this->owner)
            ->get(route('rooms.edit', $this->room->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Rooms/Edit')
                ->where('can_manage', true)
                ->missing('available_playlists')
                ->missing('room.subscriptions')
                ->has('room.moderators', 1));
    }

    public function test_a_moderator_edits_the_room_but_does_not_manage_it(): void
    {
        $moderator = User::factory()->create();
        $this->room->moderators()->attach($moderator);

        $this->actingAs($moderator)
            ->get(route('rooms.edit', $this->room->id))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_manage', false));
    }

    public function test_one_save_updates_the_room_and_its_options(): void
    {
        $this->actingAs($this->owner)
            ->put(route('rooms.update', $this->room->id), [
                'name' => 'Renamed Room',
                'category_id' => $this->room->category_id,
                'tracks_by_round' => 12,
                'track_duration' => 20,
                'pause_between_tracks' => 3,
                'pause_between_rounds' => 15,
                'is_chat_active' => true,
                'is_autostart' => false,
                'is_random' => true,
                'has_password' => true,
                'password' => 'secret',
            ])
            ->assertSessionHasNoErrors();

        $room = $this->room->fresh();
        $this->assertSame('Renamed Room', $room->name);
        $this->assertSame(12, (int) $room->tracks_by_round);
        $this->assertSame('secret', $room->password);
    }

    public function test_saving_only_the_room_keeps_its_options(): void
    {
        $this->room->update(['tracks_by_round' => 7, 'password' => 'kept']);

        $this->actingAs($this->owner)
            ->put(route('rooms.update', $this->room->id), ['name' => 'Renamed Room', 'category_id' => $this->room->category_id])
            ->assertSessionHasNoErrors();

        $this->assertSame(7, (int) $this->room->fresh()->tracks_by_round);
        $this->assertSame('kept', $this->room->fresh()->password);
    }

    public function test_playlist_search_offers_public_and_own_playlists_not_attached_yet(): void
    {
        $other = User::factory()->create();
        $attached = Playlist::create(['name' => 'Rock attached', 'user_id' => $other->id, 'is_public' => true]);
        $public = Playlist::create(['name' => 'Rock public', 'user_id' => $other->id, 'is_public' => true]);
        $mine = Playlist::create(['name' => 'Rock mine', 'user_id' => $this->owner->id, 'is_public' => false]);
        Playlist::create(['name' => 'Rock private of someone else', 'user_id' => $other->id, 'is_public' => false]);
        Playlist::create(['name' => 'Jazz public', 'user_id' => $other->id, 'is_public' => true]);
        $this->room->playlists()->attach($attached);

        $this->actingAs($this->owner)
            ->getJson(route('rooms.playlists.search', ['room' => $this->room->id, 'search' => 'Rock']))
            ->assertOk()
            ->assertJsonPath('playlists.*.id', [$mine->id, $public->id]);
    }

    public function test_a_moderator_cannot_search_playlists_to_attach(): void
    {
        $moderator = User::factory()->create();
        $this->room->moderators()->attach($moderator);

        $this->actingAs($moderator)
            ->getJson(route('rooms.playlists.search', $this->room->id))
            ->assertForbidden();
    }

    public function test_a_moderator_cannot_remove_another_moderator(): void
    {
        [$moderator, $other] = User::factory()->count(2)->create();
        $this->room->moderators()->attach([$moderator->id, $other->id]);

        $this->actingAs($moderator)
            ->delete(route('rooms.moderators.detach', $this->room->id), ['user_id' => $other->id])
            ->assertForbidden();

        $this->actingAs($moderator)
            ->delete(route('rooms.moderators.detach', $this->room->id), ['user_id' => $this->owner->id])
            ->assertForbidden();

        $this->assertTrue($other->isRoomModerator($this->room));
    }

    public function test_a_moderator_can_quit_the_room(): void
    {
        $moderator = User::factory()->create();
        $this->room->moderators()->attach($moderator);

        $this->actingAs($moderator)
            ->delete(route('rooms.moderators.detach', $this->room->id), ['user_id' => $moderator->id])
            ->assertRedirect();

        $this->assertFalse($moderator->isRoomModerator($this->room));
    }
}
