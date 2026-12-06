<?php

namespace App\Modules\Api\Flights\Services;

use App\Modules\Api\Flights\Jobs\RefreshFlightSearchCacheJob;
use App\Modules\Api\Flights\Support\FlightOfferCardMapper;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Support\Carbon;

class FlightSearchCacheService
{
    public function __construct(
        private readonly FlightSearchCacheRepository $repository,
        private readonly AgencyFlightGateway $agency,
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
                    && (bool) config('flights.swr_enabled', true)
                    && $this->acquireRefreshLock($criteria['storage_key'])
                ) {
                    $refreshing = true;
                    RefreshFlightSearchCacheJob::dispatch($criteria);
                }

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
     * @param  array<string, mixed>  $criteria
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    private function fillMiss(array $criteria, bool $force): array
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
     * @param  array<string, mixed>  $criteria
     * @param  list<array<string, mixed>>  $cards
     */
    private function storeCards(array $criteria, array $cards): void
    {
        $now = Carbon::now('UTC');
        $ttl = max(60, (int) config('flights.ttl_seconds', 3600));
        $entry = [
            'cache_key' => $criteria['cache_key'],
            'cached_at' => $now->toIso8601String(),
            'expires_at' => $now->copy()->addSeconds($ttl)->toIso8601String(),
            'trip_type' => $criteria['trip_type'],
            'offers' => $cards,
            'refreshing_since' => null,
        ];

        $this->repository->put($criteria['storage_key'], $entry, $ttl);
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
        $fresh = max(0, (int) config('flights.fresh_seconds', 900));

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
