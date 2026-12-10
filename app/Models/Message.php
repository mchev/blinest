<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Overtrue\LaravelVote\Traits\Votable;

class Message extends Model
{
    use HasFactory, SoftDeletes, Votable;

    protected $hidden = [
        'messagable_id',
        'messagable_type',
        'user_ip',
        'created_at',
        'updated_at',
    ];

    protected $with = [
        'user',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mentions' => 'array',
        ];
    }

    protected $appends = [
        'channel',
        'time',
        'reports',
    ];

    public function messagable(): MorphTo
    {
        return $this->morphTo();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'messagable_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)
            ->with('team')
            ->select('users.id', 'users.name', 'users.team_id', 'users.photo_path');
    }

    public function getChannelAttribute(): string
    {
        $model = Str::lower(Str::afterLast($this->messagable_type, '\\'));

        return 'chat-'.$model.'.'.$this->messagable_id;
    }

    /**
     * Uses the `total_downvotes` aggregate when the query selected it (withTotalDownvotes) to avoid a query per message.
     */
    public function getReportsAttribute(): int
    {
        return (int) ($this->attributes['total_downvotes'] ?? $this->totalDownvotes());
    }

    public function getTimeAttribute(): string
    {
        if ($this->created_at->format('Y-m-d') >= now()->format('Y-m-d')) {
            return $this->created_at->format('H:i');
        }

        return $this->created_at->diffForHumans();
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }
}
