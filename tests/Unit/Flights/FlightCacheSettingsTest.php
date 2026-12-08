<?php

namespace Tests\Unit\Flights;

use App\Models\SystemSetting;
use App\Models\User;
use App\Modules\Api\Flights\Services\FlightCacheSettings;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlightCacheSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'flights.ttl_seconds' => 21600,
            'flights.fresh_seconds' => 3600,
            'flights.swr_enabled' => true,
            'flights.async_miss_enabled' => true,
            'flights.async_miss_poll_after_ms' => 1500,
            'flights.calendar_hints.ttl_seconds' => 1_209_600,
            'flights.calendar_hints.stale_seconds' => 86_400,
        ]);
    }

    public function test_snapshot_falls_back_to_config_defaults(): void
    {
        $snapshot = app(FlightCacheSettings::class)->snapshot();

        $this->assertSame(1_209_600, $snapshot['calendar_ttl_seconds']);
        $this->assertSame(21600, $snapshot['search_ttl_seconds']);
        $this->assertSame(86_400, $snapshot['stale_seconds']);
        $this->assertSame('config', $snapshot['source']);
        $this->assertSame(3600, $snapshot['fresh_seconds']);
        $this->assertTrue($snapshot['swr_enabled']);
        $this->assertTrue($snapshot['async_miss_enabled']);
        $this->assertSame(1500, $snapshot['async_miss_poll_after_ms']);
        $this->assertTrue($snapshot['search_ttl_exceeds_fresh']);
    }

    public function test_update_persists_ttl_overrides_without_runtime_knobs(): void
    {
        $user = User::factory()->create();

        $snapshot = app(FlightCacheSettings::class)->update([
            'calendar_ttl_days' => 7,
            'search_ttl_hours' => 1,
            'stale_days' => 1,
        ], userId: $user->id);

        $this->assertSame(7 * 86_400, $snapshot['calendar_ttl_seconds']);
        $this->assertSame(1 * 3_600, $snapshot['search_ttl_seconds']);
        $this->assertSame(86_400, $snapshot['stale_seconds']);
        $this->assertSame('admin', $snapshot['source']);
        $this->assertFalse($snapshot['search_ttl_exceeds_fresh']);

        $settings = SystemSetting::query()->first();
        $this->assertNotNull($settings);
        $flightCache = $settings->metadata['flight_cache'] ?? [];
        $this->assertSame(7 * 86_400, $flightCache['calendar_ttl_seconds'] ?? null);
        $this->assertSame(1 * 3_600, $flightCache['search_ttl_seconds'] ?? null);
        $this->assertSame($user->id, $flightCache['updated_by_user_id'] ?? null);
        $this->assertArrayNotHasKey('fresh_seconds', $flightCache);
        $this->assertArrayNotHasKey('swr_enabled', $flightCache);
        $this->assertArrayNotHasKey('async_miss_enabled', $flightCache);
        $this->assertArrayNotHasKey('async_miss_poll_after_ms', $flightCache);
    }

    public function test_runtime_knobs_follow_live_config_after_admin_ttl_override(): void
    {
        app(FlightCacheSettings::class)->update([
            'calendar_ttl_days' => 14,
            'search_ttl_hours' => 12,
            'stale_days' => 1,
        ]);

        config([
            'flights.fresh_seconds' => 7200,
            'flights.swr_enabled' => false,
            'flights.async_miss_enabled' => false,
            'flights.async_miss_poll_after_ms' => 2000,
        ]);

        app(SystemSettingsService::class)->forgetCache();

        $snapshot = app(FlightCacheSettings::class)->snapshot();

        $this->assertSame(12 * 3_600, $snapshot['search_ttl_seconds']);
        $this->assertSame(7200, $snapshot['fresh_seconds']);
        $this->assertFalse($snapshot['swr_enabled']);
        $this->assertFalse($snapshot['async_miss_enabled']);
        $this->assertSame(2000, $snapshot['async_miss_poll_after_ms']);
        $this->assertTrue($snapshot['search_ttl_exceeds_fresh']);
    }

    public function test_update_clamps_ttl_day_and_hour_bounds(): void
    {
        $snapshot = app(FlightCacheSettings::class)->update([
            'calendar_ttl_days' => 999,
            'search_ttl_hours' => 0,
            'stale_days' => 99,
        ]);

        $this->assertSame(90 * 86_400, $snapshot['calendar_ttl_seconds']);
        $this->assertSame(1 * 3_600, $snapshot['search_ttl_seconds']);
        $this->assertSame(30 * 86_400, $snapshot['stale_seconds']);
    }
}
