<?php

use App\Http\Controllers\AppVersionController;
use App\Http\Controllers\FAQController;
use App\Http\Controllers\LocalTrackController;
use App\Http\Controllers\Moderation\BannedUserController;
use App\Http\Controllers\Moderation\DashboardController;
use App\Http\Controllers\Moderation\LocalTrackController as ModerationLocalTrackController;
use App\Http\Controllers\Moderation\ModeratorController;
use App\Http\Controllers\Moderation\TrackQualityController;
use App\Http\Controllers\Moderation\TrackSuggestionController as ModerationTrackSuggestionController;
use App\Http\Controllers\Moderation\TrashedMessageController;
use App\Http\Controllers\Moderation\UserManagementController;
use App\Http\Controllers\PlayerLevelController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\PlaylistModeratorController;
use App\Http\Controllers\PlaylistSuggestionController;
use App\Http\Controllers\ProfileController;
// Users
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RoundController;
// Music Providers Services
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamRequestController;
use App\Http\Controllers\TrackAnswerController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\UserBanController;
use App\Http\Controllers\UserController;
use App\Services\MusicProviders\AppleMusicService;
use App\Services\MusicProviders\AudiusService;
use App\Services\MusicProviders\DeezerService;
use App\Services\MusicProviders\LocalTrackService;
use App\Services\MusicProviders\SpotifyService;
use App\Services\MusicProviders\YouTubeMusicService;
use App\Services\MusicProviders\YoutubeWithoutApiService;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::middleware(['auth', 'not.guest'])->group(function () {

    // Me
    Route::get('me', [UserController::class, 'show'])
        ->name('me');

    // Profile
    Route::get('profile/{user}', [ProfileController::class, 'show'])
        ->name('user.profile');
    Route::get('profile/{user}/score-evolution', [ProfileController::class, 'scoreEvolution'])
        ->name('user.profile.score-evolution');
    Route::get('profile/{user}/likes/{track}/preview', [ProfileController::class, 'likePreview'])
        ->middleware('throttle:60,1,profile-likes-preview')
        ->name('user.profile.likes.preview');
    Route::delete('profile/likes/{track}', [ProfileController::class, 'unlikeTrack'])
        ->name('profiles.likes.delete');

    // FAQ
    Route::post('faq/{faq}/vote/up', [FAQController::class, 'upvote']);
    Route::post('faq/{faq}/vote/down', [FAQController::class, 'downvote']);

    // Users
    Route::get('users/{user}', [UserController::class, 'show'])
        ->name('users.show');
    Route::post('users/{user}', [UserController::class, 'update'])
        ->name('users.update');
    Route::patch('users/{user}/donation-preferences', [UserController::class, 'updateDonationPreferences'])
        ->name('users.donation-preferences.update');
    Route::put('users/{user}/password', [UserController::class, 'updatePassword'])
        ->name('users.password.update');
    Route::post('users/{user}/photo', [UserController::class, 'updatePhoto'])
        ->name('users.photo.update');
    Route::delete('users/{user}/photo', [UserController::class, 'destroyPhoto'])
        ->name('users.photo.destroy');
    Route::delete('users/{user}', [UserController::class, 'destroy'])
        ->name('users.destroy');
});

// Game routes — accessible aux guests (authentifiés)
Route::middleware(['auth'])->group(function () {
    Route::post('rounds/{round}/tracks/{track}/check', [RoundController::class, 'check'])
        ->name('rounds.track.check')
        ->middleware('throttle:120,1,round-track-check');
    Route::post('rounds/{round}/tracks/{track}/listened', [RoundController::class, 'trackListened'])
        ->name('rounds.tracks.listened');
    Route::get('rounds/{round}/scores', [RoundController::class, 'scores'])
        ->name('rounds.scores');
    Route::get('rounds/{round}/votes', [RoundController::class, 'votes'])
        ->name('rounds.votes');
    Route::get('rounds/{round}/my-answers', [RoundController::class, 'myAnswers'])
        ->name('rounds.answers.mine');
    Route::put('player-level', PlayerLevelController::class)
        ->name('player-level.update');
    Route::get('rounds/{round}/tracks/{track}/assists', [RoundController::class, 'assists'])
        ->name('rounds.tracks.assists')
        ->middleware('throttle:30,1,round-track-assists');
    Route::post('rounds/{round}/tracks/{track}/choices', [RoundController::class, 'openChoices'])
        ->name('rounds.tracks.choices.open');
    Route::post('rounds/{round}/tracks/{track}/choices/choose', [RoundController::class, 'choose'])
        ->name('rounds.tracks.choices.choose')
        ->middleware('throttle:60,1,round-track-choose');
});

