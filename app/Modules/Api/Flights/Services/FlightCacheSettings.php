<?php

namespace App\Modules\Api\Flights\Services;

use App\Models\SystemSetting;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-overridable flight cache TTLs (stored in system_settings.metadata).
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

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $calendar = $this->calendarTtlSeconds();
        $search = $this->searchTtlSeconds();
        $stale = $this->staleSeconds();
        $stored = $this->stored();

        // Runtime knobs stay env/config-only (not persisted by admin TTL overrides).
        $fresh = max(0, (int) config('flights.fresh_seconds', 3600));
        $swrEnabled = (bool) config('flights.swr_enabled', true);
        $asyncMissEnabled = (bool) config('flights.async_miss_enabled', true);
        $asyncMissPollMs = max(0, (int) config('flights.async_miss_poll_after_ms', 1500));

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
            'fresh_label' => $this->formatDuration(max(60, $fresh)),
            'swr_enabled' => $swrEnabled,
            'async_miss_enabled' => $asyncMissEnabled,
            'async_miss_poll_after_ms' => $asyncMissPollMs,
            'search_ttl_exceeds_fresh' => $search > $fresh,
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
