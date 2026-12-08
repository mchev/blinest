<?php

namespace Tests\Feature;

use App\Enums\ChallengeType;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Services\Challenges\DuelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesOfficialTracks;
use Tests\TestCase;

class DuelTest extends TestCase
{
    use CreatesOfficialTracks, RefreshDatabase;

    public function test_creating_a_duel_freezes_questions_and_opens_its_page(): void
    {
        $this->createOfficialTracks(50);
        $creator = User::factory()->create();

        $response = $this->actingAs($creator)->post(route('duels.store'));

        $duel = Challenge::query()->where('type', ChallengeType::Duel)->sole();
        $response->assertRedirect(route('duels.show', $duel));
        $this->assertSame($creator->id, $duel->creator_id);
        $this->assertCount(10, $duel->questions);
        $this->assertTrue($duel->expires_at->isFuture());
    }

    public function test_first_player_to_open_the_link_becomes_the_opponent(): void
    {
        $duel = Challenge::factory()->duel()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($friend)->postJson(route('challenges.question', $duel))->assertOk();
        $this->actingAs($stranger)->postJson(route('challenges.question', $duel))->assertForbidden();

        $this->assertSame($friend->id, $duel->fresh()->opponent_id);
    }

    public function test_an_expired_duel_cannot_be_started(): void
    {
        $duel = Challenge::factory()->duel()->create(['expires_at' => now()->subMinute()]);

        $this->actingAs($duel->creator)->postJson(route('challenges.question', $duel))->assertForbidden();
    }

    public function test_when_both_players_finish_the_best_score_wins_and_earns_xp(): void
    {
        Queue::fake();
        $duel = Challenge::factory()->duel()->withQuestions(1)->create();
        $friend = User::factory()->create();

        $this->playPerfectly($duel->creator, $duel);
        $this->assertNull($duel->fresh()->resolved_at);

        $this->actingAs($friend)->postJson(route('challenges.question', $duel));
        $wrongChoice = ($duel->questions[0]['answer'] + 1) % 4;
        $this->answer($duel, 0, $wrongChoice)
            ->assertJsonPath('summary.duel.status', DuelService::OUTCOME_LOSS)
            ->assertJsonPath('summary.rival_results.correct_count', 1);

        $this->assertNotNull($duel->fresh()->resolved_at);
        $this->assertDatabaseHas('challenge_attempts', ['user_id' => $duel->creator_id, 'outcome' => 'win', 'xp_awarded' => DuelService::XP_WIN]);
        $this->assertDatabaseHas('challenge_attempts', ['user_id' => $friend->id, 'outcome' => 'loss', 'xp_awarded' => DuelService::XP_LOSS]);
        $this->assertSame(['wins' => 1, 'losses' => 0, 'draws' => 0], app(DuelService::class)->recordFor($duel->creator));
    }

    public function test_equal_scores_are_a_draw(): void
    {
        $duel = Challenge::factory()->duel()->create(['opponent_id' => User::factory()]);
        ChallengeAttempt::factory()->for($duel)->for($duel->creator)->finished(900)->create();
        ChallengeAttempt::factory()->for($duel)->for($duel->opponent)->finished(900)->create();

        app(DuelService::class)->resolve($duel);

        $this->assertSame(2, ChallengeAttempt::query()->where('outcome', 'draw')->where('xp_awarded', DuelService::XP_DRAW)->count());
    }

    public function test_visitors_without_an_account_see_the_invitation(): void
    {
        $duel = Challenge::factory()->duel()->create();

        $this->get(route('duels.show', $duel))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Challenges/Duel')
                ->where('state', 'needs_account')
                ->where('duel.rival.name', $duel->creator->name)
                ->where('duel.me', null));
    }

    public function test_rematch_reserves_the_new_duel_for_the_same_rival(): void
    {
        $this->createOfficialTracks(50);
        $duel = Challenge::factory()->duel()->create(['opponent_id' => User::factory(), 'resolved_at' => now()]);

        $this->actingAs($duel->opponent)->post(route('duels.rematch', $duel))->assertRedirect();

        $rematch = Challenge::query()->latest('id')->first();
        $this->assertSame($duel->opponent_id, $rematch->creator_id);
        $this->assertSame($duel->creator_id, $rematch->opponent_id);
    }

    public function test_home_teaser_counts_the_duels_waiting_for_the_player(): void
    {
        $this->createOfficialTracks(50);
        $player = User::factory()->create();
        Challenge::factory()->duel($player)->create();
        Challenge::factory()->duel()->create(['opponent_id' => $player->id]);
        $alreadyPlayed = Challenge::factory()->duel($player)->create();
        ChallengeAttempt::factory()->for($alreadyPlayed)->for($player)->finished(500)->create();
        Challenge::factory()->duel($player)->create(['expires_at' => now()->subDay()]);

        $this->actingAs($player)
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page
                ->missing('challenge_teaser')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('challenge_teaser.can_play', true)
                    ->where('challenge_teaser.duels_waiting', 2)
                    ->where('challenge_teaser.daily.available', true)
                    ->where('challenge_teaser.daily.played', false)));
    }

    private function playPerfectly(User $player, Challenge $duel): void
    {
        $this->actingAs($player);

        foreach ($duel->questions as $index => $question) {
            $this->postJson(route('challenges.question', $duel));
            $this->answer($duel, $index, $question['answer']);
        }
    }

    private function answer(Challenge $challenge, int $question, ?int $choice): TestResponse
    {
        return $this->postJson(route('challenges.answer', $challenge), ['question' => $question, 'choice' => $choice]);
    }
}
