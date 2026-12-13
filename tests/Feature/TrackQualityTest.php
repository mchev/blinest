<?php

namespace Tests\Feature;

use App\Enums\TrackDownvoteReason;
use App\Jobs\ProcessDeletedTrack;
use App\Jobs\RecordRoundTrackStats;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\Round;
use App\Models\RoundStanding;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrackQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_round_stats_set_difficulty_from_find_rate_except_manual_ones(): void
    {
        config(['track_suggestions.quality.min_players_for_stats' => 3]);
        [$moderator, $room, $playlist] = $this->createModeratedRoom();
        $easy = $this->createTrack($playlist, 'Easy song');
        $hard = $this->createTrack($playlist, 'Hard song');
        $manual = $this->createTrack($playlist, 'Manual song', ['dificulty' => 1, 'difficulty_manual' => true]);
        $round = Round::create([
            'room_id' => $room->id,
            'finished_at' => now(),
            'is_playing' => false,
            'current' => 3,
            'tracks' => [$easy->id, $hard->id, $manual->id],
        ]);

        foreach (User::factory()->count(3)->create() as $position => $player) {
            $this->createStanding($round, $player, $position + 1, [$easy->id]);
        }

        RecordRoundTrackStats::dispatchSync($round->id);
        RecordRoundTrackStats::dispatchSync($round->id);

        $this->assertSame(['stat_players' => 3, 'stat_finds' => 3, 'dificulty' => 0], $easy->refresh()->only(['stat_players', 'stat_finds', 'dificulty']));
        $this->assertSame(['stat_players' => 3, 'stat_finds' => 0, 'dificulty' => 3], $hard->refresh()->only(['stat_players', 'stat_finds', 'dificulty']));
        $this->assertSame(1, $manual->refresh()->dificulty);
    }

    public function test_only_answers_found_without_assist_count_as_finds(): void
    {
        config(['track_suggestions.quality.min_players_for_stats' => 3]);
        [, $room, $playlist] = $this->createModeratedRoom();
        $track = $this->createTrack($playlist, 'Song');
        $round = Round::create(['room_id' => $room->id, 'finished_at' => now(), 'is_playing' => false, 'current' => 1, 'tracks' => [$track->id]]);
        [$alone, $aided, $listener] = User::factory()->count(3)->create();

        $this->createStanding($round, $alone, 1, [$track->id]);
        $this->createStanding($round, $aided, 2, [], [['track_id' => $track->id, 'answer_id' => 1, 'score' => 1, 'aided' => true]]);
        $this->createStanding($round, $listener, 3, [], [['track_id' => $track->id, 'answer_id' => null, 'score' => null]]);

        RecordRoundTrackStats::dispatchSync($round->id);

        $this->assertSame(['stat_players' => 3, 'stat_finds' => 1], $track->refresh()->only(['stat_players', 'stat_finds']));
    }

    public function test_tracks_with_repeated_actionable_downvotes_are_listed_until_kept(): void
    {
        [$moderator, , $playlist] = $this->createModeratedRoom();
        $flagged = $this->createTrack($playlist, 'Broken song');
        $disliked = $this->createTrack($playlist, 'Disliked song');
        $this->downvote($flagged, TrackDownvoteReason::SoundQuality, 3);
        $this->downvote($disliked, TrackDownvoteReason::PersonalTaste, 5);

        $this->actingAs($moderator)
            ->get(route('moderation.track-quality.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Moderation/TrackQuality')
                ->has('tracks.data', 1)
                ->where('tracks.data.0.id', $flagged->id)
                ->where('tracks.data.0.flags.sound_quality', 3)
            );

        $this->actingAs($moderator)->post(route('moderation.track-quality.dismiss', $flagged))->assertSessionHas('success');

        $this->actingAs($moderator)
            ->get(route('moderation.track-quality.index'))
            ->assertInertia(fn (Assert $page) => $page->has('tracks.data', 0));
    }

    public function test_a_single_answer_report_flags_the_track_with_its_comment(): void
    {
        [$moderator, , $playlist] = $this->createModeratedRoom();
        $reported = $this->createTrack($playlist, 'Wrong answers song');
        $this->downvote($reported, TrackDownvoteReason::Other, 1, 'The title is the album name');
        $this->downvote($this->createTrack($playlist, 'Once badly cut'), TrackDownvoteReason::PassageChoice, 1);

        $this->actingAs($moderator)
            ->get(route('moderation.track-quality.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tracks.data', 1)
                ->where('tracks.data.0.id', $reported->id)
                ->where('tracks.data.0.flags.other', 1)
                ->where('tracks.data.0.comments.0.comment', 'The title is the album name')
            );
    }

    public function test_moderator_deletes_a_flagged_track(): void
    {
        Queue::fake([ProcessDeletedTrack::class]);
        [$moderator, , $playlist] = $this->createModeratedRoom();
        $track = $this->createTrack($playlist, 'Broken song');

        $this->actingAs($moderator)->delete(route('moderation.track-quality.destroy', $track))->assertSessionHas('success');

        Queue::assertPushed(ProcessDeletedTrack::class, fn (ProcessDeletedTrack $job) => $job->track->is($track));
    }

    public function test_moderator_of_another_room_cannot_delete_a_track(): void
    {
        Queue::fake([ProcessDeletedTrack::class]);
        [, , $playlist] = $this->createModeratedRoom();
        [$otherModerator] = $this->createModeratedRoom();
        $track = $this->createTrack($playlist, 'Broken song');

        $this->actingAs($otherModerator)->delete(route('moderation.track-quality.destroy', $track))->assertForbidden();

        Queue::assertNotPushed(ProcessDeletedTrack::class);
    }

    public function test_clean_titles_previews_then_applies_and_keeps_the_old_title_as_alias(): void
    {
        [, , $playlist] = $this->createModeratedRoom();
        $track = $this->createTrack($playlist, 'Bohemian Rhapsody - Remastered 2011');
        $title = $track->answers()->where('answer_type_id', 2)->sole();

        $this->artisan('tracks:clean-titles')->assertSuccessful();
        $this->assertSame('Bohemian Rhapsody - Remastered 2011', $title->refresh()->value);

        $this->artisan('tracks:clean-titles', ['--apply' => true])->assertSuccessful();
        $title->refresh();
        $this->assertSame('Bohemian Rhapsody', $title->value);
        $this->assertSame(['Bohemian Rhapsody - Remastered 2011'], $title->aliases);
    }

    /**
     * @return array{0: User, 1: Room, 2: Playlist}
     */
    private function createModeratedRoom(): array
    {
        $moderator = User::factory()->create(['email_verified_at' => now()]);
        $room = Room::factory()->create([
            'user_id' => $moderator->id,
            'category_id' => Category::factory()->create()->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $room->moderators()->attach($moderator->id);
        $playlist = Playlist::query()->create(['name' => 'Official '.$room->id, 'user_id' => $moderator->id, 'is_public' => true]);
        $room->playlists()->attach($playlist->id);

        return [$moderator, $room, $playlist];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTrack(Playlist $playlist, string $title, array $attributes = []): Track
    {
        $track = Track::query()->create([
            'playlist_id' => $playlist->id,
            'user_id' => $playlist->user_id,
            'provider' => 'deezer',
            'provider_id' => (string) random_int(1, 999999),
            'preview_url' => 'deezer://1',
            'artwork_url' => 'https://cdn.example.com/a.jpg',
            ...$attributes,
        ]);
        $track->answers()->create(['answer_type_id' => 1, 'value' => 'Artist']);
        $track->answers()->create(['answer_type_id' => 2, 'value' => $title]);

        return $track;
    }

    private function downvote(Track $track, TrackDownvoteReason $reason, int $count, ?string $comment = null): void
    {
        foreach (User::factory()->count($count)->create() as $voter) {
            DB::table('votes')->insert([
                'user_id' => $voter->id,
                'votes' => -1,
                'downvote_reason' => $reason->value,
                'downvote_comment' => $comment,
                'votable_type' => $track->getMorphClass(),
                'votable_id' => $track->id,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ]);
        }
    }

    /**
     * @param  list<int>  $foundTrackIds
     * @param  list<array<string, mixed>>  $otherHistory
     */
    private function createStanding(Round $round, User $player, int $position, array $foundTrackIds, array $otherHistory = []): void
    {
        RoundStanding::create([
            'round_id' => $round->id,
            'room_id' => $round->room_id,
            'user_id' => $player->id,
            'position' => $position,
            'total_score' => 10,
            'elo_before' => 1500,
            'elo_after' => 1500,
            'elo_change' => 0,
            'is_elo_counted' => false,
            'tracks_history' => [...array_map(fn (int $trackId) => ['track_id' => $trackId, 'answer_id' => 1, 'score' => 1], $foundTrackIds), ...$otherHistory],
        ]);
    }
}
