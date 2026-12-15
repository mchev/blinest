<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AssistedAnswerTypes;
use App\Services\Chat\BannedUserMessageCleanupService;
use App\Services\Donations\DonationGoalService;
use App\Services\Donations\DonorPerkService;
use App\Services\RoundPlayerLevelService;
use App\Support\ClientIp;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Console\ClearCommand;
use Laravel\Horizon\Console\TerminateCommand;
use Mchev\Banhammer\Models\Ban;
use SocialiteProviders\Discord\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;

// use Illuminate\Support\Facades\Queue;
// use Illuminate\Queue\Events\JobFailed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        Model::unguard();

        $this->commands([
            ClearCommand::class,
            TerminateCommand::class,
        ]);

        // One instance per request (and per queued job): it remembers the player levels it already read.
        $this->app->scoped(RoundPlayerLevelService::class);
        $this->app->scoped(AssistedAnswerTypes::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Queue::failing(function (JobFailed $event) {
        //     // $event->connectionName
        //     // $event->job
        //     // $event->exception
        // });

        Carbon::setLocale(config('app.locale'));

        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('discord', Provider::class);
            $event->extendSocialite('deezer', \SocialiteProviders\Deezer\Provider::class);
            $event->extendSocialite('google', \SocialiteProviders\Google\Provider::class);
            $event->extendSocialite('facebook', \SocialiteProviders\Facebook\Provider::class);
        });

        $this->bootAuth();
        $this->bootRoute();
        $this->bootViews();
        $this->bootBanSideEffects();
    }

    public function bootBanSideEffects(): void
    {
        Ban::created(function (Ban $ban): void {
            $bannable = $ban->bannable;

            if (! $bannable instanceof User) {
                return;
            }

            app(BannedUserMessageCleanupService::class)->cleanup($bannable);
        });
    }

    public function bootAuth(): void
    {

        Gate::define('viewPulse', function (User $user) {
            return $user->isAdministrator();
        });

    }

    public function bootRoute(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: ClientIp::from($request));
        });

        // Named limiters get their own counter: plain "throttle:N,1" shares one counter per user across every route.
        RateLimiter::for('track-suggestion-search', fn (Request $request) => Limit::perMinute(60)->by('track-suggestion-search:'.($request->user()?->id ?: ClientIp::from($request))));

        RateLimiter::for('track-suggestions', fn (Request $request) => Limit::perMinute(6)->by('track-suggestions:'.($request->user()?->id ?: ClientIp::from($request))));

        RateLimiter::for('chat-messages', function (Request $request) {
            $user = $request->user();

            if ($user?->isAdministrator() || $user?->isPublicModerator()) {
                return Limit::none();
            }

            return Limit::perMinute((int) config('chat.moderation.rate_limit_per_minute', 15))
                ->by($user?->id ?: ClientIp::from($request));
        });

        RateLimiter::for('app-version', fn (Request $request) => Limit::perMinute(20)->by('app-version:'.($request->user()?->id ?: ClientIp::from($request))));

        RateLimiter::for('chat-sync', fn (Request $request) => Limit::perMinute(20)->by('chat-sync:'.($request->user()?->id ?: ClientIp::from($request))));
    }

    public function bootViews(): void
    {
        View::composer('app', function ($view): void {
            $donationGoal = app(DonationGoalService::class);
            $donorPerks = app(DonorPerkService::class);

            $user = auth()->user();

            // Moderators of public rooms keep the official rooms running: no ads for them.
            $serveAds = ! $donationGoal->shouldDisableAds()
                && ! $donorPerks->shouldDisableAdsForUser($user)
                && ! $user?->isPublicModerator();

            $view->with('serveAds', $serveAds);
        });
    }
}
