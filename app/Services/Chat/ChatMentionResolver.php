<?php

namespace App\Services\Chat;

use App\Models\User;
use Illuminate\Support\Str;

class ChatMentionResolver
{
    /**
     * Keep only the users the author picked whose "@name" is still in the message.
     *
     * @param  list<int>  $candidateUserIds
     * @return list<array{id: int, name: string}>
     */
    public function resolve(string $body, array $candidateUserIds, User $author): array
    {
        $candidateUserIds = array_values(array_diff($candidateUserIds, [$author->id]));

        if ($candidateUserIds === [] || ! str_contains($body, '@')) {
            return [];
        }

        return User::query()
            ->whereIn('id', $candidateUserIds)
            ->get(['id', 'name'])
            ->filter(fn (User $user): bool => Str::contains($body, '@'.$user->name, ignoreCase: true))
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->values()
            ->all();
    }
}
