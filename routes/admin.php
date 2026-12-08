<?php

use App\Http\Controllers\Admin\AnswerTypeController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FAQController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PlaylistController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\StorageMigrationController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Models\Track;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
*/

Route::prefix('admin')->name('admin.')->middleware('auth', 'auth.administrator')->withHead(robots: 'noindex, nofollow')->group(function () {

    // Maintenance
    Route::post('/force-clear-rounds', [DashboardController::class, 'forceClearRounds'])
        ->name('force-clear-rounds');

    Route::post('/clear-cache', [DashboardController::class, 'clearCache'])
        ->name('clear-cache');

    Route::post('/regenerate-top-10', [DashboardController::class, 'regenerateTop10'])
        ->name('regenerate-top-10');

    Route::put('/holiday-mode', [DashboardController::class, 'updateHolidayMode'])
        ->name('holiday-mode.update');

    // Storage Migration
    Route::get('/delete/track', function () {
        $track = Track::latest()->first();
        $track->deleteWithNotification();
    });
    Route::get('/migrate', [StorageMigrationController::class, 'migrate']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard')
        ->withHead(title: 'Dashboard');

    // Users
    Route::get('users', [UserController::class, 'index'])
        ->name('users')
        ->withHead(title: 'Users');

    Route::get('users/create', [UserController::class, 'create'])
        ->name('users.create')
        ->withHead(title: 'Create User');

    Route::post('users', [UserController::class, 'store'])
        ->name('users.store');

    Route::get('users/{user}/edit', [UserController::class, 'edit'])
        ->name('users.edit');

    Route::put('users/{user}', [UserController::class, 'update'])
        ->name('users.update');

    Route::delete('users/{user}', [UserController::class, 'destroy'])
        ->name('users.destroy');

    Route::put('users/{user}/restore', [UserController::class, 'restore'])
        ->name('users.restore');

    // Teams
    Route::get('teams', [TeamController::class, 'index'])
        ->name('teams')
        ->withHead(title: 'Teams');

    Route::get('teams/create', [TeamController::class, 'create'])
        ->name('teams.create')
        ->withHead(title: 'Create Team');

    Route::post('teams', [TeamController::class, 'store'])
        ->name('teams.store');

    Route::get('teams/{team}/edit', [TeamController::class, 'edit'])
        ->name('teams.edit');

    Route::put('teams/{team}', [TeamController::class, 'update'])
        ->name('teams.update');

    Route::delete('teams/{team}', [TeamController::class, 'destroy'])
        ->name('teams.destroy');

    Route::put('teams/{team}/restore', [TeamController::class, 'restore'])
        ->name('teams.restore');

    // Playlists
    Route::get('playlists', [PlaylistController::class, 'index'])
        ->name('playlists')
        ->withHead(title: 'Playlists');

    Route::get('playlists/create', [PlaylistController::class, 'create'])
        ->name('playlists.create')
        ->withHead(title: 'Create Playlist');

    Route::post('playlists', [PlaylistController::class, 'store'])
        ->name('playlists.store');

    Route::get('playlists/{playlist}/edit', [PlaylistController::class, 'edit'])
        ->name('playlists.edit');

    Route::put('playlists/{playlist}', [PlaylistController::class, 'update'])
        ->name('playlists.update');

    Route::delete('playlists/{playlist}', [PlaylistController::class, 'destroy'])
        ->name('playlists.destroy');

    Route::put('playlists/{playlist}/restore', [PlaylistController::class, 'restore'])
        ->name('playlists.restore');

    // Rooms
    Route::get('rooms', [RoomController::class, 'index'])
        ->name('rooms')
        ->withHead(title: 'Rooms');

    Route::get('rooms/create', [RoomController::class, 'create'])
        ->name('rooms.create')
        ->withHead(title: 'Create Room');

    Route::post('rooms', [RoomController::class, 'store'])
        ->name('rooms.store');

    Route::get('rooms/{room}/edit', [RoomController::class, 'edit'])
        ->name('rooms.edit');

    Route::put('rooms/{room}', [RoomController::class, 'update'])
        ->name('rooms.update');

    Route::delete('rooms/{room}', [RoomController::class, 'destroy'])
        ->name('rooms.destroy');

    Route::put('rooms/{room}/restore', [RoomController::class, 'restore'])
        ->name('rooms.restore');

    // Categories
    Route::resource('categories', CategoryController::class)
        ->except('show')
        ->withHead(title: 'Categories');

    // Answer Types
    Route::resource('answer_types', AnswerTypeController::class)
        ->except('show')
        ->withHead(title: 'Answer Types');

    // Pages
    Route::resource('pages', PageController::class)
        ->except('show')
        ->withHead(title: 'Pages');

    // FAQ
    Route::resource('faqs', FAQController::class)
        ->except('show')
        ->withHead(title: 'FAQ');
});
