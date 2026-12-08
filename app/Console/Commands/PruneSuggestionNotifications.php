<?php

namespace App\Console\Commands;

use App\Notifications\NewSuggestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneSuggestionNotifications extends Command
{
    private const CHUNK_SIZE = 1000;

    protected $signature = 'notifications:prune-suggestions
        {--dry-run : Count the notifications without deleting them}';

    protected $description = 'Delete suggestion notifications that moderators already read or marked as done';

    public function handle(): int
    {
        $query = DB::table('notifications')
            ->where('type', NewSuggestion::class)
            ->whereNotNull('read_at');

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$query->count()} read suggestion notifications would be deleted.");

            return self::SUCCESS;
        }

        $deleted = 0;

        // Small id batches keep each DELETE short so the table is never locked for long.
        $query->select('id')->chunkById(self::CHUNK_SIZE, function ($notifications) use (&$deleted): void {
            $deleted += DB::table('notifications')->whereIn('id', $notifications->pluck('id'))->delete();
        });

        $this->info("{$deleted} read suggestion notifications deleted.");

        return self::SUCCESS;
    }
}
