<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NewSuggestion;
use App\Notifications\TrackSuggestionAccepted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneSuggestionNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_only_read_suggestion_notifications(): void
    {
        $user = User::factory()->create();
        $readSuggestion = $this->notification($user, NewSuggestion::class, read: true);
        $unreadSuggestion = $this->notification($user, NewSuggestion::class, read: false);
        $readOtherType = $this->notification($user, TrackSuggestionAccepted::class, read: true);

        $this->artisan('notifications:prune-suggestions --dry-run')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 3);

        $this->artisan('notifications:prune-suggestions')->assertSuccessful();

        $this->assertDatabaseMissing('notifications', ['id' => $readSuggestion]);
        $this->assertDatabaseHas('notifications', ['id' => $unreadSuggestion]);
        $this->assertDatabaseHas('notifications', ['id' => $readOtherType]);
    }

    private function notification(User $user, string $type, bool $read): string
    {
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => $type,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['message' => 'Louane - Secret']),
            'read_at' => $read ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
