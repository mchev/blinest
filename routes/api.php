<?php

use App\Http\Controllers\Api\MessageReactionController;
use App\Http\Controllers\Api\ServerTimeController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Clock sync for the synchronised track start
Route::get('/time', ServerTimeController::class)->name('api.time');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users', [UserController::class, 'index'])
        ->name('users');

    // Réactions sur les messages
    Route::post('/messages/{message}/reactions', [MessageReactionController::class, 'store']);
});
