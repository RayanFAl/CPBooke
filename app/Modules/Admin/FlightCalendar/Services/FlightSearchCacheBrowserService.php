<?php

namespace App\Modules\Admin\FlightCalendar\Services;

use App\Modules\Api\Flights\Services\FlightCacheSettings;
use App\Modules\Api\Flights\Services\FlightSearchCacheRepository;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FlightSearchCacheBrowserService
{
    public function __construct(
        private readonly FlightSearchCacheRepository $repository,
        private readonly FlightSearchCacheService $searchCache,
        private readonly FlightCacheSettings $cacheSettings,
    ) {}

    /**
     * @return array{
     *   supported: bool,
     *   store: string,
     *   total: int,
     *   entries: list<array<string, mixed>>,
     *   message: string|null
     * }
     */
    public function list(?string $q = null, int $limit = 100): array
    {
        $store = (string) (config('flights.cache_store') ?: config('cache.default'));
        $limit = max(1, min(300, $limit));

        if ($store !== 'database' || ! Schema::hasTable('cache')) {
            return [
                'supported' => false,
                'store' => $store,
                'total' => 0,
                'entries' => [],
                'message' => 'Listing works when CACHE_STORE / flight cache store is database. Current: '.$store,
            ];
        }

        $prefix = (string) Cache::getPrefix();
        $keyPrefix = $prefix.rtrim((string) config('flights.cache_key_prefix', 'flight_search_cache:v1'), ':').':';

        $query = DB::table('cache')
            ->where('key', 'like', $keyPrefix.'%')
            ->where('key', 'not like', '%:swr')
            ->where('key', 'not like', '%:fill_lock')
            ->orderByDesc('expiration');

        $rows = $query->get(['key', 'value', 'expiration']);
        $freshSeconds = $this->cacheSettings->freshSeconds();
        $now = Carbon::now('UTC');
        $needle = $q !== null ? strtoupper(trim($q)) : '';

        $entries = [];
        foreach ($rows as $row) {
            $entry = @unserialize((string) $row->value);
            if (! is_array($entry)) {
                continue;
            }

            $cacheKey = (string) ($entry['cache_key'] ?? '');
            if ($cacheKey === '') {
                continue;
            }

            if ($needle !== '' && ! str_contains(strtoupper($cacheKey), $needle)) {
                continue;
            }

            $parts = explode('|', $cacheKey);
            $offers = is_array($entry['offers'] ?? null) ? $entry['offers'] : [];
            $cachedAt = isset($entry['cached_at']) ? Carbon::parse((string) $entry['cached_at'], 'UTC') : null;
            $expiresAt = isset($entry['expires_at']) ? Carbon::parse((string) $entry['expires_at'], 'UTC') : null;
            if ($expiresAt === null && is_numeric($row->expiration)) {
                $expiresAt = Carbon::createFromTimestamp((int) $row->expiration, 'UTC');
            }

            $ageSeconds = $cachedAt ? max(0, $cachedAt->diffInSeconds($now)) : null;
            $status = 'unknown';
            if ($expiresAt !== null && $expiresAt->lte($now)) {
                $status = 'expired';
            } elseif ($ageSeconds !== null) {
                $status = $ageSeconds < $freshSeconds ? 'fresh' : 'stale';
            }

            $entries[] = [
                'cache_key' => $cacheKey,
                'storage_key' => $this->storageKeyFromDbKey((string) $row->key, $prefix),
                'origin' => $parts[0] ?? '',
                'destination' => $parts[1] ?? '',
                'date' => $parts[2] ?? '',
                'return_date' => $parts[3] ?? '',
                'adults' => (int) ($parts[4] ?? 1),
                'children' => (int) ($parts[5] ?? 0),
                'infants' => (int) ($parts[6] ?? 0),
                'cabin_class' => $parts[7] ?? 'economy',
                'trip_type' => (string) ($entry['trip_type'] ?? (($parts[3] ?? '') !== '' ? 'roundtrip' : 'oneway')),
                'offers_count' => count($offers),
                'cached_at' => $cachedAt?->toIso8601String(),
                'expires_at' => $expiresAt?->toIso8601String(),
                'age_seconds' => $ageSeconds,
                'age_label' => $this->formatAge($ageSeconds),
                'status' => $status,
            ];
        }

        $total = count($entries);
        $entries = array_slice($entries, 0, $limit);

        return [
            'supported' => true,
            'store' => $store,
            'total' => $total,
            'entries' => $entries,
            'message' => null,
        ];
    }

    /**
     * @return array{ok: bool, message: string, offers_count?: int}
     */
    public function refresh(string $cacheKey): array
    {
        $criteria = $this->criteriaFromCacheKey($cacheKey);
        if ($criteria === null) {
            return ['ok' => false, 'message' => 'Invalid cache key.'];
        }

        @set_time_limit(180);
        $result = $this->searchCache->refreshFromAgency($criteria);

        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => (string) ($result['error'] ?? 'Refresh failed.'),
            ];
        }

        return [
            'ok' => true,
            'message' => 'Refreshed '.$criteria['cache_key'].' ('.(int) ($result['offers_count'] ?? 0).' offers).',
            'offers_count' => (int) ($result['offers_count'] ?? 0),
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function forget(string $cacheKey): array
    {
        $criteria = $this->criteriaFromCacheKey($cacheKey);
        if ($criteria === null) {
            return ['ok' => false, 'message' => 'Invalid cache key.'];
        }

        $this->repository->forget($criteria['storage_key']);
        $this->repository->store()->forget($criteria['storage_key'].':swr');
        $this->repository->store()->forget($criteria['storage_key'].':fill_lock');

        return [
            'ok' => true,
            'message' => 'Deleted '.$criteria['cache_key'].' from search cache.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function criteriaFromCacheKey(string $cacheKey): ?array
    {
        $cacheKey = trim($cacheKey);
        $parts = explode('|', $cacheKey);
        if (count($parts) < 8) {
            return null;
        }

        return FlightSearchCacheKey::normalize([
            'origin' => $parts[0],
            'destination' => $parts[1],
            'date' => $parts[2],
            'return_date' => $parts[3],
            'adults' => (int) $parts[4],
            'children' => (int) $parts[5],
            'infants' => (int) $parts[6],
            'cabin_class' => $parts[7],
        ]);
    }

    private function storageKeyFromDbKey(string $dbKey, string $prefix): string
    {
        if ($prefix !== '' && str_starts_with($dbKey, $prefix)) {
            return substr($dbKey, strlen($prefix));
        }

        return $dbKey;
    }

    private function formatAge(?int $ageSeconds): string
    {
        if ($ageSeconds === null) {
            return '—';
        }
        if ($ageSeconds < 60) {
            return $ageSeconds.'s';
        }
        if ($ageSeconds < 3600) {
            return (int) floor($ageSeconds / 60).'m';
        }

        $hours = (int) floor($ageSeconds / 3600);
        $mins = (int) floor(($ageSeconds % 3600) / 60);

        return $mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h";
    }
}
