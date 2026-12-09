<?php

namespace App\Services\TrackSuggestions;

use App\Enums\TrackSuggestionSource;
use App\Models\Playlist;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Notifications\TrackSuggestionToReview;
use App\Services\Playlists\PlaylistSuggestionsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Keeps the notification bell of playlist moderators in step with the suggestions waiting for them.
 */
class SuggestionReviewNotifier
{
    /**
     * Tells the playlist moderators a suggestion needs them. Old imported suggestions stay in the queue only.
     */
    public function notify(TrackSuggestion $suggestion): void
    {
        if ($suggestion->source === TrackSuggestionSource::Legacy || ! $suggestion->status->isOpen()) {
            return;
        }

        $suggestion->loadMissing(['room', 'user:id,name']);
        $playlistsByUser = $this->playlistsByModerator($suggestion);

        if ($playlistsByUser === []) {
            return;
        }

        $moderators = User::query()->whereKey(array_keys($playlistsByUser))->get(['id']);
        Notification::send($moderators, new TrackSuggestionToReview($suggestion, $playlistsByUser));
        $this->refreshBells($moderators->modelKeys());
    }

    /**
     * Removes the request from every bell once someone (or the automatic processing) handled the suggestion.
     */
    public function withdraw(TrackSuggestion $suggestion): void
    {
        $suggestion->loadMissing('room');
        $moderatorIds = array_keys($this->playlistsByModerator($suggestion, allRoomPlaylists: true));

        if ($moderatorIds === []) {
            return;
        }

        $deleted = DB::table('notifications')
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('notifiable_id', $moderatorIds)
            ->where('type', TrackSuggestionToReview::class)
            ->where('data->suggestion_id', $suggestion->id)
            ->delete();

        if ($deleted > 0) {
            $this->refreshBells($moderatorIds);
        }
    }

    /**
     * Moderators (owner included) of the playlist the suggestion goes to, or of every playlist of the room while
     * none is chosen, each with the first of their playlists concerned.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function playlistsByModerator(TrackSuggestion $suggestion, bool $allRoomPlaylists = false): array
    {
        $room = $suggestion->room;

        if ($room === null) {
            return [];
        }

        /** @var Collection<int, Playlist> $playlists */
        $playlists = $suggestion->playlist_id !== null && ! $allRoomPlaylists
            ? Playlist::query()->whereKey($suggestion->playlist_id)->with('moderators')->get(['id', 'name', 'user_id'])
            : $room->playlists()->with('moderators')->orderBy('playlists.id')->get(['playlists.id', 'playlists.name', 'playlists.user_id']);

        $byUser = [];

        foreach ($playlists as $playlist) {
            foreach ($playlist->moderators->modelKeys() as $userId) {
                $byUser[(int) $userId] ??= ['id' => $playlist->id, 'name' => $playlist->name];
            }

            $byUser[(int) $playlist->user_id] ??= ['id' => $playlist->id, 'name' => $playlist->name];
        }

        return $byUser;
    }

    /**
     * @param  list<int>  $userIds
     */
    private function refreshBells(array $userIds): void
    {
        $counts = app(PlaylistSuggestionsService::class);

        foreach (User::query()->whereKey($userIds)->get(['id']) as $user) {
            Cache::forget($user->id.'_unread_notifications');
            $counts->forgetActionableCount($user);
        }
    }
}
