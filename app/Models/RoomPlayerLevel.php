<?php

namespace App\Models;

use App\Enums\PlayerLevel;
use Database\Factories\RoomPlayerLevelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The level a player chose for one room with player levels.
 */
class RoomPlayerLevel extends Model
{
    /** @use HasFactory<RoomPlayerLevelFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'room_id',
        'player_level',
    ];

    protected function casts(): array
    {
        return [
            'player_level' => PlayerLevel::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
