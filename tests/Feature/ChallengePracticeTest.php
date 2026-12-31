<?php

namespace Tests\Feature;

use App\Jobs\UpdateUserLevel;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Services\Challenges\DailyChallengeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChallengePracticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_practice_run_leaves_the_ranking_streak_and_xp_untouched(): void
    {
        Queue::fake();
        $challenge = Challenge::factory()->withQuestions(2)->create();
        $user = User::factory()->create();
        $rival = User::factory()->create();
        $attempt = ChallengeAttempt::factory()->for($challenge)->for($user)->finished(150, 1)->create(['xp_awarded' => 11]);
        ChallengeAttempt::factory()->for($challenge)->for($rival)->finished(300, 2)->create();

        $this->freezeTime();
        $this->actingAs($user)->postJson(route('challenges.practice.question', $challenge), ['restart' => true])
            ->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('question.index', 0)
            ->assertJsonMissingPath('question.answer');
        $this->travel(2)->seconds();
        $this->practiceAnswer($challenge, 0, $challenge->questions[0]['answer'])
            ->assertJsonPath('correct', true)
            ->assertJsonPath('points', 190);
        $this->postJson(route('challenges.practice.question', $challenge))->assertJsonPath('question.index', 1);
        $this->travel(2)->seconds();
        $final = $this->practiceAnswer($challenge, 1, $challenge->questions[1]['answer']);

        $final->assertOk()
            ->assertJsonPath('finished', true)
            ->assertJsonPath('summary.practice', true)
            ->assertJsonPath('summary.results.score', 400)
            ->assertJsonPath('summary.results.correct_count', 2)
            ->assertJsonPath('summary.results.xp', 0)
            ->assertJsonMissingPath('summary.rank');

        $attempt->refresh();
        $this->assertSame(2, ChallengeAttempt::query()->count());
        $this->assertSame(150, $attempt->score);
        $this->assertSame(1, $attempt->correct_count);
        $this->assertSame(11, $attempt->xp_awarded);

        $dailyChallenges = app(DailyChallengeService::class);
        $this->assertSame(['rank' => 2, 'players' => 2], $dailyChallenges->rankOf($attempt));
        $this->assertSame([$rival->id, $user->id], $dailyChallenges->leaderboard($challenge)->pluck('user_id')->all());
        $this->assertSame([300, 150], $dailyChallenges->leaderboard($challenge)->pluck('score')->all());
        $this->assertSame(1, $dailyChallenges->streakFor($user));
        Queue::assertNotPushed(UpdateUserLevel::class);
    }

    public function test_todays_daily_cannot_be_practiced_before_it_is_finished(): void
    {
        $challenge = Challenge::factory()->create();
        $user = User::factory()->create();
        ChallengeAttempt::factory()->for($challenge)->for($user)->create();

        $this->actingAs($user)->postJson(route('challenges.practice.question', $challenge), ['restart' => true])
            ->assertForbidden()
            ->assertJsonPath('message', __('Finish the challenge before replaying it for fun.'));
    }

    public function test_a_past_daily_can_be_practiced_without_creating_an_attempt(): void
    {
        $challenge = Challenge::factory()->create(['play_date' => today()->subDays(3)]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('challenges.practice.question', $challenge), ['restart' => true])
            ->assertOk()
            ->assertJsonPath('finished', false);
        $this->practiceAnswer($challenge, 0, 1)->assertOk()->assertJsonPath('correct', false);

        $this->assertDatabaseCount('challenge_attempts', 0);
    }

    public function test_duels_cannot_be_practiced(): void
    {
        $user = User::factory()->create();
        $challenge = Challenge::factory()->duel($user)->create();

        $this->actingAs($user)->postJson(route('challenges.practice.question', $challenge))->assertForbidden();
    }

    public function test_a_practice_question_cannot_be_answered_twice_and_a_restart_starts_over(): void
    {
        $challenge = Challenge::factory()->withQuestions(3)->create();
        $user = User::factory()->create();
        ChallengeAttempt::factory()->for($challenge)->for($user)->finished(500)->create();

        $this->actingAs($user)->postJson(route('challenges.practice.question', $challenge), ['restart' => true]);
        $this->practiceAnswer($challenge, 0, 0)->assertOk();
        $this->practiceAnswer($challenge, 0, 0)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['question' => __('This question has already been answered.')]);

        $this->postJson(route('challenges.practice.question', $challenge))->assertJsonPath('question.index', 1);
        $this->postJson(route('challenges.practice.question', $challenge), ['restart' => true])->assertJsonPath('question.index', 0);
    }

    private function practiceAnswer(Challenge $challenge, int $question, ?int $choice): TestResponse
    {
        return $this->postJson(route('challenges.practice.answer', $challenge), ['question' => $question, 'choice' => $choice]);
    }
}
