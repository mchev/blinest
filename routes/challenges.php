<?php

use App\Http\Controllers\Challenges\ChallengeHubController;
use App\Http\Controllers\Challenges\ChallengePlayController;
use App\Http\Controllers\Challenges\ChallengePracticeController;
use App\Http\Controllers\Challenges\DailyChallengeController;
use App\Http\Controllers\Challenges\DailyChallengeReminderController;
use App\Http\Controllers\Challenges\DuelController;
use Illuminate\Support\Facades\Route;

Route::get('challenges/daily/reminder/unsubscribe/{user}', [DailyChallengeReminderController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('challenges.daily.reminder.unsubscribe');

Route::middleware('logout.banned')->group(function () {
    Route::get('challenges', [ChallengeHubController::class, 'index'])->name('challenges.index');
    Route::get('duels/{challenge}', [DuelController::class, 'show'])->name('duels.show');
});

Route::middleware(['auth', 'logout.banned', 'not.guest'])->group(function () {
    Route::get('challenges/daily', [DailyChallengeController::class, 'show'])->name('challenges.daily');
    Route::post('challenges/daily/reminder', [DailyChallengeReminderController::class, 'store'])->name('challenges.daily.reminder.store');
    Route::delete('challenges/daily/reminder', [DailyChallengeReminderController::class, 'destroy'])->name('challenges.daily.reminder.destroy');

    Route::middleware('throttle:90,1,challenges-play')->group(function () {
        Route::post('challenges/{challenge}/question', [ChallengePlayController::class, 'question'])->name('challenges.question');
        Route::post('challenges/{challenge}/answer', [ChallengePlayController::class, 'answer'])->name('challenges.answer');
        Route::post('challenges/{challenge}/practice/question', [ChallengePracticeController::class, 'question'])->name('challenges.practice.question');
        Route::post('challenges/{challenge}/practice/answer', [ChallengePracticeController::class, 'answer'])->name('challenges.practice.answer');
    });

    Route::middleware('throttle:10,1,challenges-actions')->group(function () {
        Route::post('duels', [DuelController::class, 'store'])->name('duels.store');
        Route::post('duels/{challenge}/rematch', [DuelController::class, 'rematch'])->name('duels.rematch');
    });
});
