<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageReactionUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageReactionRequest;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Services\Chat\MessageReactionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;

class MessageReactionController extends Controller
{
    public function __construct(private MessageReactionService $reactions) {}

    /**
     * Toggle the given emoji for the current user. Each emoji is independent, so a user may leave several reactions.
     */
    public function store(StoreMessageReactionRequest $request, Message $message): JsonResponse
    {
        $attributes = [
            'message_id' => $message->id,
            'user_id' => $request->user()->id,
            'emoji' => $request->string('emoji')->toString(),
        ];

        $removed = MessageReaction::query()->where($attributes)->delete() > 0;

        if (! $removed) {
            try {
                MessageReaction::query()->create($attributes);
            } catch (UniqueConstraintViolationException) {
                // A concurrent request already added it: the end state is the one asked for.
            }
        }

        $message->unsetRelation('reactions');
        $reactions = $this->reactions->groupedReactions($message);

        broadcast(new MessageReactionUpdated($message, $reactions));

        return response()->json([
            'added' => ! $removed,
            'removed' => $removed,
            'reactions' => $reactions,
        ]);
    }
}
