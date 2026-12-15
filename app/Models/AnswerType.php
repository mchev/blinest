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
        static::saved(fn () => AssistedAnswerTypes::forgetNames());
        static::deleted(fn () => AssistedAnswerTypes::forgetNames());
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
