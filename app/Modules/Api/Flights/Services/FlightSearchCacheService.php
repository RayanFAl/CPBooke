<?php

namespace App\Modules\Api\Flights\Services;

use App\Modules\Api\Flights\Jobs\RefreshFlightSearchCacheJob;
use App\Modules\Api\Flights\Support\FlightOfferCardMapper;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class FlightSearchCacheService
{
    public function __construct(
        private readonly FlightSearchCacheRepository $repository,
        private readonly AgencyFlightGateway $agency,
        private readonly FlightCalendarHintsService $calendarHints,
        private readonly FlightCacheSettings $cacheSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    public function searchCache(array $input): array
    {
        if (! (bool) config('flights.enabled', true)) {
            return $this->fillMiss(FlightSearchCacheKey::normalize($input), force: true);
        }

        $criteria = FlightSearchCacheKey::normalize($input);
        if ($criteria['origin'] === '' || $criteria['destination'] === '' || $criteria['date'] === '') {
            return [
                'ok' => false,
                'error' => 'Invalid origin, destination, or date.',
                'code' => 'validation_failed',
                'status' => 422,
            ];
        }

        $force = filter_var($input['force_refresh'] ?? false, FILTER_VALIDATE_BOOL);

        if (! $force) {
            $entry = $this->repository->get($criteria['storage_key']);
            if ($entry !== null && $this->isUsable($entry)) {
                $age = $this->ageSeconds($entry);
                $status = $this->statusForAge($age);
                $refreshing = false;

                if (
                    $status === 'stale'
                    && $this->cacheSettings->swrEnabled()
                    && $this->acquireRefreshLock($criteria['storage_key'])
                ) {
                    $refreshing = true;
                    $this->dispatchBackgroundFill($criteria, lockAlreadyAcquired: true);
                }

                // Hit path also seeds calendar hints (sync; no queue worker required).
                $this->safeIngestCalendarHints($criteria, array_values($entry['offers'] ?? []));

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $this->responsePayload($criteria, $entry, $status, $refreshing),
                ];
            }
        }

        return $this->fillMiss($criteria, force: $force);
    }

    /**
     * Background / forced refresh from agency; writes cache without returning booking uuids.
     *
     * @param  array<string, mixed>  $criteria  Normalized criteria (from FlightSearchCacheKey::normalize)
     * @return array{ok: bool, offers_count?: int, error?: string, code?: string}
     */
    public function refreshFromAgency(array $criteria): array
    {
        $lockKey = $criteria['storage_key'].':fill_lock';
        $lockTtl = max(10, (int) config('flights.lock_seconds', 30));
        // add() works on array/database/redis — Cache::lock is not available on array store (phpunit).
        if (! $this->repository->store()->add($lockKey, true, $lockTtl)) {
            return ['ok' => false, 'error' => 'Refresh already in progress.', 'code' => 'refresh_busy'];
        }

        try {
            $session = $this->agency->createSearchSession($criteria);
            if (! ($session['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'error' => $session['error'] ?? 'Agency search failed.',
                    'code' => $session['code'] ?? 'provider_unavailable',
                ];
            }

            $collected = $this->agency->collectOffers(
                (string) $session['search_uuid'],
                (bool) $criteria['is_roundtrip'],
                null,
                null,
                is_array($session['providers'] ?? null) ? $session['providers'] : [],
            );

            if (! ($collected['ok'] ?? false) || ($collected['offers'] ?? []) === []) {
                return [
                    'ok' => false,
                    'error' => $collected['error'] ?? 'No offers.',
                    'code' => $collected['code'] ?? 'provider_timeout',
                ];
            }

            $cards = FlightOfferCardMapper::mapMany(
                $collected['offers'],
                (bool) $criteria['is_roundtrip'],
            );

            if ($cards === []) {
                return ['ok' => false, 'error' => 'Offers could not be mapped.', 'code' => 'provider_unavailable'];
            }

            $this->storeCards($criteria, $cards);

            return ['ok' => true, 'offers_count' => count($cards)];
        } finally {
            $this->repository->store()->forget($lockKey);
            $this->releaseRefreshLock($criteria['storage_key']);
        }
    }

    /**
     * Cold / forced miss. Default path returns immediately (202 or stale 200)
     * and fills the cache via afterResponse so the mobile warm-wait (~4s) is
     * never blocked on a 45–55s agency collect.
     *
     * @param  array<string, mixed>  $criteria
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    private function fillMiss(array $criteria, bool $force): array
    {
        if (! $this->cacheSettings->asyncMissEnabled()) {
            return $this->fillMissSynchronously($criteria);
        }

        // Queue/console jobs (warm, artisan fill) cannot rely on afterResponse — fill inline.
        if ($this->mustFillInline()) {
            return $this->fillMissSynchronously($criteria);
        }

        $this->dispatchBackgroundFill($criteria);

        // force_refresh with a still-usable entry → paint it + SWR refresh.
        if ($force) {
            $entry = $this->repository->get($criteria['storage_key']);
            if ($entry !== null && $this->isUsable($entry)) {
                $age = $this->ageSeconds($entry);

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $this->responsePayload(
                        $criteria,
                        $entry,
                        $this->statusForAge($age),
                        true,
                    ),
                ];
            }
        }

        return [
            'ok' => true,
            'status' => 202,
            'data' => $this->asyncMissPayload($criteria),
        ];
    }

    /**
     * Legacy blocking fill — kept for tests / emergency sync mode.
     *
     * @param  array<string, mixed>  $criteria
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    private function fillMissSynchronously(array $criteria): array
    {
        $result = $this->refreshFromAgency($criteria);
        if (! ($result['ok'] ?? false)) {
            $code = $result['code'] ?? 'provider_unavailable';
            $status = match ($code) {
                'provider_timeout' => 504,
                'provider_not_configured' => 503,
                default => 502,
            };

            return [
                'ok' => false,
                'status' => $status,
                'error' => $result['error'] ?? 'Flight search failed.',
                'code' => $code,
            ];
        }

        $entry = $this->repository->get($criteria['storage_key']);
        if ($entry === null) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => 'Cache write failed after agency fill.',
                'code' => 'provider_unavailable',
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => $this->responsePayload($criteria, $entry, 'fresh', false),
        ];
    }

    /**
     * Run agency fill after the HTTP response is sent (contract: afterResponse).
     *
     * Also enqueue a durable job when the queue driver is not sync. Some hosts
     * kill PHP after the response before afterResponse finishes; the calendar
     * page / queue:work can still complete the cache write.
     *
     * Nested queue/console callers use mustFillInline().
     *
     * @param  array<string, mixed>  $criteria
     */
    private function dispatchBackgroundFill(array $criteria, bool $lockAlreadyAcquired = false): void
    {
        if (! $lockAlreadyAcquired && ! $this->acquireRefreshLock($criteria['storage_key'])) {
            return;
        }

        $cacheKey = $criteria['cache_key'] ?? null;
        $via = ['after_response'];

        try {
            dispatch(function () use ($criteria, $cacheKey): void {
                try {
                    app(FlightSearchCacheService::class)->refreshFromAgency($criteria);
                } catch (Throwable $e) {
                    Log::warning('flights.cache.background_fill_failed', [
                        'cache_key' => $cacheKey,
                        'message' => $e->getMessage(),
                    ]);
                }
            })->afterResponse();

            $connection = strtolower((string) config('queue.default', 'sync'));
            if ($connection !== '' && $connection !== 'sync') {
                RefreshFlightSearchCacheJob::dispatch($criteria)->onConnection($connection);
                $via[] = 'queue:'.$connection;
            }

            Log::info('flights.cache.async_miss_scheduled', [
                'cache_key' => $cacheKey,
                'via' => implode('+', $via),
            ]);
        } catch (Throwable $e) {
            $this->releaseRefreshLock($criteria['storage_key']);
            Log::warning('flights.cache.async_miss_dispatch_failed', [
                'cache_key' => $cacheKey,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Queue workers / artisan commands have no HTTP terminate → afterResponse never runs.
     */
    private function mustFillInline(): bool
    {
        if (! app()->runningInConsole()) {
            return false;
        }

        // PHPUnit HTTP tests still report runningInConsole=true, but Kernel::terminate
        // runs afterResponse — keep the async 202 path in Feature tests.
        return ! app()->environment('testing');
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    private function asyncMissPayload(array $criteria): array
    {
        $pollAfter = max(200, $this->cacheSettings->asyncMissPollAfterMs());

        return [
            'cache' => [
                'status' => 'miss',
                'cache_key' => $criteria['cache_key'],
                'cached_at' => null,
                'expires_at' => null,
                'refreshing' => true,
                'search_id' => $this->searchIdFor($criteria),
                'poll_after_ms' => $pollAfter,
                'age_seconds' => null,
            ],
            'offers' => [],
            'booking' => [
                'session_usable' => false,
                'next' => 'poll',
                'message' => 'Background fill started — retry POST search-cache or poll when ready',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    private function searchIdFor(array $criteria): string
    {
        return 'fsc_'.substr(hash('sha256', (string) $criteria['cache_key']), 0, 26);
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @param  list<array<string, mixed>>  $cards
     */
    private function storeCards(array $criteria, array $cards): void
    {
        $now = Carbon::now('UTC');
        $ttl = $this->cacheSettings->searchTtlSeconds();
        $entry = [
            'cache_key' => $criteria['cache_key'],
            'cached_at' => $now->toIso8601String(),
            'expires_at' => $now->copy()->addSeconds($ttl)->toIso8601String(),
            'trip_type' => $criteria['trip_type'],
            'offers' => $cards,
            'refreshing_since' => null,
        ];

        $this->repository->put($criteria['storage_key'], $entry, $ttl);
        $this->safeIngestCalendarHints($criteria, $cards);
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @param  list<array<string, mixed>>  $cards
     */
    private function safeIngestCalendarHints(array $criteria, array $cards): void
    {
        if ($cards === []) {
            return;
        }

        try {
            $this->calendarHints->ingestFromSearchCacheWrite($criteria, $cards);
        } catch (Throwable $e) {
            Log::warning('flights.calendar_hints.sync_ingest_failed', [
                'cache_key' => $criteria['cache_key'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function responsePayload(array $criteria, array $entry, string $status, bool $refreshing): array
    {
        $age = $this->ageSeconds($entry);

        return [
            'cache' => [
                'status' => $status,
                'cache_key' => $criteria['cache_key'],
                'cached_at' => $entry['cached_at'] ?? null,
                'expires_at' => $entry['expires_at'] ?? null,
                'refreshing' => $refreshing,
                'age_seconds' => $age,
            ],
            'offers' => array_values($entry['offers'] ?? []),
            'booking' => [
                'session_usable' => false,
                'next' => 'ensure-session',
                'message' => (string) config(
                    'flights.booking.message',
                    'Call POST /flights/ensure-session before select/price',
                ),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isUsable(array $entry): bool
    {
        $expiresAt = $entry['expires_at'] ?? null;
        if (! is_string($expiresAt) || $expiresAt === '') {
            return false;
        }
        try {
            return Carbon::parse($expiresAt)->isFuture()
                && is_array($entry['offers'] ?? null)
                && ($entry['offers'] ?? []) !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function ageSeconds(array $entry): int
    {
        $cachedAt = $entry['cached_at'] ?? null;
        if (! is_string($cachedAt) || $cachedAt === '') {
            return 0;
        }
        try {
            return max(0, Carbon::parse($cachedAt)->diffInSeconds(Carbon::now('UTC')));
        } catch (\Throwable) {
            return 0;
        }
    }

    private function statusForAge(int $age): string
    {
        $fresh = max(0, $this->cacheSettings->freshSeconds());

        return $age < $fresh ? 'fresh' : 'stale';
    }

    private function acquireRefreshLock(string $storageKey): bool
    {
        $key = $storageKey.':swr';
        $ttl = max(10, (int) config('flights.lock_seconds', 30));

        return $this->repository->store()->add($key, true, $ttl);
    }

    private function releaseRefreshLock(string $storageKey): void
    {
        $this->repository->store()->forget($storageKey.':swr');
    }
}
