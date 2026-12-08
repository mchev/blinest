<?php

namespace Tests\Feature;

use App\Enums\ChallengeType;
use App\Jobs\UpdateUserLevel;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Services\Challenges\ChallengePlayService;
use App\Services\Challenges\DailyChallengeService;
use App\Services\LevelCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesOfficialTracks;
use Tests\TestCase;

class DailyChallengeTest extends TestCase
{
    use CreatesOfficialTracks, RefreshDatabase;

    public function test_everyone_gets_the_same_ten_official_excerpts_today(): void
    {
        $officialIds = $this->createOfficialTracks(50);
        $privateIds = $this->createOfficialTracks(20, isPublic: false);

        $first = app(DailyChallengeService::class)->today();
        $second = app(DailyChallengeService::class)->today();

        $this->assertTrue($first->is($second));
        $this->assertCount(10, $first->questions);

        foreach ($first->questions as $question) {
            $this->assertCount(4, $question['options']);
            $this->assertSame($question['track_id'], $question['options'][$question['answer']]['track_id']);
            $this->assertContains($question['track_id'], $officialIds);
            $this->assertNotContains($question['track_id'], $privateIds);
        }
    }

    public function test_question_payload_never_reveals_the_answer(): void
    {
        $this->createOfficialTracks(50);
        $user = User::factory()->create();
        $challenge = app(DailyChallengeService::class)->today();

        $response = $this->actingAs($user)->postJson(route('challenges.question', $challenge));

        $response->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('question.index', 0)
            ->assertJsonCount(4, 'question.options')
            ->assertJsonMissingPath('question.answer')
            ->assertJsonMissingPath('question.track_id')
            ->assertJsonMissingPath('question.options.0.track_id');
    }

    public function test_fast_correct_answers_score_more_and_build_a_combo(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->create();

        $this->freezeTime();
        $this->actingAs($user)->postJson(route('challenges.question', $challenge));
        $this->travel(2)->seconds();
        $first = $this->answer($challenge, 0, $challenge->questions[0]['answer']);

        $this->postJson(route('challenges.question', $challenge));
        $this->travel(2)->seconds();
        $second = $this->answer($challenge, 1, $challenge->questions[1]['answer']);

        $first->assertOk()->assertJsonPath('correct', true)->assertJsonPath('points', 190)->assertJsonPath('combo', 1);
        $second->assertJsonPath('points', 210)->assertJsonPath('combo', 2)->assertJsonPath('score', 400);
    }

    public function test_wrong_or_late_answers_score_nothing(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->create();

        $this->actingAs($user)->postJson(route('challenges.question', $challenge));
        $wrongChoice = ($challenge->questions[0]['answer'] + 1) % 4;
        $this->answer($challenge, 0, $wrongChoice)
            ->assertJsonPath('correct', false)
            ->assertJsonPath('points', 0)
            ->assertJsonPath('answer', $challenge->questions[0]['answer']);

        $this->postJson(route('challenges.question', $challenge));
        $this->travel(30)->seconds();
        $this->answer($challenge, 1, $challenge->questions[1]['answer'])
            ->assertJsonPath('correct', false)
            ->assertJsonPath('points', 0);
    }

    public function test_a_question_cannot_be_answered_twice_or_out_of_order(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->create();

        $this->actingAs($user)->postJson(route('challenges.question', $challenge));
        $this->answer($challenge, 0, $challenge->questions[0]['answer'])->assertOk();

        $this->answer($challenge, 0, $challenge->questions[0]['answer'])->assertUnprocessable();
        $this->answer($challenge, 1, $challenge->questions[1]['answer'])->assertUnprocessable();
    }

    public function test_reloading_keeps_the_question_clock_running(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->create();

        $this->freezeTime();
        $this->actingAs($user)->postJson(route('challenges.question', $challenge));
        $this->travel(8)->seconds();

        $this->postJson(route('challenges.question', $challenge))
            ->assertJsonPath('question.index', 0)
            ->assertJsonPath('question.remaining_ms', ChallengePlayService::QUESTION_MS - 8000);
    }

    public function test_finishing_awards_xp_once_and_the_challenge_cannot_be_replayed(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $challenge = Challenge::factory()->withQuestions(2)->create();

        $this->actingAs($user)->postJson(route('challenges.question', $challenge));
        $this->answer($challenge, 0, $challenge->questions[0]['answer']);
        $this->postJson(route('challenges.question', $challenge));
        $final = $this->answer($challenge, 1, $challenge->questions[1]['answer']);

        $final->assertJsonPath('finished', true)
            ->assertJsonPath('summary.rank', 1)
            ->assertJsonPath('summary.streak', 1)
            ->assertJsonCount(2, 'summary.results.questions');

        $attempt = ChallengeAttempt::query()->sole();
        $this->assertNotNull($attempt->finished_at);
        $this->assertSame(intdiv($attempt->score, 25) + 5, $attempt->xp_awarded);
        Queue::assertPushed(UpdateUserLevel::class);

        $this->postJson(route('challenges.question', $challenge))->assertJsonPath('finished', true);
        $this->answer($challenge, 1, 0)->assertUnprocessable();
    }

    public function test_a_past_daily_challenge_cannot_be_started(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->create(['play_date' => today()->subDay()]);

        $this->actingAs($user)->postJson(route('challenges.question', $challenge))->assertForbidden();
    }

    public function test_streak_counts_consecutive_days_up_to_yesterday(): void
    {
        $user = User::factory()->create();

        foreach ([1, 2, 3, 5] as $daysAgo) {
            $challenge = Challenge::factory()->create(['play_date' => today()->subDays($daysAgo)]);
            ChallengeAttempt::factory()->for($challenge)->for($user)->finished(500)->create();
        }

        $this->assertSame(3, app(DailyChallengeService::class)->streakFor($user));
    }

    public function test_daily_and_duel_xp_count_toward_the_level(): void
    {
        $user = User::factory()->create();
        ChallengeAttempt::factory()->for($user)->finished(1000)->create(['xp_awarded' => 80]);
        ChallengeAttempt::factory()
            ->for(Challenge::factory()->duel())
            ->for($user)
            ->finished(1000)
            ->create(['xp_awarded' => 30, 'outcome' => 'win']);

        (new LevelCalculator($user, 'score'))->update();

        $this->assertDatabaseHas('user_levels', ['user_id' => $user->id, 'total_xp' => 110]);
    }

    public function test_daily_page_shows_the_ready_state_then_the_results(): void
    {
        $this->createOfficialTracks(50);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('challenges.daily'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Challenges/Daily')
                ->where('state', 'ready')
                ->where('challenge.total', 10)
                ->where('summary', null));

        $challenge = Challenge::query()->where('type', ChallengeType::Daily)->sole();
        ChallengeAttempt::factory()->for($challenge)->for($user)->finished(1200, 7)->create();

        $this->get(route('challenges.daily'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('state', 'finished')
                ->where('summary.results.score', 1200)
                ->where('summary.rank', 1));
    }

    public function test_guests_and_visitors_see_the_hub_but_are_invited_to_register(): void
    {
        $this->createOfficialTracks(50);
        $guest = User::factory()->create(['is_guest' => true]);

        $this->get(route('challenges.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Challenges/Index')->where('canPlay', false)->where('duels', []));

        $this->actingAs($guest)->get(route('challenges.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canPlay', false)->where('daily.played', false));

        $this->get(route('challenges.daily'))->assertNotFound();
    }

    private function answer(Challenge $challenge, int $question, ?int $choice): TestResponse
    {
        return $this->postJson(route('challenges.answer', $challenge), ['question' => $question, 'choice' => $choice]);
    }
}
