<?php

namespace App\Seo;

use App\Models\Challenge;
use Laravel\Head\Facades\Head;

class ChallengeHead
{
    public function applyHub(): void
    {
        Head::title(__('Challenges'))
            ->description(__('Challenges meta description'));
    }

    public function applyDaily(): void
    {
        Head::title(__('Daily challenge'))
            ->description(__('Daily challenge meta description'));
    }

    public function applyDuel(Challenge $duel): void
    {
        $creatorName = $duel->creator?->name ?? 'Blinest';

        Head::title(__(':name challenges you to a duel', ['name' => $creatorName]))
            ->description(__('Duel meta description'))
            ->og(url: route('duels.show', $duel))
            ->robots('noindex, follow');
    }
}
