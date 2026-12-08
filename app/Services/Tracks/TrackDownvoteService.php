<?php

namespace App\Services\Tracks;

use App\Enums\TrackDownvoteReason;
use App\Models\Track;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrackDownvoteService
{
    public function apply(User $user, Track $track, ?TrackDownvoteReason $reason, ?string $comment = null): void
    {
        DB::transaction(function () use ($user, $track, $reason, $comment): void {
            if ($user->hasDownvoted($track)) {
                if ($reason === null) {
                    $user->cancelVote($track);

                    return;
                }

                Vote::query()
                    ->where('user_id', $user->getKey())
                    ->whereMorphedTo('votable', $track)
                    ->where('votes', -1)
                    ->update(['downvote_reason' => $reason, 'downvote_comment' => $comment]);

                return;
            }

            if ($reason === null) {
                throw ValidationException::withMessages([
                    'reason' => __('A downvote reason is required.'),
                ]);
            }

            if ($user->hasVoted($track)) {
                $user->cancelVote($track);
            }

            $vote = app(Vote::class);
            $vote->user_id = $user->getKey();
            $vote->votes = -1;
            $vote->downvote_reason = $reason;
            $vote->downvote_comment = $comment;
            $track->votes()->save($vote);
        });
    }
}
