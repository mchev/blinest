<?php

namespace App\Models;

use App\Services\AssistedAnswerTypes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnswerType extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // A new type is shown after the others, until an admin moves it.
        static::creating(function (AnswerType $answerType): void {
            if (! $answerType->position) {
                $answerType->position = (int) static::query()->max('position') + 10;
            }
        });
        static::saved(fn () => AssistedAnswerTypes::forgetNames());
        static::deleted(fn () => AssistedAnswerTypes::forgetNames());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%');
            });
        });
    }
}
