<?php

namespace App\Models;

use App\Enums\ChallengeType;
use Database\Factories\ChallengeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<int, array{track_id: int, answer: int, options: array<int, array{track_id: int, title: string, artist: string}>}> $questions
 */
class Challenge extends Model
{
    /** @use HasFactory<ChallengeFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'type',
        'play_date',
        'creator_id',
        'opponent_id',
        'questions',
        'expires_at',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChallengeType::class,
            'play_date' => 'date',
            'questions' => 'array',
            'expires_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['code'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function opponent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opponent_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ChallengeAttempt::class);
    }

    public function isDaily(): bool
    {
        return $this->type === ChallengeType::Daily;
    }

    public function isDuel(): bool
    {
        return $this->type === ChallengeType::Duel;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function questionCount(): int
    {
        return count($this->questions);
    }

    public function involves(User $user): bool
    {
        return $this->creator_id === $user->id || $this->opponent_id === $user->id;
    }
}
