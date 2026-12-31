<?php

namespace Tests\Feature;

use App\Enums\PlayerLevel;
use App\Events\NewScore;
use App\Events\UserHasFoundAllTheAnswers;
use App\Models\AnswerType;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\RoomPlayerLevel;
use App\Models\Round;
use App\Models\RoundStanding;
use App\Models\TotalScore;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use App\Services\RoundFinalizationService;
use App\Services\RoundPlayerLevelService;
use App\Services\RoundScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\GrantsRoomParticipation;
use Tests\TestCase;

class PlayerLevelGameTest extends TestCase
{
    use GrantsRoomParticipation;
    use RefreshDatabase;

    private Round $round;

    private Track $track;

    /** @var list<Track> */
    private array $otherTracks = [];

    private User $player;

    private TrackAnswer $artist;

    private TrackAnswer $title;

    private ?TrackAnswer $movie = null;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::ping();
            Redis::flushdb();
        } catch (\Exception $e) {
            $this->markTestSkipped('Redis is not available: '.$e->getMessage());
        }

        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);
    }

    protected function tearDown(): void
    {
        try {
            Redis::flushdb();
        } catch (\Exception $e) {
            // ignore
        }

        parent::tearDown();
    }

    public function test_an_answer_found_alone_scores_in_full_with_its_bonuses(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);

        $this->answerAt(3, 'Daft Punk')->assertOk()->assertJsonPath('good_answers.0.id', $this->artist->id);

        $this->assertSame(2.0, $this->gamePoints());
        $this->assertSame(2.0, $this->rawPoints());
    }

    public function test_only_the_answer_whose_first_letters_were_shown_loses_its_bonuses_and_a_quarter(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);

        $this->answerAt(12, 'Daft Punk One More Time')->assertOk()->assertJsonCount(2, 'good_answers');

        $this->assertSame(0.75 + 1.5, $this->gamePoints());
        $this->assertSame(1.5, $this->rawPoints());
        $this->assertTrue(collect($this->history())->firstWhere('answer_id', $this->artist->id)['aided']);
    }

    public function test_once_the_hint_shows_every_answer_counts_as_assisted(): void
    {
        $this->createLevelRound(PlayerLevel::Medium, hint: 'French duo');

        $this->assistsAt(5)->assertJsonPath('hint', null);
        $this->assistsAt(8)->assertJsonPath('hint', 'French duo');
        $this->answerAt(9, 'One More Time')->assertOk();

        $this->assertSame(0.75, $this->gamePoints());
        $this->assertSame(0.0, $this->rawPoints());
    }

    public function test_medium_level_reveals_the_first_letters_only_when_their_time_comes(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);

        $this->assistsAt(5)->assertOk()->assertJsonPath('elapsed', 5)->assertJsonPath('letters', [])->assertJsonPath('choosable', []);
        $this->assistsAt(12)->assertJsonPath('letters', [['answer_id' => $this->artist->id, 'mask' => 'D___ P___']]);
        $this->assistsAt(21)->assertJsonCount(2, 'letters');
    }

    public function test_hard_level_gets_the_hint_at_mid_track_then_the_artist_first_letters(): void
    {
        $this->createLevelRound(PlayerLevel::Hard, hint: 'French duo');

        $this->assistsAt(14)->assertJsonPath('hint', null)->assertJsonPath('letters', []);
        $this->assistsAt(16)->assertJsonPath('hint', 'French duo')->assertJsonPath('letters', []);
        $this->assistsAt(21)
            ->assertJsonPath('letters', [['answer_id' => $this->artist->id, 'mask' => 'D___ P___']])
            ->assertJsonPath('choosable', []);
    }

    public function test_expert_level_gets_no_assist_and_scores_in_full_until_the_end(): void
    {
        $this->createLevelRound(PlayerLevel::Expert, hint: 'French duo');

        $this->assistsAt(29)
            ->assertJsonPath('schedule', [])
            ->assertJsonPath('hint', null)
            ->assertJsonPath('letters', []);
        $this->answerAt(29, 'Daft Punk')->assertOk();

        $this->assertSame(1.5, $this->gamePoints());
        $this->assertSame(1.5, $this->rawPoints());
    }

    public function test_easy_level_scores_half_the_points_with_the_multiple_choice(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);

        $this->answerAt(3, 'Daft Punk')->assertOk();
        $this->assertSame(2.0, $this->gamePoints());

        $choices = $this->openChoicesAt(4, $this->title->id)->assertOk()->json('choices');
        $this->assertCount(1, $choices);
        $this->assertSame($this->title->id, $choices[0]['answer_id']);
        $this->assertCount(4, $choices[0]['options']);
        $this->assertContains('One More Time', $choices[0]['options']);

        $this->chooseAt(5, $this->title->id, 'One More Time')->assertOk()->assertJsonPath('good_answers.0.id', $this->title->id);

        $this->assertSame(2.0 + 0.5, $this->gamePoints());
        $this->assertSame(2.0, $this->rawPoints());
    }

    public function test_the_multiple_choice_of_one_answer_leaves_the_other_to_find_alone(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->openChoicesAt(2, $this->title->id)->assertOk()->assertJsonCount(1, 'choices');

        $this->answerAt(3, 'Daft Punk')->assertOk();

        $this->assertSame(2.0, $this->gamePoints());
        $this->assertSame(2.0, $this->rawPoints());
    }

    public function test_an_answer_typed_after_opening_its_multiple_choice_scores_as_chosen(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->openChoicesAt(2, $this->title->id)->assertOk();

        $this->answerAt(3, 'One More Time')->assertOk();

        $this->assertSame(0.5, $this->gamePoints());
        $this->assertSame(0.0, $this->rawPoints());
    }

    public function test_a_wrong_option_loses_the_answer_for_the_track(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->openChoicesAt(5, $this->title->id)->assertOk();

        $this->chooseAt(6, $this->title->id, 'Get Lucky')->assertOk()->assertJsonPath('good_answers', []);
        $this->chooseAt(7, $this->title->id, 'One More Time')->assertStatus(422);
        $this->answerAt(8, 'One More Time')->assertOk()->assertJsonPath('good_answers', []);

        $this->assertSame(0.0, $this->gamePoints());
    }

    public function test_an_answer_in_the_multiple_choice_never_shows_its_first_letters(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->openChoicesAt(2, $this->title->id)->assertOk();

        $this->assistsAt(25)
            ->assertJsonPath('letters', [['answer_id' => $this->artist->id, 'mask' => 'D___ P___']])
            ->assertJsonPath('choosable', []);
    }

    public function test_an_answer_whose_first_letters_have_shown_gets_no_multiple_choice(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);

        $this->assistsAt(12)->assertJsonPath('choosable', [$this->title->id]);
        $this->openChoicesAt(12, $this->artist->id)->assertStatus(409)->assertJsonPath('error', 'choices_unavailable');
    }

    public function test_an_answer_without_enough_wrong_options_keeps_its_first_letters(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        TrackAnswer::query()
            ->where('answer_type_id', $this->artist->answer_type_id)
            ->where('track_id', '!=', $this->track->id)
            ->delete();

        $this->assistsAt(2)->assertJsonPath('choosable', [$this->title->id]);
        $this->openChoicesAt(2, $this->artist->id)->assertStatus(409);
    }

    public function test_the_multiple_choice_never_offers_answers_of_tracks_already_played_in_the_round(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->round->update(['tracks' => [$this->otherTracks[0]->id, $this->track->id], 'current' => 2]);

        $this->assistsAt(2)->assertJsonPath('choosable', []);
        $this->openChoicesAt(2, $this->title->id)->assertStatus(409);
    }

    public function test_multiple_choice_is_only_open_to_the_easy_level(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);

        $this->openChoicesAt(5, $this->title->id)->assertForbidden();
    }

    public function test_a_level_changed_during_a_round_applies_from_the_next_round(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $this->assistsAt(2)->assertJsonPath('level', PlayerLevel::Easy->value);

        $this->putJson(route('player-level.update'), ['player_level' => PlayerLevel::Expert->value, 'room_id' => $this->round->room_id])->assertOk();

        $this->assertSame(PlayerLevel::Expert, $this->player->refresh()->playerLevelFor($this->round->room_id));
        $this->assistsAt(3)->assertJsonPath('level', PlayerLevel::Easy->value)->assertJsonCount(2, 'choosable');
    }

    public function test_a_round_is_played_at_the_level_chosen_for_its_room(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        RoomPlayerLevel::factory()->for($this->player)->create(['room_id' => $this->round->room_id, 'player_level' => PlayerLevel::Expert]);

        $this->assistsAt(2)->assertJsonPath('level', PlayerLevel::Expert->value);
    }

    public function test_a_level_chosen_for_a_room_changes_only_that_room(): void
    {
        $this->createLevelRound(PlayerLevel::Easy);
        $otherRoom = $this->createRoom(hasPlayerLevels: true);

        $this->putJson(route('player-level.update'), ['player_level' => PlayerLevel::Expert->value, 'room_id' => $otherRoom->id])->assertOk();

        $this->player->refresh();
        $this->assertSame(PlayerLevel::Expert, $this->player->playerLevelFor($otherRoom));
        $this->assertSame(PlayerLevel::Easy, $this->player->player_level);
        $this->assistsAt(2)->assertJsonPath('level', PlayerLevel::Easy->value);
    }

    public function test_a_level_can_only_be_chosen_for_a_room_with_player_levels(): void
    {
        $room = $this->createRoom(hasPlayerLevels: false);

        $this->actingAs(User::factory()->create())
            ->putJson(route('player-level.update'), ['player_level' => PlayerLevel::Hard->value, 'room_id' => $room->id])
            ->assertJsonValidationErrors('room_id');
    }

    public function test_player_level_must_be_one_of_the_four_levels(): void
    {
        $this->actingAs(User::factory()->create())
            ->putJson(route('player-level.update'), ['player_level' => 4])
            ->assertJsonValidationErrors('player_level');
    }

    public function test_the_hint_command_is_off_in_a_room_with_player_levels(): void
    {
        $this->createLevelRound(PlayerLevel::Medium, hint: 'French duo');

        $this->answerAt(3, '!indice')->assertOk()->assertJsonPath('message.type', 'bad');
    }

    public function test_the_room_chooses_which_answers_get_their_first_letters(): void
    {
        $this->createLevelRound(PlayerLevel::Medium, withMovies: true);
        $this->round->update(['player_level_answer_types' => [$this->movie->answer_type_id]]);

        $this->assistsAt(12)
            ->assertJsonPath('types', ['Movie'])
            ->assertJsonPath('schedule', [['kind' => 'main_letter', 'at' => 10, 'type_id' => $this->movie->answer_type_id, 'type' => 'Movie']])
            ->assertJsonPath('letters', [['answer_id' => $this->movie->id, 'mask' => 'T___ L_____']]);

        $this->answerAt(12, 'Daft Punk')->assertOk();
        $this->answerAt(13, 'Tron Legacy')->assertOk();

        $this->assertSame(1.5 + 0.75, $this->gamePoints());
        $this->assertSame(1.5, $this->rawPoints());
    }

    public function test_the_multiple_choice_only_concerns_the_answers_the_room_chose(): void
    {
        $this->createLevelRound(PlayerLevel::Easy, withMovies: true);
        $this->round->update(['player_level_answer_types' => [$this->movie->answer_type_id, $this->title->answer_type_id]]);

        $this->assistsAt(2)->assertJsonPath('choosable', [$this->title->id, $this->movie->id]);
        $this->openChoicesAt(2, $this->artist->id)->assertStatus(409);

        $options = $this->openChoicesAt(2, $this->movie->id)->assertOk()->json('choices.0.options');
        $this->assertEqualsCanonicalizing(['Tron Legacy', 'Interstellar', 'Drive', 'Electroma'], $options);
    }

    public function test_the_multiple_choice_offers_each_movie_once_and_never_another_way_to_write_the_answer(): void
    {
        $this->createLevelRound(PlayerLevel::Easy, withMovies: true);
        $this->round->update(['player_level_answer_types' => [$this->movie->answer_type_id]]);
        $this->movie->update(['value' => 'Le Roi Lion', 'aliases' => ['The Lion King']]);
        TrackAnswer::query()->where('answer_type_id', $this->movie->answer_type_id)->where('track_id', '!=', $this->track->id)->delete();
        $owner = $this->round->room->owner;
        $playlist = $this->round->room->playlists()->first();
        foreach (['Le Roi Lion', 'le roi lion (1994)', 'The Lion King', 'Le Roi Lionn', 'Aladdin', 'aladdin !', 'Aladdin', 'Mulan', 'Hercule'] as $movie) {
            $other = $this->createTrack($playlist, $owner);
            TrackAnswer::create(['track_id' => $other->id, 'answer_type_id' => $this->movie->answer_type_id, 'value' => $movie, 'score' => 1.0]);
        }
        Cache::forget(Track::answersCacheKey($this->track->id));

        $options = $this->openChoicesAt(2, $this->movie->id)->assertOk()->json('choices.0.options');

        $this->assertEqualsCanonicalizing(['le roi lion', 'aladdin', 'mulan', 'hercule'], array_map('sanitizeString', $options));
    }

    public function test_answer_types_removed_since_give_the_assists_back_to_the_artist_and_title(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);
        $this->round->update(['player_level_answer_types' => [999]]);

        $this->assistsAt(21)->assertJsonPath('types', ['Artist', 'Title'])->assertJsonCount(2, 'letters');
    }

    public function test_room_moderator_chooses_the_answers_with_assists_for_the_next_rounds_only(): void
    {
        $this->createLevelRound(PlayerLevel::Medium, withMovies: true);
        $room = $this->round->room;
        $room->moderators()->attach($this->player);
        $options = ['tracks_by_round' => 10, 'track_duration' => 30, 'pause_between_tracks' => 5, 'pause_between_rounds' => 10, 'is_chat_active' => true, 'is_autostart' => true, 'is_random' => true, 'has_player_levels' => true];
        $movieType = $this->movie->answer_type_id;
        $titleType = $this->title->answer_type_id;

        $this->actingAs($this->player)->putJson(route('rooms.options', $room->id), [...$options, 'player_level_answer_types' => [$titleType, $titleType]])
            ->assertJsonValidationErrors('player_level_answer_types.1');
        $this->putJson(route('rooms.options', $room->id), [...$options, 'player_level_answer_types' => [999]])
            ->assertJsonValidationErrors('player_level_answer_types.0');
        $this->putJson(route('rooms.options', $room->id), [...$options, 'player_level_answer_types' => [$movieType, $titleType, $this->artist->answer_type_id]])
            ->assertJsonValidationErrors('player_level_answer_types');

        $this->put(route('rooms.options', $room->id), [...$options, 'player_level_answer_types' => [$movieType, $titleType]])->assertRedirect();
        $this->put(route('rooms.options', $room->id), [...$options, 'player_level_answer_types' => null])->assertRedirect();

        $this->assertSame([$movieType, $titleType], $room->refresh()->player_level_answer_types);
        $this->assertNull($this->round->refresh()->player_level_answer_types);
    }

    public function test_the_options_form_offers_the_answer_types_of_the_room_tracks_to_its_moderators(): void
    {
        $this->createLevelRound(PlayerLevel::Medium, withMovies: true);
        $room = $this->round->room;
        $route = route('rooms.player-level-answer-types', $room->id);

        $this->actingAs($this->player)->getJson($route)->assertForbidden();

        $room->moderators()->attach($this->player);
        $response = $this->getJson($route)
            ->assertOk()
            ->assertJsonPath('selected', [$this->artist->answer_type_id, $this->title->answer_type_id]);

        $this->assertEqualsCanonicalizing(
            [['id' => $this->artist->answer_type_id, 'name' => 'Artist', 'tracks' => 4], ['id' => $this->title->answer_type_id, 'name' => 'Title', 'tracks' => 4], ['id' => $this->movie->answer_type_id, 'name' => 'Movie', 'tracks' => 4]],
            $response->json('available'),
        );
    }

    public function test_room_moderator_turns_player_levels_on_for_the_next_rounds_only(): void
    {
        $this->createLevelRound(PlayerLevel::Medium);
        $room = $this->round->room;
        $room->update(['has_player_levels' => false]);
        $this->round->update(['has_player_levels' => false]);
        $options = ['tracks_by_round' => 10, 'track_duration' => 30, 'pause_between_tracks' => 5, 'pause_between_rounds' => 10, 'is_chat_active' => true, 'is_autostart' => true, 'is_random' => true, 'has_player_levels' => true];

        $this->actingAs($this->player)->putJson(route('rooms.options', $room->id), $options)->assertForbidden();
        $this->assertFalse($room->refresh()->has_player_levels);

        $room->moderators()->attach($this->player);
        $this->actingAs($this->player)->put(route('rooms.options', $room->id), $options)->assertRedirect();

        $this->assertTrue($room->refresh()->has_player_levels);
        $this->assertFalse($this->round->refresh()->has_player_levels);
    }

    public function test_finalized_round_ranks_on_the_raw_score_and_keeps_the_game_points_for_the_podium(): void
    {
        Bus::fake();
        $this->createLevelRound(PlayerLevel::Medium);
        $other = User::factory()->create(['player_level' => PlayerLevel::Easy]);
        $scores = app(RoundScoreService::class);
        $levels = app(RoundPlayerLevelService::class);

        $levels->playerLevel($this->round, $this->player);
        $levels->playerLevel($this->round, $other);
        $scores->addScore($this->round->id, $this->player->id, 3);
        $scores->addRawScore($this->round->id, $this->player->id, 3);
        $scores->addScore($this->round->id, $other->id, 6);
        $scores->addRawScore($this->round->id, $other->id, 1);
        $this->round->update(['is_playing' => false, 'finished_at' => now()]);

        app(RoundFinalizationService::class)->finalize($this->round);

        $standing = RoundStanding::query()->where('user_id', $other->id)->sole();
        $this->assertSame(['total_score' => '1.00', 'game_score' => '6.00', 'player_level' => 0, 'position' => 2], $standing->only(['total_score', 'game_score', 'player_level', 'position']));
        $this->assertSame([$other->id, $this->player->id], $this->round->usersPodium()->pluck('user_id')->all());
        $this->assertEquals(1, TotalScore::query()->where('totalscorable_id', $other->id)->value('score'));
    }

    private function createLevelRound(PlayerLevel $playerLevel, ?string $hint = null, bool $withMovies = false): void
    {
        $owner = User::factory()->create();
        $this->player = User::factory()->create(['player_level' => $playerLevel]);

        $room = Room::create([
            'name' => 'Levels Room',
            'user_id' => $owner->id,
            'category_id' => Category::create(['name' => 'Test Category'])->id,
            'is_public' => true,
            'is_featured' => false,
            'track_duration' => 30,
            'tracks_by_round' => 10,
            'has_player_levels' => true,
        ]);
        $playlist = Playlist::create(['name' => 'Test Playlist', 'user_id' => $owner->id]);
        $room->playlists()->attach($playlist);

        $artistType = AnswerType::create(['name' => 'Artist']);
        $titleType = AnswerType::create(['name' => 'Title']);

        $this->track = $this->createTrack($playlist, $owner, ['hint' => $hint]);
        $this->artist = TrackAnswer::create(['track_id' => $this->track->id, 'answer_type_id' => $artistType->id, 'value' => 'Daft Punk', 'score' => 1.0]);
        $this->title = TrackAnswer::create(['track_id' => $this->track->id, 'answer_type_id' => $titleType->id, 'value' => 'One More Time', 'score' => 1.0]);

        $movieType = $withMovies ? AnswerType::create(['name' => 'Movie']) : null;
        if ($movieType) {
            $this->movie = TrackAnswer::create(['track_id' => $this->track->id, 'answer_type_id' => $movieType->id, 'value' => 'Tron Legacy', 'score' => 1.0]);
        }

        $movies = ['Interstellar', 'Drive', 'Electroma'];
        foreach (['Around The World' => 'Justice', 'Get Lucky' => 'Air', 'Harder Better' => 'Cassius'] as $otherTitle => $otherArtist) {
            $other = $this->createTrack($playlist, $owner);
            $this->otherTracks[] = $other;
            TrackAnswer::create(['track_id' => $other->id, 'answer_type_id' => $titleType->id, 'value' => $otherTitle, 'score' => 1.0]);
            TrackAnswer::create(['track_id' => $other->id, 'answer_type_id' => $artistType->id, 'value' => $otherArtist, 'score' => 1.0]);
            if ($movieType) {
                TrackAnswer::create(['track_id' => $other->id, 'answer_type_id' => $movieType->id, 'value' => array_shift($movies), 'score' => 1.0]);
            }
        }

        $this->round = Round::create([
            'room_id' => $room->id,
            'is_playing' => true,
            'current' => 1,
            'tracks' => [$this->track->id],
            'has_player_levels' => true,
        ]);

        Cache::forget(Track::answersCacheKey($this->track->id));
        $this->grantRoomParticipation($room, $this->player);
    }

    private function createRoom(bool $hasPlayerLevels): Room
    {
        $owner = User::factory()->create();

        return Room::create([
            'name' => 'Other Room '.uniqid(),
            'user_id' => $owner->id,
            'category_id' => Category::firstOrCreate(['name' => 'Test Category'])->id,
            'is_public' => true,
            'is_featured' => false,
            'has_player_levels' => $hasPlayerLevels,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTrack(Playlist $playlist, User $owner, array $attributes = []): Track
    {
        return Track::create([
            'playlist_id' => $playlist->id,
            'user_id' => $owner->id,
            'provider' => 'youtube',
            'provider_id' => uniqid('track-'),
            'preview_url' => 'https://example.com/preview',
            'artwork_url' => 'https://example.com/artwork',
            ...$attributes,
        ]);
    }

    private function startedSecondsAgo(float $seconds): void
    {
        $this->round->update(['current_track_started_at' => now()->subMilliseconds((int) ($seconds * 1000))]);
    }

    private function answerAt(float $seconds, string $text): TestResponse
    {
        $this->startedSecondsAgo($seconds);

        return $this->postJson(route('rounds.track.check', [$this->round, $this->track]), ['text' => $text, 'words' => [], 'currentTime' => $seconds]);
    }

    private function assistsAt(float $seconds): TestResponse
    {
        $this->startedSecondsAgo($seconds);

        return $this->getJson(route('rounds.tracks.assists', [$this->round, $this->track]));
    }

    private function openChoicesAt(float $seconds, int $answerId): TestResponse
    {
        $this->startedSecondsAgo($seconds);

        return $this->postJson(route('rounds.tracks.choices.open', [$this->round, $this->track]), ['answer_id' => $answerId]);
    }

    private function chooseAt(float $seconds, int $answerId, string $option): TestResponse
    {
        $this->startedSecondsAgo($seconds);

        return $this->postJson(route('rounds.tracks.choices.choose', [$this->round, $this->track]), ['answer_id' => $answerId, 'option' => $option, 'currentTime' => $seconds]);
    }

    private function gamePoints(): float
    {
        return app(RoundScoreService::class)->getUserScore($this->round->id, $this->player->id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        return app(RoundScoreService::class)->getTracksHistory($this->round->id, $this->player->id);
    }

    private function rawPoints(): float
    {
        return app(RoundScoreService::class)->getAllRawScores($this->round->id)[$this->player->id] ?? 0.0;
    }
}