Route::middleware(['auth', 'logout.banned', 'not.guest'])->group(function () {

    // Teams
    Route::post('teams/{team}/request', [TeamRequestController::class, 'store']);
    Route::post('teams/{team}/request/cancel', [TeamRequestController::class, 'cancel']);
    Route::post('teams/requests/{teamRequest}/accept', [TeamRequestController::class, 'accept']);
    Route::post('teams/requests/{teamRequest}/decline', [TeamRequestController::class, 'decline']);
    Route::post('teams/{team}/leave', [TeamController::class, 'leave']);
    Route::post('teams/{team}/owner/{user}', [TeamController::class, 'switchOwner']);
    Route::post('teams/{team}/members/{user}/remove', [TeamController::class, 'removeMember']);

    Route::resource('teams', TeamController::class);

    // Notifications
    Route::post('/users/notifications/{notification}/read', [UserController::class, 'markNotificationAsRead']);
    Route::post('/users/notifications/{notification}/done', [UserController::class, 'markNotificationAsDone']);

    Route::get('rankings/teams', [RankingController::class, 'byTeams'])
        ->name('rankings.teams');
    Route::get('rankings/minigames', [RankingController::class, 'byMinigames'])
        ->name('rankings.minigames');
    Route::get('rankings/users/{user}/level-metrics', [RankingController::class, 'userLevelMetrics'])
        ->name('rankings.users.level-metrics');

    // Controls
    Route::post('rounds/{round}/stop', [RoundController::class, 'stop'])
        ->name('rounds.stop');
    Route::post('rounds/{round}/track/resume', [RoundController::class, 'resume'])
        ->name('rounds.track.resume');
    Route::post('rounds/{round}/track/pause', [RoundController::class, 'pause'])
        ->name('rounds.track.pause');
    Route::post('rounds/{round}/track/prev', [RoundController::class, 'prevTrack'])
        ->name('rounds.track.prev');
    Route::post('rounds/{round}/track/next', [RoundController::class, 'nextTrack'])
        ->name('rounds.track.next');

    // Playlists
    Route::get('playlists', [PlaylistController::class, 'index'])
        ->name('playlists');

    Route::get('playlists/create', [PlaylistController::class, 'create'])
        ->name('playlists.create');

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

    // Player suggestions, handled from the playlist editor
    Route::get('playlists/{playlist}/suggestions/search', [PlaylistSuggestionController::class, 'search'])
        ->name('playlists.suggestions.search')
        ->middleware('throttle:track-suggestion-search');
    Route::post('playlists/{playlist}/suggestions/{suggestion}/accept', [PlaylistSuggestionController::class, 'accept'])
        ->name('playlists.suggestions.accept');
    Route::post('playlists/{playlist}/suggestions/{suggestion}/reject', [PlaylistSuggestionController::class, 'reject'])
        ->name('playlists.suggestions.reject');
    Route::post('playlists/{playlist}/suggestions/{suggestion}/archive', [PlaylistSuggestionController::class, 'archive'])
        ->name('playlists.suggestions.archive');
    Route::post('playlists/{playlist}/suggestions/{suggestion}/rematch', [PlaylistSuggestionController::class, 'rematch'])
        ->name('playlists.suggestions.rematch');

    Route::get('playlists/{playlist}/export', [PlaylistController::class, 'export'])
        ->name('playlists.export');

    Route::post('playlists/{playlist}/providers/find', [PlaylistController::class, 'findPlaylistByProvider'])
        ->name('playlists.providers.find');

    Route::post('playlists/{playlist}/providers/import', [PlaylistController::class, 'importPlaylistFromProvider'])
        ->name('playlists.providers.import');

    Route::post('local-tracks', [LocalTrackController::class, 'store'])
        ->name('local-tracks.store');

    // Moderation

    Route::post('playlists/{playlist}/moderators/attach', [PlaylistModeratorController::class, 'attach'])
        ->name('playlists.moderators.attach');
    Route::delete('playlists/{playlist}/moderators/detach', [PlaylistModeratorController::class, 'detach'])
        ->name('playlists.moderators.detach');

    // User Bans
    Route::post('/users/{user}/ban', [UserBanController::class, 'store'])
        ->name('user.ban');
    Route::delete('/users/{user}/unban', [UserBanController::class, 'destroy'])
        ->name('user.unban');

    // Tracks
    Route::get('playlists/{playlist}/tracks', [TrackController::class, 'index'])
        ->name('playlists.tracks');

    Route::post('playlists/{playlist}/tracks', [TrackController::class, 'store'])
        ->name('playlists.tracks.store');

    Route::put('playlists/{playlist}/tracks/{track}', [TrackController::class, 'update'])
        ->name('playlists.tracks.update');

    Route::delete('playlists/{playlist}/tracks/clear', [TrackController::class, 'destroyAll'])
        ->name('playlists.tracks.clear');

    Route::delete('playlists/{playlist}/tracks/{track}', [TrackController::class, 'destroy'])
        ->name('playlists.tracks.delete');

    Route::put('tracks/{track}', [TrackController::class, 'update'])
        ->name('tracks.update');

    Route::get('playlists/{playlist}/tracks/search', [TrackController::class, 'search'])
        ->name('tracks.search');

    // Tracks Answers
    Route::post('tracks/{track}/answers', [TrackAnswerController::class, 'store'])
        ->name('tracks.answers.store');

    Route::put('tracks/{track}/answers/{answer}', [TrackAnswerController::class, 'update'])
        ->name('tracks.answers.update')
        ->scopeBindings();

    Route::delete('tracks/{track}/answers/{answer}', [TrackAnswerController::class, 'destroy'])
        ->name('tracks.answers.delete')
        ->scopeBindings();

    // Tracks Votes
    Route::post('rooms/{room}/tracks/{track}/downvote', [TrackController::class, 'downvote'])
        ->name('tracks.downvote');
    Route::post('rooms/{room}/tracks/{track}/upvote', [TrackController::class, 'upvote'])
        ->name('tracks.upvote');

}); // End Auth/Banned middleware

