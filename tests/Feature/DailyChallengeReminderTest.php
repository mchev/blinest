<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Notifications\DailyChallengeReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DailyChallengeReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_player_turns_the_reminder_on_in_their_language_and_off_again(): void
    {
        $player = User::factory()->create(['is_guest' => false]);

        $this->actingAs($player)
            ->withSession(['locale' => 'es'])
            ->post(route('challenges.daily.reminder.store'))
            ->assertRedirect();

        $this->assertSame('es', $player->fresh()->daily_reminder_locale);

        $this->actingAs($player)
            ->delete(route('challenges.daily.reminder.destroy'))
            ->assertRedirect();

        $this->assertNull($player->fresh()->daily_reminder_locale);
    }

    public function test_guests_cannot_turn_the_reminder_on(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->actingAs($guest)->post(route('challenges.daily.reminder.store'));

        $this->assertNull($guest->fresh()->daily_reminder_locale);
    }

    public function test_the_email_link_stops_the_reminder_only_when_signed(): void
    {
        $player = User::factory()->create(['daily_reminder_locale' => 'fr']);

        $this->get(route('challenges.daily.reminder.unsubscribe', ['user' => $player->id]))
            ->assertForbidden();

        $this->assertSame('fr', $player->fresh()->daily_reminder_locale);

        $this->get(URL::signedRoute('challenges.daily.reminder.unsubscribe', ['user' => $player->id]))
            ->assertRedirect(route('home'));

        $this->assertNull($player->fresh()->daily_reminder_locale);
    }

    public function test_reminders_go_only_to_players_who_asked_and_have_not_played_today(): void
    {
        Notification::fake();

        $today = Challenge::factory()->create();
        $waiting = User::factory()->create(['is_guest' => false, 'daily_reminder_locale' => 'fr']);
        $alreadyPlayed = User::factory()->create(['is_guest' => false, 'daily_reminder_locale' => 'fr']);
        $notAsked = User::factory()->create(['is_guest' => false]);

        ChallengeAttempt::factory()->finished(800)->create(['challenge_id' => $today->id, 'user_id' => $alreadyPlayed->id]);

        $this->artisan('challenges:send-daily-reminders')->assertSuccessful();

        Notification::assertSentTo($waiting, DailyChallengeReminder::class, fn (DailyChallengeReminder $reminder) => $reminder->locale === 'fr');
        Notification::assertNotSentTo([$alreadyPlayed, $notAsked], DailyChallengeReminder::class);
    }
}
