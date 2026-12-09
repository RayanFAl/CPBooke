<?php

namespace App\Modules\Api\Flights\Services;

use App\Models\SystemSetting;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-overridable flight cache settings (stored in system_settings.metadata).
 */
class FlightCacheSettings
{
    public const META_KEY = 'flight_cache';

    public function calendarTtlSeconds(): int
    {
        return max(3_600, (int) ($this->stored()['calendar_ttl_seconds'] ?? $this->configCalendarTtl()));
    }

    public function searchTtlSeconds(): int
    {
        return max(300, (int) ($this->stored()['search_ttl_seconds'] ?? $this->configSearchTtl()));
    }

    public function staleSeconds(): int
    {
        return max(0, (int) ($this->stored()['stale_seconds'] ?? $this->configStale()));
    }

    public function freshSeconds(): int
    {
        $stored = $this->stored();
        if (array_key_exists('fresh_seconds', $stored)) {
            return max(60, min(86_400, (int) $stored['fresh_seconds']));
        }

        return max(0, (int) config('flights.fresh_seconds', 3600));
    }

    public function swrEnabled(): bool
    {
        $stored = $this->stored();
        if (array_key_exists('swr_enabled', $stored)) {
            return (bool) $stored['swr_enabled'];
        }

        return (bool) config('flights.swr_enabled', true);
    }

    public function asyncMissEnabled(): bool
    {
        $stored = $this->stored();
        if (array_key_exists('async_miss_enabled', $stored)) {
            return (bool) $stored['async_miss_enabled'];
        }

        return (bool) config('flights.async_miss_enabled', true);
    }

    public function asyncMissPollAfterMs(): int
    {
        $stored = $this->stored();
        if (array_key_exists('async_miss_poll_after_ms', $stored)) {
            return max(200, min(60_000, (int) $stored['async_miss_poll_after_ms']));
        }

        return max(0, (int) config('flights.async_miss_poll_after_ms', 1500));
    }

    /**
     * Admin override wins when set; otherwise env/config default.
     */
    public function warmEnabled(): bool
    {
        $stored = $this->stored();
        if (array_key_exists('warm_enabled', $stored)) {
            return (bool) $stored['warm_enabled'];
        }

        return (bool) config('flights.calendar_hints.warm_enabled', false);
    }

    public function warmDays(): int
    {
        $stored = $this->stored();
        if (array_key_exists('warm_days', $stored)) {
            return max(1, min(60, (int) $stored['warm_days']));
        }

        return max(1, min(60, (int) config('flights.calendar_hints.warm_days', 30)));
    }

    /**
     * Normalized warm route rows for jobs.
     *
     * @return list<array{origin: string, destination: string, adults: int, children: int, infants: int, cabin_class: string}>
     */
    public function warmRoutes(): array
    {
        return $this->parseWarmRoutes($this->warmRoutesRaw());
    }

