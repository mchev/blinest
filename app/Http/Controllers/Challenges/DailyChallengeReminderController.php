<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DailyChallengeReminderController extends Controller
{
    /**
     * Turn the daily reminder email on, in the language the player is using.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->user()->update(['daily_reminder_locale' => app()->getLocale()]);

        return back()->with('success', __('Daily reminder on'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->update(['daily_reminder_locale' => null]);

        return back()->with('success', __('Daily reminder off'));
    }

    /**
     * The link in the email: it works without signing in, the signature stands for the player.
     */
    public function unsubscribe(User $user): RedirectResponse
    {
        $user->update(['daily_reminder_locale' => null]);

        return redirect()->route('home')->with('success', __('Daily reminder off'));
    }
}
