<?php

use App\Http\Controllers\RoomBookmarkController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomMessageController;
use App\Http\Controllers\RoomModeratorController;
use App\Http\Controllers\RoomPlaylistController;
use App\Http\Controllers\RoomTrackSuggestionController;

// Join & presence — accessible aux guests (authentifiés)
Route::middleware(['auth'])->group(function () {
    Route::get('rooms/{room}/joined', [RoomController::class, 'joined'])
        ->name('rooms.joined');

    Route::post('rooms/{room}/presence-joined', [RoomController::class, 'presenceJoined'])
        ->name('rooms.presence.joined')
        ->middleware('throttle:10,1,room-presence-joined');
    Route::post('rooms/{room}/presence-left', [RoomController::class, 'presenceLeft'])
        ->name('rooms.presence.left')
        ->middleware('throttle:10,1,room-presence-left');

    // Chat resync after a lost WebSocket connection
    Route::get('rooms/{room}/messages', [RoomMessageController::class, 'index'])
        ->middleware('throttle:chat-sync')
        ->name('rooms.messages.index');
});

Route::middleware(['auth', 'logout.banned', 'not.guest'])->group(function () {

    // Bookmarks
    Route::post('rooms/{room}/bookmark', [RoomBookmarkController::class, 'store'])
        ->name('rooms.bookmarks.store');
    Route::delete('rooms/{room}/bookmark', [RoomBookmarkController::class, 'destroy'])
        ->name('rooms.bookmarks.destroy');

    // Rooms
    Route::put('rooms/{room}/restore', [RoomController::class, 'restore'])
        ->name('rooms.restore');

    Route::put('rooms/{room}/options', [RoomController::class, 'updateOptions'])
        ->name('rooms.options');

    Route::get('rooms/{room}/player-level-answer-types', [RoomController::class, 'playerLevelAnswerTypes'])
        ->name('rooms.player-level-answer-types');

    Route::get('rooms/{room}/playlists/search', [RoomPlaylistController::class, 'search'])
        ->name('rooms.playlists.search');

    Route::post('rooms/{room}/playlists/attach', [RoomPlaylistController::class, 'attach'])
        ->name('rooms.playlists.attach');

    Route::delete('rooms/{room}/playlists/detach', [RoomPlaylistController::class, 'detach'])
        ->name('rooms.playlists.detach');

    Route::delete('rooms/{room}/picture/delete', [RoomController::class, 'deletePicture'])
        ->name('rooms.picture.delete');

    // Rooms Messages
    Route::post('rooms/{room}/message', [RoomMessageController::class, 'store'])
        ->middleware('throttle:chat-messages')
        ->name('rooms.message.store');

    Route::post('rooms/{room}/message/{message}/report', [RoomMessageController::class, 'report'])
        ->name('rooms.message.report')
        ->scopeBindings();

    Route::delete('messages/{message}', [RoomMessageController::class, 'destroy'])
        ->name('messages.destroy');

    Route::put('messages/{message}/restore', [RoomMessageController::class, 'restore'])
        ->name('messages.restore');

    // Rooms alerts
    Route::post('rooms/{room}/alert', [RoomController::class, 'alert'])
        ->name('rooms.alert');

    Route::post('rooms/{room}/suggestion', [RoomTrackSuggestionController::class, 'store'])
        ->name('rooms.suggestions')
        ->middleware('throttle:track-suggestions');

    Route::get('rooms/{room}/suggestion/search', [RoomTrackSuggestionController::class, 'search'])
        ->name('rooms.suggestions.search')
        ->middleware('throttle:track-suggestion-search');

    Route::get('suggestions/mine', [RoomTrackSuggestionController::class, 'mine'])
        ->name('suggestions.mine')
        ->middleware('throttle:track-suggestion-search');

    // Changing route order because of room/slug
    Route::get('create/room', [RoomController::class, 'create'])
        ->name('rooms.create');

    // Show & public-state are registered in guests.php (locale-agnostic slugs)
    Route::resource('rooms', RoomController::class)
        ->except('show', 'create');

    // ATTACH DETACH MODERATORS
    Route::post('rooms/{room}/moderators/attach', [RoomModeratorController::class, 'attach'])
        ->name('rooms.moderators.attach');

    Route::delete('rooms/{room}/moderators/detach', [RoomModeratorController::class, 'detach'])
        ->name('rooms.moderators.detach');

    // Controls
    Route::post('rooms/{room}/start', [RoomController::class, 'start'])
        ->name('rounds.start');
});
