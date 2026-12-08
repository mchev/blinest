<?php

namespace App\Models;

use Database\Factories\PlaylistTrackRemovalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A track a moderator removed from a playlist by hand.
 */
class PlaylistTrackRemoval extends Model
{
    /** @use HasFactory<PlaylistTrackRemovalFactory> */
    use HasFactory;

    protected $fillable = [
        'playlist_id',
        'provider',
        'provider_id',
        'artist_name',
        'track_name',
        'removed_by',
    ];

    /**
     * @return BelongsTo<Playlist, $this>
     */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
