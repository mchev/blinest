<?php

namespace App\Notifications;

use App\Enums\TrackSuggestionStatus;
use App\Models\TrackSuggestion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a player that a song they suggested will not be added: rejected, or already in the playlist.
 */
class TrackSuggestionDeclined extends Notification
{
    use Queueable;

    /**
     * @param  TrackSuggestionStatus|null  $outcome  What to tell the player when it differs from the status of the suggestion
     */
    public function __construct(public TrackSuggestion $suggestion, public ?TrackSuggestionStatus $outcome = null) {}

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
     * @return array{room: array{id: int, name: string, slug: string}, track: array{artist: string|null, title: string|null, artwork_url: string|null}, query: string|null, reason: string, rejection_reason: string|null, created_at: string}
     */
    public function toArray(object $notifiable): array
    {
        $room = $this->suggestion->room;
        $outcome = $this->outcome ?? $this->suggestion->status;

        return [
            'room' => [
                'id' => $room->id,
                'name' => $room->name,
                'slug' => $room->slug,
            ],
            'track' => [
                'artist' => $this->suggestion->artist_name,
                'title' => $this->suggestion->track_name,
                'artwork_url' => $this->suggestion->artwork_url,
            ],
            'query' => $this->suggestion->query,
            'reason' => $outcome->value,
            'rejection_reason' => $outcome === TrackSuggestionStatus::Rejected ? $this->suggestion->rejection_reason?->value : null,
            'created_at' => now()->format('d/m/Y H:i'),
        ];
    }
}