// Asset version, so open pages can tell they run an old build after a deployment
Route::get('app-version', AppVersionController::class)
    ->middleware('throttle:app-version')
    ->name('app.version');

// Room scores — accessible to guests too
Route::get('rooms/{room}/scores', [RankingController::class, 'roomScores'])
    ->name('rooms.scores.index');

// Music providers
Route::get('providers/deezer/search/track', [DeezerService::class, 'searchTrack'])
    ->name('providers.deezer.search.track');

Route::get('providers/itunes/search/track', [AppleMusicService::class, 'searchTrack'])
    ->name('providers.itunes.search.track');

Route::get('providers/spotify/search/track', [SpotifyService::class, 'searchTrack'])
    ->name('providers.spotify.search.track');

Route::get('providers/audius/search/track', [AudiusService::class, 'searchTrack'])
    ->name('providers.audius.search.track');

Route::get('providers/youtube/search/track', [YoutubeWithoutApiService::class, 'searchTrack'])
    ->name('providers.youtube.search.track')
    ->middleware('throttle:10,1,youtube-search');

Route::get('providers/youtubeapi/search/track', [YouTubeMusicService::class, 'searchTrack'])
    ->name('providers.youtubeapi.search.track')
    ->middleware('throttle:10,1,youtube-api-search');

Route::get('providers/local/search/track', [LocalTrackService::class, 'searchTrack'])
    ->name('providers.local.search.track');