    /**
     * Raw route tokens for the admin textarea (one MJI|TUN per line).
     *
     * @return list<string>
     */
    public function warmRoutesRaw(): array
    {
        $stored = $this->stored();
        if (array_key_exists('warm_routes', $stored) && is_array($stored['warm_routes'])) {
            return array_values(array_filter(array_map(
                static fn ($item): string => is_string($item) ? trim($item) : '',
                $stored['warm_routes'],
            )));
        }

        return $this->configWarmRouteTokens();
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $calendar = $this->calendarTtlSeconds();
        $search = $this->searchTtlSeconds();
        $stale = $this->staleSeconds();
        $stored = $this->stored();
        $warmEnabled = $this->warmEnabled();
        $warmDays = $this->warmDays();
        $fresh = $this->freshSeconds();
        $swrEnabled = $this->swrEnabled();
        $asyncMissEnabled = $this->asyncMissEnabled();
        $asyncMissPollMs = $this->asyncMissPollAfterMs();
        $warmRoutesRaw = $this->warmRoutesRaw();

        $flightStore = config('flights.cache_store');
        $cacheStore = ($flightStore === null || $flightStore === '')
            ? (string) config('cache.default', 'database')
            : (string) $flightStore;

        return [
            'calendar_ttl_seconds' => $calendar,
            'calendar_ttl_days' => max(1, (int) round($calendar / 86_400)),
            'calendar_ttl_label' => $this->formatDuration($calendar),
            'search_ttl_seconds' => $search,
            'search_ttl_hours' => max(1, (int) round($search / 3_600)),
            'search_ttl_label' => $this->formatDuration($search),
            'stale_seconds' => $stale,
            'stale_days' => max(1, (int) round(max(86_400, $stale) / 86_400)),
            'stale_label' => $this->formatDuration(max(60, $stale)),
            'source' => $stored === [] ? 'config' : 'admin',
            'fresh_seconds' => $fresh,
            'fresh_hours' => max(1, (int) round(max(3_600, $fresh) / 3_600)),
            'fresh_label' => $this->formatDuration(max(60, $fresh)),
            'swr_enabled' => $swrEnabled,
            'async_miss_enabled' => $asyncMissEnabled,
            'async_miss_poll_after_ms' => $asyncMissPollMs,
            'search_ttl_exceeds_fresh' => $search > $fresh,
            'warm_enabled' => $warmEnabled,
            'warm_days' => $warmDays,
            'warm_source' => array_key_exists('warm_enabled', $stored) ? 'admin' : 'config',
            'warm_routes' => $warmRoutesRaw,
            'warm_routes_text' => implode("\n", $warmRoutesRaw),
            'warm_routes_source' => array_key_exists('warm_routes', $stored) ? 'admin' : 'config',
            // Server infrastructure — display only (cannot safely switch from UI).
            'cache_store' => $cacheStore,
            'queue_connection' => (string) config('queue.default', 'database'),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function update(array $input, ?int $userId = null): array
    {
        $payload = $this->stored();

        if (array_key_exists('calendar_ttl_days', $input)) {
            $days = max(1, min(90, (int) $input['calendar_ttl_days']));
            $payload['calendar_ttl_seconds'] = $days * 86_400;
        }

        if (array_key_exists('search_ttl_hours', $input)) {
            $hours = max(1, min(72, (int) $input['search_ttl_hours']));
            $payload['search_ttl_seconds'] = $hours * 3_600;
        }

        if (array_key_exists('stale_days', $input)) {
            $staleDays = max(1, min(30, (int) $input['stale_days']));
            $payload['stale_seconds'] = $staleDays * 86_400;
        }

        if (array_key_exists('fresh_hours', $input)) {
            $hours = max(1, min(24, (int) $input['fresh_hours']));
            $payload['fresh_seconds'] = $hours * 3_600;
        } elseif (array_key_exists('fresh_seconds', $input)) {
            $payload['fresh_seconds'] = max(60, min(86_400, (int) $input['fresh_seconds']));
        }

        if (array_key_exists('swr_enabled', $input)) {
            $payload['swr_enabled'] = filter_var($input['swr_enabled'], FILTER_VALIDATE_BOOL);
        }

        if (array_key_exists('async_miss_enabled', $input)) {
            $payload['async_miss_enabled'] = filter_var($input['async_miss_enabled'], FILTER_VALIDATE_BOOL);
        }

        if (array_key_exists('async_miss_poll_after_ms', $input)) {
            $payload['async_miss_poll_after_ms'] = max(200, min(60_000, (int) $input['async_miss_poll_after_ms']));
        }

        if (array_key_exists('warm_enabled', $input)) {
            $payload['warm_enabled'] = filter_var($input['warm_enabled'], FILTER_VALIDATE_BOOL);
        }

        if (array_key_exists('warm_days', $input)) {
            $payload['warm_days'] = max(1, min(60, (int) $input['warm_days']));
        }

        if (array_key_exists('warm_routes_text', $input) || array_key_exists('warm_routes', $input)) {
            $raw = $input['warm_routes_text'] ?? $input['warm_routes'] ?? [];
            $payload['warm_routes'] = $this->normalizeWarmRouteTokens($raw);
        }

        $payload['calendar_ttl_seconds'] = (int) ($payload['calendar_ttl_seconds'] ?? $this->calendarTtlSeconds());
        $payload['search_ttl_seconds'] = (int) ($payload['search_ttl_seconds'] ?? $this->searchTtlSeconds());
        $payload['stale_seconds'] = (int) ($payload['stale_seconds'] ?? $this->staleSeconds());
        $payload['updated_at'] = now()->toIso8601String();
        $payload['updated_by_user_id'] = $userId;

        if (! Schema::hasTable('system_settings')) {
            return $this->snapshot();
        }

        $settings = SystemSetting::query()->first();
        if ($settings === null) {
            $settings = new SystemSetting(SystemSetting::defaultAttributes());
        }

        $metadata = is_array($settings->metadata) ? $settings->metadata : [];
        $metadata[self::META_KEY] = $payload;
        $settings->metadata = $metadata;
        if ($userId !== null) {
            $settings->updated_by_user_id = $userId;
        }
        $settings->save();

        app(SystemSettingsService::class)->forgetCache();

        return $this->snapshot();
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        if (! Schema::hasTable('system_settings')) {
            return [];
        }

        try {
            $settings = app(SystemSettingsService::class)->current();
            $metadata = is_array($settings->metadata) ? $settings->metadata : [];
            $stored = $metadata[self::META_KEY] ?? null;

            return is_array($stored) ? $stored : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function configWarmRouteTokens(): array
    {
        $raw = config('flights.calendar_hints.warm_routes', '[]');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        return $this->normalizeWarmRouteTokens($raw);
    }

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    private function normalizeWarmRouteTokens(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $token = strtoupper(trim(str_replace(' ', '', $item)));
                if ($token === '' || ! str_contains($token, '|')) {
                    continue;
                }
                $parts = explode('|', $token);
                if (count($parts) < 2) {
                    continue;
                }
                $origin = preg_replace('/[^A-Z]/', '', $parts[0]) ?? '';
                $destination = preg_replace('/[^A-Z]/', '', $parts[1]) ?? '';
                if (strlen($origin) !== 3 || strlen($destination) !== 3) {
                    continue;
                }
                $out[] = $origin.'|'.$destination;
                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            $origin = strtoupper(preg_replace('/[^A-Z]/', '', (string) ($item['origin'] ?? '')) ?? '');
            $destination = strtoupper(preg_replace('/[^A-Z]/', '', (string) ($item['destination'] ?? '')) ?? '');
            if (strlen($origin) !== 3 || strlen($destination) !== 3) {
                continue;
            }
            $out[] = $origin.'|'.$destination;
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  list<string>  $tokens
     * @return list<array{origin: string, destination: string, adults: int, children: int, infants: int, cabin_class: string}>
     */
    private function parseWarmRoutes(array $tokens): array
    {
        $defaults = [
            'adults' => (int) config('flights.calendar_hints.default_adults', 1),
            'children' => (int) config('flights.calendar_hints.default_children', 0),
            'infants' => (int) config('flights.calendar_hints.default_infants', 0),
            'cabin_class' => (string) config('flights.calendar_hints.default_cabin_class', 'economy'),
        ];

        $out = [];
        foreach ($tokens as $token) {
            $parts = explode('|', $token);
            if (count($parts) < 2) {
                continue;
            }
            $out[] = [
                'origin' => $parts[0],
                'destination' => $parts[1],
                ...$defaults,
            ];
        }

        return $out;
    }

    private function configCalendarTtl(): int
    {
        return max(60, (int) config('flights.calendar_hints.ttl_seconds', 1_209_600));
    }

    private function configSearchTtl(): int
    {
        return max(60, (int) config('flights.ttl_seconds', 21_600));
    }

    private function configStale(): int
    {
        return max(0, (int) config('flights.calendar_hints.stale_seconds', 86_400));
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds >= 86_400) {
            $days = (int) round($seconds / 86_400);

            return $days.' '.($days === 1 ? 'day' : 'days');
        }

        if ($seconds >= 3_600) {
            $hours = (int) round($seconds / 3_600);

            return $hours.' '.($hours === 1 ? 'hour' : 'hours');
        }

        $minutes = max(1, (int) round($seconds / 60));

        return $minutes.' '.($minutes === 1 ? 'minute' : 'minutes');
    }
}
