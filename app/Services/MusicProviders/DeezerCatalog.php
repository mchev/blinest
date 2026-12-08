<?php

namespace App\Services\MusicProviders;

use App\Services\DTO\CatalogTrack;
use App\Services\MusicProviders\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Server-side Deezer catalogue lookups (search and track details) used by background jobs.
 *
 * Deezer allows 50 requests per 5 seconds per IP, and live game previews share that quota. To never get blocked:
 * - every call goes through a global budget shared by all workers and web requests (config track_suggestions.deezer),
 *   with a smaller sub-budget for background work so player searches keep their share;
 * - a quota error pauses every catalogue call for PAUSE_SECONDS;
 * - responses are cached for a day.
 *
 * Deezer answers quota errors with HTTP 200 and an error payload, so every response is inspected.
 */
class DeezerCatalog
{
    private const BASE_URL = 'https://api.deezer.com';

    private const CACHE_SECONDS = 86400;

    private const QUOTA_ERROR_CODE = 4;

    private const RATE_LIMITER_KEY = 'deezer-catalog';

    private const BACKGROUND_RATE_LIMITER_KEY = 'deezer-catalog-background';

    private const PAUSE_CACHE_KEY = 'deezer_catalog_paused_until';

    private const PAUSE_SECONDS = 60;

    /**
     * @return list<CatalogTrack>
     *
     * @throws ProviderException
     */
    public function search(string $query, int $limit = 10): array
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);

        if ($query === '') {
            return [];
        }

        $payload = Cache::remember(
            'deezer_catalog:search:'.md5(mb_strtolower($query).'|'.$limit),
            self::CACHE_SECONDS,
            fn () => $this->get('/search/track', ['q' => $query, 'limit' => $limit]),
        );

        return collect($payload['data'] ?? [])
            ->map(fn (array $track) => $this->toCatalogTrack($track))
            ->values()
            ->all();
    }

    /**
     * Full track details, including the release year.
     *
     * @throws ProviderException
     */
    public function find(string $id): ?CatalogTrack
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $payload = Cache::remember(
            'deezer_catalog:track:'.$id,
            self::CACHE_SECONDS,
            fn () => $this->get('/track/'.$id),
        );

        if (! isset($payload['id'])) {
            return null;
        }

        return $this->toCatalogTrack($payload);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws ProviderException
     */
    private function get(string $path, array $query = []): array
    {
        $this->acquireSlot();

        try {
            $response = $this->client()->get($path, $query);
        } catch (ConnectionException) {
            throw ProviderException::serviceUnavailable('deezer');
        }

        $payload = $response->json() ?? [];

        if ($this->isQuotaError($response, $payload)) {
            Cache::put(self::PAUSE_CACHE_KEY, now()->addSeconds(self::PAUSE_SECONDS)->getTimestamp(), self::PAUSE_SECONDS);

            throw ProviderException::quotaExceeded('deezer', now()->addSeconds(5)->toIso8601String());
        }

        if ($response->serverError()) {
            throw ProviderException::serviceUnavailable('deezer');
        }

        // Unknown ids come back as {"error": {...}}: treat them as "not found" and cache that answer.
        return isset($payload['error']) ? [] : $payload;
    }

    public function isPaused(): bool
    {
        return (int) Cache::get(self::PAUSE_CACHE_KEY, 0) > now()->getTimestamp();
    }

    /**
     * Waits (briefly) for a slot in the shared per-second budget.
     *
     * @throws ProviderException when Deezer is paused or the budget stays exhausted
     */
    private function acquireSlot(): void
    {
        $totalBudget = max(1, (int) config('track_suggestions.deezer.requests_per_second', 2));
        $backgroundBudget = max(1, min($totalBudget, (int) config('track_suggestions.deezer.background_requests_per_second', 1)));
        $isBackground = app()->runningInConsole();

        for ($attempt = 0; $attempt < 12; $attempt++) {
            if ($this->isPaused()) {
                throw ProviderException::quotaExceeded('deezer', now()->addSeconds(self::PAUSE_SECONDS)->toIso8601String());
            }

            $hasBackgroundSlot = ! $isBackground || ! RateLimiter::tooManyAttempts(self::BACKGROUND_RATE_LIMITER_KEY, $backgroundBudget);

            if ($hasBackgroundSlot && RateLimiter::attempt(self::RATE_LIMITER_KEY, $totalBudget, fn () => true, 1)) {
                if ($isBackground) {
                    RateLimiter::hit(self::BACKGROUND_RATE_LIMITER_KEY, 1);
                }

                return;
            }

            if (! $isBackground && $attempt >= 3) {
                break;
            }

            Sleep::for(250)->milliseconds();
        }

        throw ProviderException::serviceUnavailable('deezer');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isQuotaError(Response $response, array $payload): bool
    {
        return $response->status() === 429
            || (int) data_get($payload, 'error.code') === self::QUOTA_ERROR_CODE;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(6);
    }

    /**
     * @param  array<string, mixed>  $track
     */
    private function toCatalogTrack(array $track): CatalogTrack
    {
        $releaseDate = $track['release_date'] ?? data_get($track, 'album.release_date');

        return new CatalogTrack(
            provider: 'deezer',
            providerId: (string) $track['id'],
            providerUrl: $track['link'] ?? 'https://www.deezer.com/track/'.$track['id'],
            artistName: (string) data_get($track, 'artist.name', ''),
            trackName: (string) ($track['title_short'] ?? $track['title'] ?? ''),
            albumName: data_get($track, 'album.title'),
            artworkUrl: data_get($track, 'album.cover_medium'),
            popularity: (int) ($track['rank'] ?? 0),
            releaseYear: is_string($releaseDate) && preg_match('/^(\d{4})-/', $releaseDate, $match) && $match[1] !== '0000'
                ? (int) $match[1]
                : null,
            playable: (bool) ($track['readable'] ?? false) && filled($track['preview'] ?? null),
            previewUrl: $track['preview'] ?? null,
        );
    }
}