Route::get('/local-track/{track}/audio', [LocalTrackController::class, 'audio'])->name('local.track.audio');

require __DIR__.'/auth.php';
require __DIR__.'/guests.php';
require __DIR__.'/rooms.php';
require __DIR__.'/minigames.php';
require __DIR__.'/challenges.php';
require __DIR__.'/admin.php';

Route::middleware(['auth', 'verified', 'auth.moderator'])->prefix('moderation')->name('moderation.')->withHead(robots: 'noindex, nofollow')->group(function () {
    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard')->withHead(title: 'Tableau de bord');

    // Trashed Messages
    Route::get('/trashed-messages', [TrashedMessageController::class, 'index'])->name('trashed-messages.index')->withHead(title: 'Messages supprimés');
    Route::post('/trashed-messages/{message}/restore', [TrashedMessageController::class, 'restore'])->name('trashed-messages.restore');
    Route::delete('/trashed-messages/{message}', [TrashedMessageController::class, 'destroy'])->name('trashed-messages.destroy');

    // Banned Users
    Route::get('/banned-users', [BannedUserController::class, 'index'])->name('banned-users.index')->withHead(title: 'Utilisateurs bannis');
    Route::post('/banned-users/{user}/unban', [BannedUserController::class, 'unban'])->name('banned-users.unban');

    // User Management
    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index')->withHead(title: 'Gestion des utilisateurs');
    Route::get('/users/{user}', [UserManagementController::class, 'show'])->name('users.show')->withHead(title: 'Fiche utilisateur');
    Route::post('/users/{user}/ban', [UserManagementController::class, 'ban'])->name('users.ban');

    // Local Tracks
    Route::get('/tracks', [ModerationLocalTrackController::class, 'index'])->name('tracks.index')->withHead(title: 'Gestionnaire de pistes');
    Route::delete('/tracks/{localTrack}', [ModerationLocalTrackController::class, 'destroy'])->name('tracks.destroy');
    Route::put('/tracks/{localTrack}', [ModerationLocalTrackController::class, 'update'])->name('tracks.update');

    // Track suggestions
    Route::get('/suggestions', [ModerationTrackSuggestionController::class, 'index'])->name('suggestions.index')->withHead(title: 'Suggestions de titres');
    Route::get('/suggestions/search', [ModerationTrackSuggestionController::class, 'search'])->name('suggestions.search')->middleware('throttle:track-suggestion-search');
    Route::post('/suggestions/{suggestion}/accept', [ModerationTrackSuggestionController::class, 'accept'])->name('suggestions.accept');
    Route::post('/suggestions/{suggestion}/reject', [ModerationTrackSuggestionController::class, 'reject'])->name('suggestions.reject');
    Route::post('/suggestions/{suggestion}/archive', [ModerationTrackSuggestionController::class, 'archive'])->name('suggestions.archive');
    Route::post('/suggestions/{suggestion}/rematch', [ModerationTrackSuggestionController::class, 'rematch'])->name('suggestions.rematch');

    // Track quality (downvotes, find rate)
    Route::get('/track-quality', [TrackQualityController::class, 'index'])->name('track-quality.index')->withHead(title: 'Pistes signalées');
    Route::post('/track-quality/{track}/dismiss', [TrackQualityController::class, 'dismiss'])->name('track-quality.dismiss');
    Route::delete('/track-quality/{track}', [TrackQualityController::class, 'destroy'])->name('track-quality.destroy');

    // Moderators management (admin only)
    Route::middleware('auth.administrator')->group(function () {
        Route::get('/moderators', [ModeratorController::class, 'index'])->name('moderators.index')->withHead(title: 'Modérateurs');
        Route::delete('/moderators/rooms/{room:id}/users/{user}', [ModeratorController::class, 'detachRoom'])->name('moderators.rooms.detach');
        Route::delete('/moderators/playlists/{playlist}/users/{user}', [ModeratorController::class, 'detachPlaylist'])->name('moderators.playlists.detach');
    });

});
