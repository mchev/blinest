<?php

namespace App\Console\Commands;

use App\Models\Round;
use Illuminate\Console\Command;

class RecoverStalledRounds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rounds:recover-stalled';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restart the rounds frozen by a lost game loop job';

    public function handle(): int
    {
        $recovered = 0;

        Round::query()
            ->where('is_playing', true)
            ->whereNull('finished_at')
            ->whereNotNull('current_track_started_at')
            ->where('current_track_started_at', '<', now()->subSeconds(Round::STALL_GRACE_SECONDS))
            ->with('room')
            ->each(function (Round $round) use (&$recovered): void {
                $recovered += (int) $round->recoverIfStalled();
            });

        $this->info("{$recovered} stalled round(s) recovered.");

        return self::SUCCESS;
    }
}
