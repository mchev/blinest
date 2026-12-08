<?php

namespace App\Models;

use Database\Factories\ChallengeAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<int, array{choice: int|null, correct: bool, points: int, ms: int}>|null $answers
 */
class ChallengeAttempt extends Model
{
    /** @use HasFactory<ChallengeAttemptFactory> */
    use HasFactory;

    /**
     * @var array<string, int>
     */
    protected $attributes = [
        'score' => 0,
        'correct_count' => 0,
        'current_question' => 0,
        'xp_awarded' => 0,
    ];

    protected $fillable = [
        'challenge_id',
        'user_id',
        'score',
        'correct_count',
        'current_question',
        'question_started_ms',
        'answers',
        'xp_awarded',
        'outcome',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'score' => 'integer',
            'correct_count' => 'integer',
            'current_question' => 'integer',
            'question_started_ms' => 'integer',
            'xp_awarded' => 'integer',
            'finished_at' => 'datetime',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }
}
