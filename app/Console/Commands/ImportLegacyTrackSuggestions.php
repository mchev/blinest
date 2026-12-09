<?php

namespace App\Console\Commands;

use App\Enums\TrackSuggestionSource;
use App\Jobs\ProcessTrackSuggestion;
use App\Models\Room;
use App\Models\User;
use App\Notifications\NewSuggestion;
use App\Services\TrackSuggestions\SuggestionTextParser;
use App\Services\TrackSuggestions\TrackSuggestionSubmissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ImportLegacyTrackSuggestions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'suggestions:import-legacy
        {--since= : Only import suggestions sent after this date (Y-m-d)}
        {--dry-run : Parse and count without writing anything}
        {--keep-notifications : Do not delete the imported or already handled notifications}';

    /**
     * @var string
     */
    protected $description = 'Import unhandled public-room suggestions sent before the moderation queue existed (NewSuggestion notifications nobody marked as read or done), then delete those public-room notifications';

    /**
     * Seconds between two matching jobs: background Deezer calls are capped (config track_suggestions.deezer) and a job makes up to two.
     */
    private const SECONDS_BETWEEN_JOBS = 2;

    public function handle(TrackSuggestionSubmissionService $submissions, SuggestionTextParser $parser): int
    {
        $since = $this->option('since') ? Carbon::parse($this->option('since'))->startOfDay() : null;
        $rooms = Room::query()->isPublic()->get()->keyBy('id');

        if ($rooms->isEmpty()) {
            $this->warn('No public room.');

            return self::SUCCESS;
        }

        $allMessages = $this->collectMessages($rooms->keys()->all(), $since);
        $messages = array_filter($allMessages, fn (array $message) => ! $message['handled']);
        $this->info(count($allMessages).' distinct suggestions found in public rooms, '.count($messages).' never marked as read or done.');

        if ($this->option('dry-run')) {
            $queries = array_sum(array_map(fn (array $message) => count($parser->parse($message['text'])->queries), $messages));
            $notifications = array_sum(array_map(fn (array $message) => count($message['notification_ids']), $allMessages));
            $this->info("Dry run: {$queries} track requests would be matched and {$notifications} public-room notifications deleted.");

            return self::SUCCESS;
        }

        $deleted = 0;

        foreach (array_diff_key($allMessages, $messages) as $handled) {
            $deleted += $this->deleteNotifications($handled['notification_ids']);
        }

        $users = User::query()
            ->whereIn('id', array_unique(array_filter(array_column($messages, 'user_id'))))
            ->get(['id'])
            ->keyBy('id');

        $pending = 0;
        $progress = $this->output->createProgressBar(count($messages));

        foreach ($messages as $key => $message) {
            $created = $submissions->submitText($rooms[$message['room_id']], $users->get($message['user_id']), $message['text'], [
                'source' => TrackSuggestionSource::Legacy,
                'created_at' => $message['created_at'],
                'legacy_key_prefix' => $key,
            ]);

            foreach ($created as $suggestion) {
                ProcessTrackSuggestion::dispatch($suggestion->id)->delay(now()->addSeconds($pending * self::SECONDS_BETWEEN_JOBS));
                $pending++;
            }

            // The suggestion now lives in the moderation queue: its notification copies are redundant.
            $deleted += $this->deleteNotifications($message['notification_ids']);
            $progress->advance();
        }

        $progress->finish();
        $this->newLine();
        $this->forgetCachedNotifications($this->moderatorIds($rooms->keys()->all()));
        $this->info("{$pending} track requests queued for matching (about ".ceil($pending * self::SECONDS_BETWEEN_JOBS / 3600).' h).');
        $this->info("{$deleted} public-room notifications deleted.");

        return self::SUCCESS;
    }

    /**
     * Each suggestion was copied to every moderator of the room: read them per moderator (indexed) and merge the copies.
     * A suggestion is handled once any copy has read_at ("done" marks every copy, the cross marks one).
     *
     * @param  list<int>  $roomIds
     * @return array<string, array{room_id: int, user_id: int|null, text: string, created_at: Carbon, handled: bool, notification_ids: list<string>}>
     */
    private function collectMessages(array $roomIds, ?Carbon $since): array
    {
        $publicRoomIds = array_flip($roomIds);
        $messages = [];

        foreach ($this->moderatorIds($roomIds) as $moderatorId) {
            DB::table('notifications')
                ->where('notifiable_type', (new User)->getMorphClass())
                ->where('notifiable_id', $moderatorId)
                ->where('type', NewSuggestion::class)
                ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
                ->select(['id', 'data', 'read_at', 'created_at'])
                ->lazyById(1000, 'id')
                ->each(function (object $notification) use (&$messages, $publicRoomIds) {
                    $data = json_decode($notification->data, true);
                    $roomId = (int) data_get($data, 'room.id');
                    $text = trim((string) data_get($data, 'message'));

                    if ($text === '' || ! isset($publicRoomIds[$roomId])) {
                        return;
                    }

                    $key = sha1($roomId.'|'.$text);
                    $createdAt = Carbon::parse($notification->created_at);

                    $messages[$key] ??= [
                        'room_id' => $roomId,
                        'user_id' => data_get($data, 'user.id') !== null ? (int) data_get($data, 'user.id') : null,
                        'text' => $text,
                        'created_at' => $createdAt,
                        'handled' => false,
                        'notification_ids' => [],
                    ];

                    $messages[$key]['notification_ids'][] = $notification->id;

                    $messages[$key]['handled'] = $messages[$key]['handled'] || $notification->read_at !== null;

                    if ($createdAt->lt($messages[$key]['created_at'])) {
                        $messages[$key]['created_at'] = $createdAt;
                    }
                });
        }

        return $messages;
    }

    /**
     * The notification bell reads a list cached forever: rows deleted here would otherwise stay displayed.
     * Done for every moderator, so running the command again also repairs a stale list.
     *
     * @param  list<int>  $moderatorIds
     */
    private function forgetCachedNotifications(array $moderatorIds): void
    {
        foreach ($moderatorIds as $moderatorId) {
            Cache::forget($moderatorId.'_unread_notifications');
        }
    }

    /**
     * @param  list<string>  $notificationIds
     */
    private function deleteNotifications(array $notificationIds): int
    {
        if ($this->option('keep-notifications')) {
            return 0;
        }

        $deleted = 0;

        foreach (array_chunk($notificationIds, 500) as $chunk) {
            $deleted += DB::table('notifications')->whereIn('id', $chunk)->delete();
        }

        return $deleted;
    }

    /**
     * @param  list<int>  $roomIds
     * @return list<int>
     */
    private function moderatorIds(array $roomIds): array
    {
        return DB::table('moderables')
            ->where('moderable_type', (new Room)->getMorphClass())
            ->whereIn('moderable_id', $roomIds)
            ->pluck('user_id')
            ->merge(User::query()->where('is_administrator', true)->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
