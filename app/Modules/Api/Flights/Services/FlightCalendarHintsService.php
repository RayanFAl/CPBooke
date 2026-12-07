<?php

namespace App\Modules\Api\Flights\Services;

use App\Modules\Api\Flights\Support\FlightCalendarHintsKey;
use Illuminate\Support\Carbon;

class FlightCalendarHintsService
{
    public function __construct(
        private readonly FlightCalendarHintsRepository $repository,
        private readonly FlightCacheSettings $cacheSettings,
    ) {}

    /**
     * Merge min-price hint after a successful search-cache write.
     *
     * @param  array<string, mixed>  $criteria  From FlightSearchCacheKey::normalize
     * @param  list<array<string, mixed>>  $cards
     */
    public function ingestFromSearchCacheWrite(array $criteria, array $cards): void
    {
        if (! (bool) config('flights.calendar_hints.enabled', true)) {
            return;
        }

        $date = (string) ($criteria['date'] ?? '');
        if ($date === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $min = $this->minPriceFromCards($cards);
        if ($min === null) {
            return;
        }

        $route = FlightCalendarHintsKey::normalizeRoute([
            'origin' => $criteria['origin'] ?? '',
            'destination' => $criteria['destination'] ?? '',
            'adults' => $criteria['adults'] ?? 1,
            'children' => $criteria['children'] ?? 0,
            'infants' => $criteria['infants'] ?? 0,
            'cabin_class' => $criteria['cabin_class'] ?? 'economy',
        ]);

        if ($route['origin'] === '' || $route['destination'] === '') {
            return;
        }

        $month = substr($date, 0, 7);
        $storageKey = FlightCalendarHintsKey::monthStorageKey($route['route_hash'], $month);
        $ttl = $this->cacheSettings->calendarTtlSeconds();
        $staleAfter = $this->cacheSettings->staleSeconds();
        $now = Carbon::now('UTC');

        $bucket = $this->repository->get($storageKey) ?? [
            'origin' => $route['origin'],
            'destination' => $route['destination'],
            'month' => $month,
            'currency' => $min['currency'],
            'route_key' => $route['route_key'],
            'days' => [],
        ];

        if (! is_array($bucket['days'] ?? null)) {
            $bucket['days'] = [];
        }

        $existing = is_array($bucket['days'][$date] ?? null) ? $bucket['days'][$date] : null;
        $shouldWrite = $this->shouldOverwrite($existing, $min['price'], $now, $staleAfter);

        if (! $shouldWrite) {
            return;
        }

        $bucket['days'][$date] = [
            'date' => $date,
            'min_price' => $min['price'],
            'currency' => $min['currency'],
            'trip_type' => (string) ($criteria['trip_type'] ?? 'oneway'),
            'sample_cache_key' => (string) ($criteria['cache_key'] ?? ''),
            'updated_at' => $now->toIso8601String(),
            'expires_at' => $now->copy()->addSeconds($ttl)->toIso8601String(),
            'source' => 'search_cache_write',
        ];
        $bucket['currency'] = $min['currency'];
        $bucket['origin'] = $route['origin'];
        $bucket['destination'] = $route['destination'];
        $bucket['month'] = $month;
        $bucket['route_key'] = $route['route_key'];

        $this->repository->put($storageKey, $bucket, $ttl);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    public function hintsForMonth(array $input): array
    {
        $route = FlightCalendarHintsKey::normalizeRoute($input);
        $month = FlightCalendarHintsKey::normalizeMonth((string) ($input['month'] ?? ''));

        if ($route['origin'] === '' || $route['destination'] === '') {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Invalid origin or destination.',
                'code' => 'validation_failed',
            ];
        }

        if ($month === '' || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'Invalid month. Use YYYY-MM.',
                'code' => 'validation_failed',
            ];
        }

        $storageKey = FlightCalendarHintsKey::monthStorageKey($route['route_hash'], $month);
        $bucket = $this->repository->get($storageKey);
        $daysMap = is_array($bucket['days'] ?? null) ? $bucket['days'] : [];
        $currency = is_string($bucket['currency'] ?? null) && $bucket['currency'] !== ''
            ? $bucket['currency']
            : 'LYD';
        $now = Carbon::now('UTC');

        $hints = [];
        foreach ($this->datesInMonth($month) as $date) {
            $entry = is_array($daysMap[$date] ?? null) ? $daysMap[$date] : null;
            if ($entry === null || ! $this->hintStillValid($entry, $now)) {
                $hints[$date] = null;
                continue;
            }
            $price = $entry['min_price'] ?? null;
            $hints[$date] = is_numeric($price) ? (float) $price : null;
            if (is_string($entry['currency'] ?? null) && $entry['currency'] !== '') {
                $currency = $entry['currency'];
            }
        }

        $ttl = $this->cacheSettings->calendarTtlSeconds();

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'origin' => $route['origin'],
                'destination' => $route['destination'],
                'month' => $month,
                'currency' => $currency,
                'hints' => $hints,
                'meta' => [
                    'ttl_seconds' => $ttl,
                    'stale_seconds' => $this->cacheSettings->staleSeconds(),
                    'cabin_class' => $route['cabin_class'],
                    'adults' => $route['adults'],
                    'children' => $route['children'],
                    'infants' => $route['infants'],
                    'updated_policy' => 'min_price_with_stale_overwrite',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $existing
     */
    private function shouldOverwrite(?array $existing, float $newPrice, Carbon $now, int $staleAfter): bool
    {
        if ($existing === null) {
            return true;
        }

        $oldPrice = isset($existing['min_price']) && is_numeric($existing['min_price'])
            ? (float) $existing['min_price']
            : null;

        if ($oldPrice === null) {
            return true;
        }

        if ($newPrice < $oldPrice) {
            return true;
        }

        if ($newPrice === $oldPrice) {
            // Refresh timestamps / TTL on equal price.
            return true;
        }

        // Higher price: only overwrite when existing hint is stale.
        $updatedAt = $existing['updated_at'] ?? null;
        if (! is_string($updatedAt) || $updatedAt === '') {
            return true;
        }

        try {
            $age = Carbon::parse($updatedAt)->diffInSeconds($now);

            return $age >= $staleAfter;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function hintStillValid(array $entry, Carbon $now): bool
    {
        $expiresAt = $entry['expires_at'] ?? null;
        if (! is_string($expiresAt) || $expiresAt === '') {
            return isset($entry['min_price']) && is_numeric($entry['min_price']);
        }
        try {
            return Carbon::parse($expiresAt)->greaterThan($now);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return array{price: float, currency: string}|null
     */
    private function minPriceFromCards(array $cards): ?array
    {
        $min = null;
        $currency = 'LYD';

        foreach ($cards as $card) {
            if (! is_array($card)) {
                continue;
            }
            $display = is_array($card['display'] ?? null) ? $card['display'] : [];
            $priceBlock = is_array($display['price'] ?? null) ? $display['price'] : [];
            $raw = $priceBlock['total']
                ?? $card['price']
                ?? null;
            if (! is_numeric($raw)) {
                continue;
            }
            $value = (float) $raw;
            if ($value <= 0) {
                continue;
            }
            if ($min === null || $value < $min) {
                $min = $value;
                $currency = (string) ($priceBlock['currency'] ?? $card['currency'] ?? $currency);
            }
        }

        if ($min === null) {
            return null;
        }

        return ['price' => $min, 'currency' => $currency !== '' ? $currency : 'LYD'];
    }

    /**
     * @return list<string>
     */
    private function datesInMonth(string $month): array
    {
        try {
            $start = Carbon::createFromFormat('Y-m', $month, 'UTC')->startOfMonth();
        } catch (\Throwable) {
            return [];
        }

        $days = $start->daysInMonth;
        $out = [];
        for ($d = 1; $d <= $days; $d++) {
            $out[] = sprintf('%s-%02d', $month, $d);
        }

        return $out;
    }
}
