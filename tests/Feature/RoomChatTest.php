<?php

namespace Tests\Feature;

use App\Events\MessageReactionUpdated;
use App\Events\NewMessage;
use App\Models\Category;
use App\Models\Message;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RoomChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_reply_is_stored_and_returned_with_a_quote_of_the_original(): void
    {
        $room = $this->createRoom();
        $author = User::factory()->create(['name' => 'Alice']);
        $original = $this->createMessage($room, $author, 'Who sings this one?');
        $replier = User::factory()->create();

        $response = $this->actingAs($replier)->postJson($this->storeUrl($room), [
            'body' => 'Daft Punk!',
            'reply_to_id' => $original->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('message.body', 'Daft Punk!')
            ->assertJsonPath('message.reply_to.id', $original->id)
            ->assertJsonPath('message.reply_to.deleted', false)
            ->assertJsonPath('message.reply_to.body', 'Who sings this one?')
            ->assertJsonPath('message.reply_to.user.name', 'Alice');
        $this->assertDatabaseHas('messages', ['body' => 'Daft Punk!', 'reply_to_id' => $original->id]);
    }

    public function test_reply_to_a_message_of_another_room_is_sent_as_a_plain_message(): void
    {
        $room = $this->createRoom();
        $otherRoomMessage = $this->createMessage($this->createRoom(), User::factory()->create(), 'Elsewhere');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson($this->storeUrl($room), [
            'body' => 'Hello',
            'reply_to_id' => $otherRoomMessage->id,
        ]);

        $response->assertCreated()->assertJsonPath('message.reply_to', null);
        $this->assertDatabaseHas('messages', ['body' => 'Hello', 'reply_to_id' => null]);
    }

    public function test_reply_to_a_deleted_message_is_marked_as_deleted_in_the_history(): void
    {
        $room = $this->createRoom();
        $user = User::factory()->create();
        $original = $this->createMessage($room, $user, 'Soon gone');
        $reply = $this->createMessage($room, $user, 'Reply', ['reply_to_id' => $original->id]);
        $original->delete();

        $response = $this->actingAs($user)->getJson(route('rooms.messages.index', $room->id));

        $response->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $reply->id)
            ->assertJsonPath('messages.0.reply_to', ['id' => $original->id, 'deleted' => true]);
    }

    public function test_only_picked_users_whose_name_is_in_the_message_are_mentioned(): void
    {
        $room = $this->createRoom();
        $author = User::factory()->create(['name' => 'Author']);
        $mentioned = User::factory()->create(['name' => 'Jean Michel']);
        $pickedThenErased = User::factory()->create(['name' => 'Erased']);

        $response = $this->actingAs($author)->postJson($this->storeUrl($room), [
            'body' => 'Bravo @jean michel et @Author',
            'mentions' => [$mentioned->id, $pickedThenErased->id, $author->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('message.mentions', [['id' => $mentioned->id, 'name' => 'Jean Michel']]);
        $this->assertSame(
            [['id' => $mentioned->id, 'name' => 'Jean Michel']],
            Message::query()->sole()->mentions,
        );
    }

    public function test_message_is_rejected_when_the_room_chat_is_disabled(): void
    {
        $room = $this->createRoom(['is_chat_active' => false]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson($this->storeUrl($room), ['body' => 'Hello']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['body' => __('Chat disabled in this room')]);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_message_is_rejected_when_it_is_too_long(): void
    {
        $room = $this->createRoom();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson($this->storeUrl($room), ['body' => str_repeat('a', 256)]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['body']);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_password_room_chat_requires_room_access(): void
    {
        $room = $this->createRoom(['password' => 'secret']);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson($this->storeUrl($room), ['body' => 'Hello'])->assertForbidden();
        $this->actingAs($user)->getJson(route('rooms.messages.index', $room->id))->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_password_room_chat_is_available_once_the_room_was_unlocked(): void
    {
        $room = $this->createRoom(['password' => 'secret']);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(["rooms.{$room->id}.users.{$user->id}.can_play" => true])
            ->postJson($this->storeUrl($room), ['body' => 'Hello']);

        $response->assertCreated();
        $this->assertDatabaseHas('messages', ['body' => 'Hello', 'user_id' => $user->id]);
    }

    public function test_history_lists_the_latest_messages_newest_first(): void
    {
        $room = $this->createRoom();
        $user = User::factory()->create();
        $older = $this->createMessage($room, $user, 'First');
        $newer = $this->createMessage($room, $user, 'Second');
        $this->createMessage($this->createRoom(), $user, 'Other room');

        $response = $this->actingAs($user)->getJson(route('rooms.messages.index', $room->id));

        $response->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.id', $newer->id)
            ->assertJsonPath('messages.1.id', $older->id);
    }

    public function test_new_message_is_broadcast_on_the_room_chat_presence_channel(): void
    {
        Event::fake([NewMessage::class]);
        $room = $this->createRoom();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson($this->storeUrl($room), ['body' => 'Hello'])->assertCreated();

        Event::assertDispatched(NewMessage::class, function (NewMessage $event) use ($room): bool {
            return $event->broadcastOn()->name === "presence-chat-room.{$room->id}"
                && $event->broadcastWith()['message']['body'] === 'Hello';
        });
    }

    public function test_user_cannot_report_their_own_message(): void
    {
        $room = $this->createRoom();
        $user = User::factory()->create();
        $message = $this->createMessage($room, $user, 'Mine');

        $response = $this->actingAs($user)->postJson(route('rooms.message.report', [$room->id, $message->id]));

        $response->assertForbidden();
        $this->assertSame(0, (int) $message->totalDownvotes());
    }

    public function test_reacting_twice_with_the_same_emoji_removes_the_reaction(): void
    {
        Event::fake([MessageReactionUpdated::class]);
        $room = $this->createRoom();
        $user = User::factory()->create(['is_guest' => false]);
        $message = $this->createMessage($room, User::factory()->create(), 'Nice');

        $this->actingAs($user)->postJson("/api/messages/{$message->id}/reactions", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('reactions.0.users.0.id', $user->id);
        $response = $this->actingAs($user)->postJson("/api/messages/{$message->id}/reactions", ['emoji' => '👍']);

        $response->assertOk()
            ->assertJson(['removed' => true])
            ->assertJsonPath('reactions', []);
        $this->assertDatabaseCount('message_reactions', 0);
        Event::assertDispatchedTimes(MessageReactionUpdated::class, 2);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRoom(array $attributes = []): Room
    {
        $owner = User::factory()->create();
        $category = Category::factory()->create();

        return Room::factory()->create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'is_chat_active' => true,
            'deleted_at' => null,
            'password' => null,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMessage(Room $room, User $user, string $body, array $attributes = []): Message
    {
        return $room->messages()->create([
            'user_id' => $user->id,
            'user_ip' => '127.0.0.1',
            'body' => $body,
            ...$attributes,
        ]);
    }

    private function storeUrl(Room $room): string
    {
        return route('rooms.message.store', $room->id);
    }
}
