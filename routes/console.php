<?php

use App\Jobs\CleanEmptyPlaylists;
use App\Jobs\CleanOldMessages;
use App\Jobs\CleanRooms;
use Illuminate\Support\Facades\Schedule;

// Redis Cache Tags
Schedule::command('cache:prune-stale-tags')->hourly();

// Prune failed jobs older than 7 days
Schedule::command('queue:prune-failed --hours=168')->weekly();

// Get the top 10 users for the past 7 days and cache it
Schedule::command('topusers:weekly')->hourly()->emailOutputOnFailure(config('app.admin_email'));
Schedule::command('challenges:send-daily-reminders')->dailyAt('18:00')->withoutOverlapping()->emailOutputOnFailure(config('app.admin_email'));

// Clean created rounds with no scores
Schedule::command('rounds:clean')->dailyAt('04:00')->emailOutputOnFailure(config('app.admin_email'));

// Restart rounds whose game loop lost a queued job (players arriving restart them sooner)
Schedule::command('rounds:recover-stalled')->everyMinute()->withoutOverlapping();

// Clean rounds stucked or unfinished
Schedule::command('rounds:reset')->hourly()->emailOutputOnFailure(config('app.admin_email'));

// Clean messages older than 15 days
Schedule::job(new CleanOldMessages)->everySixHours()->emailOutputOnFailure(config('app.admin_email'));

// Clean playlists without tracks
Schedule::job(new CleanEmptyPlaylists)->dailyAt('06:30')->emailOutputOnFailure(config('app.admin_email'));

// Clean rooms without playlists
Schedule::job(new CleanRooms)->dailyAt('07:00')->emailOutputOnFailure(config('app.admin_email'));

// // Update user levels daily to ensure seniority and other metrics are up to date
// Schedule::command('users:calculate-levels')->dailyAt('08:00')->emailOutputOnFailure(config('app.admin_email'));

// Clean guest users older than 24 hours
Schedule::command('guests:clean')->dailyAt('03:00')->emailOutputOnFailure(config('app.admin_email'));

// Re-run auto-accept rules on suggestions waiting for review (daily auto-accept limits, new requests)
Schedule::command('suggestions:reevaluate')->dailyAt('05:30')->withoutOverlapping()->emailOutputOnFailure(config('app.admin_email'));

// Delete suggestion notifications already read or marked as done
Schedule::command('notifications:prune-suggestions')->weeklyOn(1, '04:30')->withoutOverlapping()->emailOutputOnFailure(config('app.admin_email'));
