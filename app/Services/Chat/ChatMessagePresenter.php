<?php

namespace App\Services\Chat;

use App\Models\Message;
use App\Models\Room;
use App\Models\User;
use App\Services\Donations\DonorPerkService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;

/**
 * Builds the single payload shape the chat UI consumes, for the room page, the broadcast events and the sync endpoint.
 */
class ChatMessagePresenter
{
    public const ROOM_HISTORY_LIMIT = 50;

    private const REPLY_EXCERPT_LENGTH = 140;

    public function __construct(
        private DonorPerkService $donorPerks,
        private MessageReactionService $reactions,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function latestForRoom(Room $room): array
    {
        $messages = $room->messages()
            ->withTotalDownvotes()
            ->where('created_at', '>=', now()->subHours(2)->startOfDay())
            ->latest('id')
            ->limit(self::ROOM_HISTORY_LIMIT)
            ->get();

        return $this->present($messages);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function presentOne(Message $message): ?array
    {
        return $this->present([$message])[0] ?? null;
    }

    /**
     * @param  iterable<Message>  $messages
     * @return list<array<string, mixed>>
     */
    public function present(iterable $messages): array
    {
        $collection = (new EloquentCollection(collect($messages)->all()))
            ->filter(fn (Message $message): bool => $message->user !== null)
            ->values();

        if ($collection->isEmpty()) {
            return [];
        }

        $collection->loadMissing(['reactions.user', 'replyTo']);

        $perkMap = $this->donorPerks->perkMapForUserIds(
            $collection->pluck('user.id')->unique()->values()->all(),
        );

        return $collection
            ->map(fn (Message $message): array => $this->payload($message, $perkMap))
            ->all();
    }

    /**
     * @param  array<int, list<string>>  $perkMap
     * @return array<string, mixed>
     */
    private function payload(Message $message, array $perkMap): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
            'time' => $message->time,
            'reports' => $message->wasRecentlyCreated ? 0 : $message->reports,
            'user' => $this->userPayload($message->user, $perkMap),
            'reply_to' => $this->replyPayload($message),
            'mentions' => $this->mentionsPayload($message),
            'reactions' => $this->reactions->groupedReactions($message),
        ];
    }

    /**
     * @param  array<int, list<string>>  $perkMap
     * @return array<string, mixed>
     */
    private function userPayload(User $user, array $perkMap): array
    {
        return $this->donorPerks->enrichUserPayloadWithMap([
            'id' => $user->id,
            'name' => $user->name,
            'photo' => $user->photo,
            'team_id' => $user->team_id,
            'team' => $user->team ? ['id' => $user->team->id, 'name' => $user->team->name] : null,
        ], $user->id, $perkMap);
    }

    /**
     * @return array{id: int, deleted: bool, body?: string, user?: array{id: int, name: string}}|null
     */
    private function replyPayload(Message $message): ?array
    {
        if ($message->reply_to_id === null) {
            return null;
        }

        $original = $message->replyTo;

        if ($original === null || $original->user === null) {
            return ['id' => $message->reply_to_id, 'deleted' => true];
        }

        return [
            'id' => $original->id,
            'deleted' => false,
            'body' => Str::limit($original->body, self::REPLY_EXCERPT_LENGTH),
            'user' => ['id' => $original->user->id, 'name' => $original->user->name],
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function mentionsPayload(Message $message): array
    {
        return collect($message->mentions ?? [])
            ->filter(fn ($mention): bool => is_array($mention) && isset($mention['id'], $mention['name']))
            ->map(fn (array $mention): array => ['id' => (int) $mention['id'], 'name' => (string) $mention['name']])
            ->values()
            ->all();
    }
}
