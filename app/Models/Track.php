<?php

namespace App\Models;

use App\Services\MusicProviders\AudiusService;
use App\Services\MusicProviders\DeezerService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Overtrue\LaravelVote\Traits\Votable;

class Track extends Model
{
    use HasFactory, Votable;

    protected $appends = [
        'track_url',
        'downvotes',
        'upvotes',
    ];

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /**
     * The answers in the order of their types (the opus right after its game or film).
     */
    public function answers(): HasMany
    {
        return $this->hasMany(TrackAnswer::class)
            ->orderBy(AnswerType::select('position')->whereColumn('answer_types.id', 'track_answers.answer_type_id'))
            ->orderBy('answer_type_id')
            ->orderBy('id');
    }

    /**
     * The track's level shown in rooms with player levels (0 Easy to 3 Expert), null while it is unrated.
     */
    public function gameLevel(): ?int
    {
        return $this->dificulty === null ? null : max(0, min(3, (int) $this->dificulty));
    }

    public static function answersCacheKey(int $trackId): string
    {
        return "track-{$trackId}-answers-v3";
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function audio(): Attribute
    {
        return Attribute::make(
            get: function () {
                return match ($this->provider) {
                    // Deezer URLs now contain expiring hdnea tokens (266+ chars) - always fetch live
                    // Fallback to stored preview_url for old tracks that might still work
                    'deezer' => (new DeezerService)->getLiveTrackPreview($this->provider_id)
                        ?? ($this->preview_url && ! str_starts_with($this->preview_url, 'deezer://')
                            ? $this->preview_url
                            : null),
                    'spotify' => $this->preview_url,
                    'itunes' => $this->preview_url,
                    'audius' => (new AudiusService)->getLiveTrackPreview($this->provider_id),
                    default => $this->preview_url,
                };
            }
        );
    }

    public function getTrackUrlAttribute()
    {
        if ($this->provider_url) {
            return $this->provider_url;
        } else {
            switch ($this->provider) {
                case 'deezer':
                    return 'https://www.deezer.com/track/'.$this->provider_id;
                case 'spotify':
                    return 'https://open.spotify.com/track/'.$this->provider_id;
                case 'itunes':
                    return 'https://music.apple.com/fr/search?term='.implode(' ', $this->answers->map(fn ($answer) => $answer->value)->toArray());
                default:
                    return null;
            }
        }
    }

    public function getUpvotesAttribute()
    {
        return formatVoteNumbers($this->totalUpvotes());
    }

    public function getDownvotesAttribute()
    {
        return formatVoteNumbers(abs($this->totalDownvotes()));
    }

    /**
     * @return list<string>
     */
    public static function searchKeywords(string $search): array
    {
        $keywords = preg_split('/[\s,;]+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_map(
            fn (string $keyword) => addcslashes($keyword, '%_\\'),
            $keywords,
        ))), 0, 8);
    }

    public function scopeFilter($query, array $filters)
    {
        // Check if we need vote counts for filtering or sorting
        $needsUpvotes = isset($filters['minUpvotes']) || (isset($filters['sortable']) && $filters['sortable']['field'] == 'votes' && $filters['sortable']['direction'] == 'asc');
        $needsDownvotes = isset($filters['minDownvotes']) || (isset($filters['sortable']) && $filters['sortable']['field'] == 'votes' && $filters['sortable']['direction'] == 'desc');

        if ($needsUpvotes) {
            $query->withTotalUpvotes();
        }
        if ($needsDownvotes) {
            $query->withTotalDownvotes();
        }

        $query->when($filters['search'] ?? null, function ($query, $search) {
            // Keywords: "daft one more" finds the track whose artist answer has "daft" and title has "one more".
            foreach (self::searchKeywords($search) as $keyword) {
                $query->whereRelation('answers', 'value', 'like', '%'.$keyword.'%');
            }
        })->when($filters['difficulty'] ?? null, function ($query, $difficulty) {
            $query->where('dificulty', $difficulty);
        })->when($filters['provider'] ?? null, function ($query, $provider) {
            $query->where('provider', $provider);
        })->when($filters['minUpvotes'] ?? null, function ($query, $minUpvotes) {
            $query->having('total_upvotes', '>=', $minUpvotes);
        })->when($filters['minDownvotes'] ?? null, function ($query, $minDownvotes) {
            $query->havingRaw('ABS(total_downvotes) >= ?', [$minDownvotes]);
        })->when($filters['downvoteReason'] ?? null, function ($query, $reason) {
            $query->whereHas('votes', function ($query) use ($reason) {
                $query->where('votes', '<', 0)
                    ->where('downvote_reason', $reason);
            });
        })->when($filters['sortable'] ?? null, function ($query, $sortable) {
            if ($sortable['field'] == 'votes') {
                if ($sortable['direction'] == 'asc') {
                    $query->orderByDesc('total_upvotes');
                } else {
                    $query->orderBy('total_downvotes');
                }
            } else {
                $query->orderBy($sortable['field'], $sortable['direction']);
            }
        });
    }
}
