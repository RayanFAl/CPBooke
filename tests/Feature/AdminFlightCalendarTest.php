<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Modules\Admin\FlightCalendar\Jobs\FillFlightCalendarDayJob;
use App\Modules\Api\Flights\Jobs\WarmFlightCalendarHintsJob;
use App\Modules\Api\Flights\Services\FlightCacheSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminFlightCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAirports();
        config([
            'flights.ttl_seconds' => 21600,
            'flights.fresh_seconds' => 3600,
            'flights.swr_enabled' => true,
            'flights.async_miss_enabled' => true,
            'flights.async_miss_poll_after_ms' => 1500,
            'flights.calendar_hints.ttl_seconds' => 1_209_600,
            'flights.calendar_hints.stale_seconds' => 86_400,
            'queue.default' => 'database',
        ]);
    }

    public function test_guest_cannot_view_flight_calendar(): void
    {
        $this->get(route('admin.flight-calendar.index', absolute: false))
            ->assertRedirect();
    }

    public function test_admin_without_settings_permission_cannot_view_flight_calendar(): void
    {
        $admin = $this->makeAdmin('support_agent');

        $this->actingAs($admin)
            ->get(route('admin.flight-calendar.index', absolute: false))
            ->assertForbidden();
    }

    public function test_authorized_admin_can_view_flight_calendar_index(): void
    {
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->get(route('admin.flight-calendar.index', [
                'origin' => 'MJI',
                'destination' => 'TUN',
                'month' => '2026-12',
            ], absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/flight-calendar/pages/Index', false)
                ->where('filters.origin', 'MJI')
                ->where('filters.destination', 'TUN')
                ->where('filters.month', '2026-12')
                ->has('days')
                ->has('stats')
                ->has('cacheInfo')
                ->where('cacheInfo.fresh_seconds', 3600)
                ->where('cacheInfo.swr_enabled', true)
                ->where('cacheInfo.async_miss_enabled', true)
                ->where('cacheInfo.async_miss_poll_after_ms', 1500)
                ->where('cacheInfo.search_ttl_exceeds_fresh', true)
                ->has('queue'));
    }

    public function test_fill_queues_day_jobs_for_authorized_admin(): void
    {
        Queue::fake();
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.fill', absolute: false), [
                'origin' => 'MJI',
                'destination' => 'TUN',
                'month' => '2026-12',
                'cabin_class' => 'economy',
                'adults' => 1,
                'delay' => 5,
                'skip_existing' => true,
                'from_day' => 1,
                'to_day' => 2,
            ])
            ->assertRedirect(route('admin.flight-calendar.index', [
                'origin' => 'MJI',
                'destination' => 'TUN',
                'month' => '2026-12',
                'cabin_class' => 'economy',
                'adults' => 1,
            ], absolute: false));

        Queue::assertPushed(FillFlightCalendarDayJob::class, 2);
    }

    public function test_fill_validates_required_fields(): void
    {
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.fill', absolute: false), [
                'origin' => 'MJI',
                'destination' => 'MJI',
                'month' => 'bad',
                'cabin_class' => 'economy',
                'adults' => 1,
            ])
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHasErrors(['destination', 'month']);
    }

    public function test_unauthorized_admin_cannot_fill_calendar(): void
    {
        Queue::fake();
        $admin = $this->makeAdmin('support_agent');

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.fill', absolute: false), [
                'origin' => 'MJI',
                'destination' => 'TUN',
                'month' => '2026-12',
                'cabin_class' => 'economy',
                'adults' => 1,
            ])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_cache_settings_update_persists_admin_overrides(): void
    {
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.cache-settings', absolute: false), [
                'calendar_ttl_days' => 10,
                'search_ttl_hours' => 8,
                'stale_days' => 2,
                'fresh_hours' => 2,
                'swr_enabled' => false,
                'async_miss_enabled' => false,
                'async_miss_poll_after_ms' => 3000,
                'warm_enabled' => true,
                'warm_days' => 21,
                'warm_routes_text' => "MJI|TUN\nMJI|IST",
            ])
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHas('success');

        $snapshot = app(FlightCacheSettings::class)->snapshot();
        $this->assertSame(10 * 86_400, $snapshot['calendar_ttl_seconds']);
        $this->assertSame(8 * 3_600, $snapshot['search_ttl_seconds']);
        $this->assertSame(2 * 86_400, $snapshot['stale_seconds']);
        $this->assertSame('admin', $snapshot['source']);
        $this->assertSame(7200, $snapshot['fresh_seconds']);
        $this->assertFalse($snapshot['swr_enabled']);
        $this->assertFalse($snapshot['async_miss_enabled']);
        $this->assertSame(3000, $snapshot['async_miss_poll_after_ms']);
        $this->assertTrue($snapshot['search_ttl_exceeds_fresh']);
        $this->assertTrue($snapshot['warm_enabled']);
        $this->assertSame(21, $snapshot['warm_days']);
        $this->assertSame('admin', $snapshot['warm_source']);
        $this->assertSame(['MJI|TUN', 'MJI|IST'], $snapshot['warm_routes']);

        $settings = SystemSetting::query()->first();
        $this->assertNotNull($settings);
        $this->assertSame(10 * 86_400, $settings->metadata['flight_cache']['calendar_ttl_seconds'] ?? null);
        $this->assertTrue($settings->metadata['flight_cache']['warm_enabled'] ?? false);
        $this->assertSame(21, $settings->metadata['flight_cache']['warm_days'] ?? null);
        $this->assertSame(7200, $settings->metadata['flight_cache']['fresh_seconds'] ?? null);
        $this->assertFalse($settings->metadata['flight_cache']['swr_enabled'] ?? true);
        $this->assertFalse($settings->metadata['flight_cache']['async_miss_enabled'] ?? true);
    }

    public function test_warm_now_queues_job_when_warm_enabled(): void
    {
        Queue::fake();
        $admin = $this->makeAdmin('super_admin');

        app(FlightCacheSettings::class)->update([
            'warm_enabled' => true,
            'warm_days' => 14,
        ], $admin->id);

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.warm-now', absolute: false))
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHas('success');

        Queue::assertPushed(WarmFlightCalendarHintsJob::class);
    }

    public function test_warm_now_requires_warm_enabled(): void
    {
        Queue::fake();
        $admin = $this->makeAdmin('super_admin');

        config(['flights.calendar_hints.warm_enabled' => false]);
        app(FlightCacheSettings::class)->update(['warm_enabled' => false], $admin->id);

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.warm-now', absolute: false))
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHas('success', 'Turn on nightly warm in Cache settings first, then try again.');

        Queue::assertNothingPushed();
    }

    public function test_cache_settings_validation_rejects_out_of_range_values(): void
    {
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.cache-settings', absolute: false), [
                'calendar_ttl_days' => 0,
                'search_ttl_hours' => 100,
                'stale_days' => 0,
                'fresh_hours' => 0,
            ])
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHasErrors(['calendar_ttl_days', 'search_ttl_hours', 'stale_days', 'fresh_hours']);
    }

    public function test_run_queue_reports_empty_when_no_pending_jobs(): void
    {
        $admin = $this->makeAdmin('super_admin');

        $this->actingAs($admin)
            ->from(route('admin.flight-calendar.index', absolute: false))
            ->post(route('admin.flight-calendar.run-queue', absolute: false), [
                'force' => true,
                'max_time' => 60,
            ])
            ->assertRedirect(route('admin.flight-calendar.index', absolute: false))
            ->assertSessionHas('success', 'Queue is empty — nothing to run.');
    }

    public function test_unauthorized_admin_cannot_run_queue_or_update_cache_settings(): void
    {
        $admin = $this->makeAdmin('support_agent');

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.run-queue', absolute: false), ['force' => true])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.cache-settings', absolute: false), [
                'calendar_ttl_days' => 14,
                'search_ttl_hours' => 6,
                'stale_days' => 1,
                'fresh_hours' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.warm-now', absolute: false))
            ->assertForbidden();
    }

    public function test_authorized_admin_can_view_search_cache_browser(): void
    {
        config([
            'cache.default' => 'database',
            'flights.cache_store' => 'database',
        ]);

        $admin = $this->makeAdmin('super_admin');

        $criteria = \App\Modules\Api\Flights\Support\FlightSearchCacheKey::normalize([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-17',
            'return_date' => '2026-12-18',
            'adults' => 1,
            'cabin_class' => 'economy',
        ]);

        app(\App\Modules\Api\Flights\Services\FlightSearchCacheRepository::class)->put(
            $criteria['storage_key'],
            [
                'cache_key' => $criteria['cache_key'],
                'cached_at' => now('UTC')->toIso8601String(),
                'expires_at' => now('UTC')->addHours(6)->toIso8601String(),
                'trip_type' => 'roundtrip',
                'offers' => [['id' => 'demo']],
                'refreshing_since' => null,
            ],
            21600,
        );

        $this->actingAs($admin)
            ->get(route('admin.flight-calendar.search-cache', ['q' => 'MJI|TUN'], absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/flight-calendar/pages/SearchCache', false)
                ->where('filters.q', 'MJI|TUN')
                ->where('listing.supported', true)
                ->has('listing.entries', 1)
                ->where('listing.entries.0.cache_key', $criteria['cache_key'])
                ->where('listing.entries.0.offers_count', 1));
    }

    public function test_authorized_admin_can_forget_search_cache_entry(): void
    {
        config([
            'cache.default' => 'database',
            'flights.cache_store' => 'database',
        ]);

        $admin = $this->makeAdmin('super_admin');

        $criteria = \App\Modules\Api\Flights\Support\FlightSearchCacheKey::normalize([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-17',
            'return_date' => '2026-12-18',
            'adults' => 1,
            'cabin_class' => 'economy',
        ]);

        $repo = app(\App\Modules\Api\Flights\Services\FlightSearchCacheRepository::class);
        $repo->put(
            $criteria['storage_key'],
            [
                'cache_key' => $criteria['cache_key'],
                'cached_at' => now('UTC')->toIso8601String(),
                'expires_at' => now('UTC')->addHours(6)->toIso8601String(),
                'trip_type' => 'roundtrip',
                'offers' => [['id' => 'demo']],
                'refreshing_since' => null,
            ],
            21600,
        );

        $this->actingAs($admin)
            ->post(route('admin.flight-calendar.search-cache.forget', absolute: false), [
                'cache_key' => $criteria['cache_key'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($repo->get($criteria['storage_key']));
    }

    private function makeAdmin(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $user->syncRolesByName([$role]);

        return $user;
    }

    private function seedAirports(): void
    {
        foreach ([
            ['iata_code' => 'MJI', 'icao_code' => 'HLLM', 'name_en' => 'Mitiga International Airport', 'city_en' => 'Tripoli', 'country_iso2' => 'LY', 'country_name_en' => 'Libya', 'type' => 'medium_airport'],
            ['iata_code' => 'TUN', 'icao_code' => 'DTTA', 'name_en' => 'Tunis Carthage International Airport', 'city_en' => 'Tunis', 'country_iso2' => 'TN', 'country_name_en' => 'Tunisia', 'type' => 'large_airport'],
            ['iata_code' => 'IST', 'icao_code' => 'LTFM', 'name_en' => 'Istanbul Airport', 'city_en' => 'Istanbul', 'country_iso2' => 'TR', 'country_name_en' => 'Turkey', 'type' => 'large_airport'],
        ] as $airport) {
            DB::table('booknow_airports')->insert($airport);
        }
    }
}
