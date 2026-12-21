<?php

namespace App\Console\Commands;

use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Notifications\DailyChallengeReminder;
use App\Services\Challenges\DailyChallengeService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class SendDailyChallengeReminders extends Command
{
    /**
     * @var string
     */
    protected $signature = 'challenges:send-daily-reminders';

    /**
     * @var string
     */
    protected $description = 'Email the players who asked for it when they have not played today\'s daily challenge yet';

    public function handle(DailyChallengeService $dailyChallenges): int
    {
        $today = $dailyChallenges->today();
        $sent = 0;

        User::query()
            ->whereNotNull('daily_reminder_locale')
            ->whereNotNull('email')
            ->where('is_guest', false)
            ->notBanned()
            ->whereNotIn('id', ChallengeAttempt::query()
                ->select('user_id')
                ->where('challenge_id', $today->id)
                ->whereNotNull('finished_at'))
            ->chunkById(200, function (Collection $users) use ($dailyChallenges, &$sent): void {
                foreach ($users as $user) {
                    $user->notify(
                        (new DailyChallengeReminder($dailyChallenges->streakFor($user)))->locale($user->daily_reminder_locale),
                    );
                    $sent++;
                }
            });

        $this->info("Daily challenge reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
