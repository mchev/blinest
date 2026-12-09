<?php

namespace App\Notifications;

use App\Enums\TrackSuggestionKind;
use App\Models\TrackSuggestion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Asks a playlist moderator to handle a player suggestion. Deleted for everyone once the suggestion is handled.
 */
class TrackSuggestionToReview extends Notification
{
    use Queueable;

    /**
     * @param  array<int, array{id: int, name: string}>  $playlistsByUser  The playlist each recipient handles the suggestion in
     */
    public function __construct(public TrackSuggestion $suggestion, public array $playlistsByUser) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage(['data' => $this->toArray($notifiable)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $suggestion = $this->suggestion;

        return [
            'suggestion_id' => $suggestion->id,
            'kind' => $suggestion->kind->value,
            'status' => $suggestion->status->value,
            'playlist' => $this->playlistsByUser[$notifiable->getKey()] ?? null,
            'room' => ['id' => $suggestion->room->id, 'name' => $suggestion->room->name],
            'user' => $suggestion->user ? ['id' => $suggestion->user->id, 'name' => $suggestion->user->name] : null,
            'query' => $suggestion->query,
            'body' => $suggestion->kind === TrackSuggestionKind::Message ? Str::limit((string) $suggestion->body, 300) : null,
            'track' => [
                'artist' => $suggestion->artist_name,
                'title' => $suggestion->track_name,
                'artwork_url' => $suggestion->artwork_url,
            ],
            'can_accept' => $suggestion->provider_id !== null,
            'checks' => $suggestion->checks ?? [],
            'created_at' => now()->format('d/m/Y H:i'),
        ];
    }
}
