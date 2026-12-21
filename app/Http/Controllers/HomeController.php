<?php

namespace App\Http\Controllers;

use App\Console\Commands\WeeklyTopUsers;
use App\Seo\HomeHead;
use App\Seo\SeoLandingHtml;
use App\Services\Challenges\ChallengeTeaser;
use App\Services\Donations\DonationGoalService;
use App\Services\HomeCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function __construct(
        private HomeHead $homeHead,
        private HomeCatalogService $homeCatalog,
        private DonationGoalService $donationGoal,
        private SeoLandingHtml $seoLandingHtml,
        private ChallengeTeaser $challengeTeaser,
    ) {}

    public function index(Request $request)
    {
        // Later catalog pages are only loaded by the "load more" requests: a page opened directly starts from the first one.
        if (! $request->inertia() && $request->has('catalog')) {
            return redirect()->route('home', $request->except('catalog'), 301);
        }

        if ($request->filled('search')) {
            $this->homeHead->applyForSearch();

            return Inertia::render('Home/Index', [
                'filters' => fn () => $request->all('search'),
                'search_result' => fn () => $this->homeCatalog->searchRooms($request),
            ]);
        }

        $this->homeHead->apply();

        $this->seoLandingHtml->shareHome([
            'categories' => $this->homeCatalog->officialRoomsByCategory(),
        ]);

        return Inertia::render('Home/Index', [
            'filters' => fn () => $request->all('search'),
            'catalog' => fn () => $this->homeCatalog->resolveTab($request),
            'catalog_category_ids' => fn () => $this->homeCatalog->resolveCategoryIds($request),
            'catalog_category_id' => fn () => ($ids = $this->homeCatalog->resolveCategoryIds($request)) !== [] ? $ids[0] : null,
            'catalog_items' => Inertia::scroll(fn () => $this->homeCatalog->paginate($request)),
            'weekly_top_users' => fn () => $this->donationGoal->annotateSupporterStatus(
                Cache::get('weekly-top-10-users', []) ?? [],
            ),
            'weekly_rank' => fn () => $request->user()
                ? (Cache::get(WeeklyTopUsers::RANKS_CACHE_KEY, [])[$request->user()->id] ?? null)
                : null,
            'recent_rooms' => fn () => $this->homeCatalog->recentRooms($request->user()),
            'challenge_teaser' => Inertia::defer(fn () => $this->challengeTeaser->for($request->user())),
            'public_categories' => fn () => $this->homeCatalog->publicCategories(),
            'community_categories' => fn () => $this->homeCatalog->communityCategories(),
            'catalog_tab_player_counts' => fn () => $this->homeCatalog->catalogTabPlayerCounts(),
            'homepage_hidden_category_ids' => fn () => config('blinest.homepage_hidden_category_ids', []),
        ]);
    }
}
