<?php

namespace App\Services\Chat;

use App\Models\Message;

class MessageReactionService
{
    /**
     * @return list<array{emoji: string, count: int, users: list<array{id: int, name: string}>}>
     */
    public function groupedReactions(Message $message): array
    {
        $message->loadMissing('reactions.user');

        return $message->reactions
            ->filter(fn ($reaction) => $reaction->user !== null)
            ->groupBy('emoji')
            ->map(function ($group) {
                return [
                    'emoji' => $group[0]->emoji,
                    'count' => $group->count(),
                    'users' => $group->map(fn ($reaction) => [
                        'id' => $reaction->user->id,
                        'name' => $reaction->user->name,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
