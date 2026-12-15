<?php

namespace App\Jobs;

use App\Events\RoomPublicState;
use App\Events\RoundFinished;
use App\Events\RoundStarted;
use App\Models\Room;
use App\Models\User;
use App\Services\Rooms\RoundTrackPicker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class StartRound implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds after which the job's unique lock will be released.
     *
     * @var int
     */
    public $uniqueFor = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(protected Room $room, protected ?User $user = null)
    {
        //
    }

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return $this->room->id;
    }

    /**
     * Execute the job.
     */
    public function handle(RoundTrackPicker $trackPicker): void
    {
        try {
            // Refresh room to get latest state
            $this->room->refresh();

            // Check if there's already an active round for this room
            $activeRound = $this->room->currentRound()->first();
            if ($activeRound && $activeRound->is_playing) {
                // Check if the round has tracks - if not, it might be a newly created round that needs setup
                // (e.g., from manual start in RoomController::start())
                if (empty($activeRound->tracks)) {
                    // Round exists but has no tracks - set it up
                    $round = $activeRound;
                    $round->update([
                        'tracks' => $trackPicker->pick($this->room),
                        'current' => 0, // Reset to 0 to start from first track
                    ]);
                } else {
                    // Round already has tracks and is playing - don't create a new one
                    Log::info('Round already active for room', [
                        'room_id' => $this->room->id,
                        'round_id' => $activeRound->id,
                    ]);

                    return;
                }
            } else {
                // Create a new round
                $round = $this->room->rounds()->create([
                    'user_id' => $this->user ? $this->user->id : null,
                    'is_playing' => true,
                    'tracks' => $trackPicker->pick($this->room),
                    'has_player_levels' => $this->room->has_player_levels,
                    'player_level_answer_types' => $this->room->player_level_answer_types,
                ]);

                // Invalidate rounds count cache
                Cache::forget("room_{$this->room->id}_rounds_count");
            }

            if (! empty($round->tracks)) {
                $this->room->update([
                    'is_playing' => true,
                ]);

                broadcast(new RoundStarted($round));
                broadcast(new RoomPublicState($this->room));

                // Play the first track
                $round->playNextTrack();
            } else {
                $round->update([
                    'is_playing' => false,
                    'finished_at' => now(),
                ]);
                $round->room->update([
                    'is_playing' => false,
                ]);
                broadcast(new RoundFinished($round));
                broadcast(new RoomPublicState($this->room));
                Log::error('No tracks available for the room. Round aborted.');
            }
        } catch (\Exception $e) {
            // Handle any other exceptions that may occur during the round start process
            Log::error('Error starting round: '.$e->getMessage());
        }
    }
}
