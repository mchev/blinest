<?php

namespace App\Http\Controllers;

use App\Events\MessageDeleted;
use App\Events\MessageReported;
use App\Events\NewMessage;
use App\Http\Requests\StoreRoomMessageRequest;
use App\Models\Message;
use App\Models\Room;
use App\Services\Chat\ChatMentionResolver;
use App\Services\Chat\ChatMessagePresenter;
use App\Services\Chat\ChatModerationService;
use App\Services\Rooms\RoomParticipationService;
use App\Support\ClientIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class RoomMessageController extends Controller
{
    public function __construct(
        private ChatModerationService $chatModeration,
        private ChatMessagePresenter $presenter,
        private ChatMentionResolver $mentions,
        private RoomParticipationService $participation,
    ) {}

    /**
     * Latest messages of the room, used by the chat to resynchronise after a lost WebSocket connection.
     */
    public function index(Room $room): JsonResponse
    {
        $this->ensureCanAccessChat($room);

        return response()->json([
            'messages' => $this->presenter->latestForRoom($room),
        ]);
    }

    public function store(StoreRoomMessageRequest $request, Room $room): JsonResponse
    {
        $user = $request->user();

        abort_if($user->isBanned(), Response::HTTP_FORBIDDEN, __('Chat banned'));
        $this->ensureCanAccessChat($room);

        if (! $room->is_chat_active) {
            throw ValidationException::withMessages(['body' => __('Chat disabled in this room')]);
        }

        $body = $request->string('body')->toString();

        $this->chatModeration->assertCanSend($user, $room, $body);

        $filteredBody = $this->chatModeration->filterBody($body);

        $message = $room->messages()->create([
            'user_id' => $user->id,
            'user_ip' => ClientIp::from($request),
            'reply_to_id' => $this->replyTargetId($room, $request->integer('reply_to_id')),
            'body' => $filteredBody,
            'mentions' => $this->mentions->resolve($filteredBody, $request->mentionedUserIds(), $user) ?: null,
        ]);

        $this->chatModeration->recordSentMessage($user, $room, $body);

        broadcast(new NewMessage($message));

        return response()->json([
            'message' => $this->presenter->presentOne($message),
        ], Response::HTTP_CREATED);
    }

    public function report(Request $request, Room $room, Message $message): JsonResponse
    {
        $user = $request->user();

        abort_if($user->isGuest() || $message->user_id === $user->id, Response::HTTP_FORBIDDEN);

        $user->downVote($message);
        broadcast(new MessageReported($message));

        $deleted = $message->totalDownvotes() < -2;

        if ($deleted) {
            broadcast(new MessageDeleted($message));
            $message->delete();
        }

        return response()->json(['deleted' => $deleted]);
    }

    public function destroy(Message $message): Response
    {
        $user = Auth::user();
        $room = Room::find($message->messagable_id);

        abort_unless(
            ($room && $user->isRoomModerator($room)) || $user->isPublicModerator() || $user->isAdministrator(),
            Response::HTTP_FORBIDDEN,
        );

        broadcast(new MessageDeleted($message));
        $message->delete();

        return response()->noContent();
    }

    public function restore($id)
    {
        if (Auth::user()->isPublicModerator() || Auth::user()->isAdministrator()) {
            Message::withTrashed()->findOrFail($id)->restore();

            return redirect()->back()->with('success', __('Message restored'));
        }

        abort(403);
    }

    /**
     * A reply to a message that vanished in the meantime is still sent, as a plain message.
     */
    private function replyTargetId(Room $room, int $replyToId): ?int
    {
        if ($replyToId <= 0) {
            return null;
        }

        return $room->messages()->whereKey($replyToId)->exists() ? $replyToId : null;
    }

    private function ensureCanAccessChat(Room $room): void
    {
        abort_if(
            $room->password && ! $this->participation->hasAccess($room),
            Response::HTTP_FORBIDDEN,
        );
    }
}
