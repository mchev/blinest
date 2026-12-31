<?php

namespace App\Models;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionRejectionReason;
use App\Enums\TrackSuggestionSource;
use App\Enums\TrackSuggestionStatus;
use Database\Factories\TrackSuggestionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrackSuggestion extends Model
{
    /** @use HasFactory<TrackSuggestionFactory> */
    use HasFactory;

    protected $fillable = [
        'room_id',
        'playlist_id',
        'user_id',
        'source',
        'kind',
        'status',
        'rejection_reason',
        'body',
        'query',
        'provider',
        'provider_id',
        'provider_url',
        'artist_name',
        'track_name',
        'album_name',
        'artwork_url',
        'popularity',
        'release_year',
        'match_score',
        'match_key',
        'requests_count',
        'checks',
        'track_id',
        'reviewed_by',
        'reviewed_at',
        'reopened_at',
        'legacy_key',
        'created_at',
    ];

    protected $attributes = [
        'source' => 'user',
        'status' => 'pending',
        'requests_count' => 1,
    ];

    protected function casts(): array
    {
        return [
            'source' => TrackSuggestionSource::class,
            'kind' => TrackSuggestionKind::class,
            'status' => TrackSuggestionStatus::class,
            'rejection_reason' => TrackSuggestionRejectionReason::class,
            'checks' => 'array',
            'reviewed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'popularity' => 'integer',
            'release_year' => 'integer',
            'match_score' => 'integer',
            'requests_count' => 'integer',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function requesters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'track_suggestion_requests')
            ->withPivot('created_at');
    }

    public function isMatched(): bool
    {
        return $this->provider !== null && $this->provider_id !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TrackSuggestionStatus::open());
    }
}
