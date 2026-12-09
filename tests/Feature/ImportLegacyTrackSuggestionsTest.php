<?php

namespace Tests\Feature;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionSource;
use App\Enums\TrackSuggestionStatus;
use App\Jobs\ProcessTrackSuggestion;
use App\Models\Category;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Notifications\NewSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportLegacyTrackSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_each_public_room_suggestion_once_and_queues_matching(): void
    {
        Queue::fake([ProcessTrackSuggestion::class]);
        [$room, $firstModerator, $secondModerator] = $this->createPublicRoomWithModerators();
        $player = User::factory()->create();

        // Every moderator received a copy.
        $this->notify($firstModerator, $room, $player, "Louane - Secret\nZaz - Je veux", read: false, createdAt: '2025-03-02 10:00:00');
        $this->notify($secondModerator, $room, $player, "Louane - Secret\nZaz - Je veux", read: false, createdAt: '2025-03-01 09:00:00');

        $this->artisan('suggestions:import-legacy')->assertSuccessful();
        $this->artisan('suggestions:import-legacy')->assertSuccessful();

        $suggestions = TrackSuggestion::query()->orderBy('id')->get();
        $this->assertSame(['Louane - Secret', 'Zaz - Je veux'], $suggestions->pluck('query')->all());
        $this->assertTrue($suggestions->every(fn (TrackSuggestion $suggestion) => $suggestion->source === TrackSuggestionSource::Legacy
            && $suggestion->user_id === $player->id
            && $suggestion->created_at->equalTo('2025-03-01 09:00:00')));
        Queue::assertPushed(ProcessTrackSuggestion::class, 2);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_suggestions_read_or_done_by_any_moderator_are_skipped(): void
    {
        Queue::fake([ProcessTrackSuggestion::class]);
        [$room, $firstModerator, $secondModerator] = $this->createPublicRoomWithModerators();
        $player = User::factory()->create();

        $this->notify($firstModerator, $room, $player, "Louane - Secret\nUn petit mot pour vous remercier, j'adore ce jeu et toute l'équipe", read: true);
        $this->notify($secondModerator, $room, $player, "Louane - Secret\nUn petit mot pour vous remercier, j'adore ce jeu et toute l'équipe", read: false);
        $this->notify($firstModerator, $room, $player, "Pourquoi il n'y a plus de rap des années 90 dans cette salle, c'est dommage", read: false);

        $this->artisan('suggestions:import-legacy')->assertSuccessful();

        $message = TrackSuggestion::query()->sole();
        $this->assertSame(TrackSuggestionKind::Message, $message->kind);
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $message->status);
        $this->assertStringStartsWith('Pourquoi', $message->body);
        Queue::assertNotPushed(ProcessTrackSuggestion::class);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_dry_run_and_keep_notifications_leave_notifications_in_place(): void
    {
        Queue::fake([ProcessTrackSuggestion::class]);
        [$room, $moderator] = $this->createPublicRoomWithModerators();
        $player = User::factory()->create();
        $this->notify($moderator, $room, $player, 'Louane - Secret', read: false);
        $this->notify($moderator, $room, $player, 'Zaz - Je veux', read: true);

        $this->artisan('suggestions:import-legacy --dry-run')->assertSuccessful();
        $this->assertDatabaseCount('track_suggestions', 0);
        $this->assertDatabaseCount('notifications', 2);

        $this->artisan('suggestions:import-legacy --keep-notifications')->assertSuccessful();
        $this->assertDatabaseCount('track_suggestions', 1);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_the_notification_bell_of_moderators_is_refreshed(): void
    {
        Queue::fake([ProcessTrackSuggestion::class]);
        [, $moderator] = $this->createPublicRoomWithModerators();
        Cache::forever($moderator->id.'_unread_notifications', ['stale']);

        $this->artisan('suggestions:import-legacy')->assertSuccessful();

        $this->assertFalse(Cache::has($moderator->id.'_unread_notifications'));
    }

    public function test_private_rooms_are_ignored(): void
    {
        [$room, $moderator] = $this->createPublicRoomWithModerators();
        $room->update(['is_public' => false]);

        $this->notify($moderator, $room, User::factory()->create(), 'Louane - Secret', read: false);

        $this->artisan('suggestions:import-legacy')->assertSuccessful();

        $this->assertDatabaseCount('track_suggestions', 0);
        $this->assertDatabaseCount('notifications', 1);
    }

    /**
     * @return array{0: Room, 1: User, 2: User}
     */
    private function createPublicRoomWithModerators(): array
    {
        $firstModerator = User::factory()->create();
        $secondModerator = User::factory()->create();
        $room = Room::factory()->create([
            'user_id' => $firstModerator->id,
            'category_id' => Category::factory()->create()->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $room->moderators()->attach([$firstModerator->id, $secondModerator->id]);

        return [$room, $firstModerator, $secondModerator];
    }

    private function notify(User $moderator, Room $room, User $player, string $message, bool $read, string $createdAt = '2025-03-01 09:00:00'): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => NewSuggestion::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $moderator->id,
            'data' => json_encode([
                'room' => ['id' => $room->id, 'name' => $room->name, 'playlists' => ''],
                'user' => ['id' => $player->id, 'name' => $player->name],
                'created_at' => $createdAt,
                'message' => $message,
            ]),
            'read_at' => $read ? $createdAt : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
