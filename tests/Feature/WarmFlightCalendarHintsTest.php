<?php

namespace Tests\Feature;

use App\Modules\Api\Flights\Jobs\WarmFlightCalendarHintsDayJob;
use App\Modules\Api\Flights\Jobs\WarmFlightCalendarHintsJob;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class WarmFlightCalendarHintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_warm_job_does_nothing_when_warm_enabled_is_false(): void
    {
        Queue::fake();
        config([
            'flights.calendar_hints.warm_enabled' => false,
            'flights.calendar_hints.warm_routes' => '["MJI|TUN"]',
            'flights.calendar_hints.warm_days' => 3,
        ]);

        (new WarmFlightCalendarHintsJob)->handle();

        Queue::assertNothingPushed();
    }

    public function test_warm_job_queues_day_jobs_when_enabled(): void
    {
        Queue::fake();
        config([
            'flights.calendar_hints.warm_enabled' => true,
            'flights.calendar_hints.warm_routes' => '["MJI|TUN"]',
            'flights.calendar_hints.warm_days' => 2,
            'flights.calendar_hints.warm_delay_seconds' => 1,
            'flights.calendar_hints.default_adults' => 1,
            'flights.calendar_hints.default_children' => 0,
            'flights.calendar_hints.default_infants' => 0,
            'flights.calendar_hints.default_cabin_class' => 'economy',
        ]);

        (new WarmFlightCalendarHintsJob)->handle();

        Queue::assertPushed(WarmFlightCalendarHintsDayJob::class, 2);
    }

    public function test_schedule_when_condition_respects_warm_enabled_flag(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())->first(
            fn ($event): bool => ($event->description ?? null) === 'flights-calendar-hints-warm'
        );

        $this->assertNotNull($event, 'Warm schedule event flights-calendar-hints-warm was not registered.');

        config(['flights.calendar_hints.warm_enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));

        config(['flights.calendar_hints.warm_enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_warm_day_job_skips_search_cache_when_warm_disabled(): void
    {
        config(['flights.calendar_hints.warm_enabled' => false]);

        $searchCache = Mockery::mock(FlightSearchCacheService::class);
        $searchCache->shouldNotReceive('searchCache');

        (new WarmFlightCalendarHintsDayJob([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
            'force_refresh' => false,
        ]))->handle($searchCache);
    }

    public function test_warm_day_job_calls_search_cache_when_warm_enabled(): void
    {
        config(['flights.calendar_hints.warm_enabled' => true]);

        $payload = [
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
            'force_refresh' => false,
        ];

        $searchCache = Mockery::mock(FlightSearchCacheService::class);
        $searchCache->shouldReceive('searchCache')
            ->once()
            ->with($payload)
            ->andReturn(['cache' => ['status' => 'miss']]);

        (new WarmFlightCalendarHintsDayJob($payload))->handle($searchCache);
    }
}
