<?php

namespace App\Modules\Api\Flights\Jobs;

use App\Modules\Api\Flights\Services\FlightCacheSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Warm top routes for ~30 days via search-cache fills (each write updates calendar hints).
 */
class WarmFlightCalendarHintsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(FlightCacheSettings $cacheSettings): void
    {
        if (! $cacheSettings->warmEnabled()) {
            return;
        }

        $routes = $cacheSettings->warmRoutes();
        if ($routes === []) {
            return;
        }

        $days = $cacheSettings->warmDays();
        $delay = max(1, (int) config('flights.calendar_hints.warm_delay_seconds', 15));
        $tz = (string) config('flights.calendar_hints.warm_timezone', 'Africa/Tripoli');
        $start = Carbon::now($tz)->startOfDay();
        $offset = 0;

        foreach ($routes as $route) {
            for ($i = 0; $i < $days; $i++) {
                $date = $start->copy()->addDays($i)->toDateString();
                $payload = [
                    'origin' => $route['origin'],
                    'destination' => $route['destination'],
                    'date' => $date,
                    'adults' => $route['adults'],
                    'children' => $route['children'],
                    'infants' => $route['infants'],
                    'cabin_class' => $route['cabin_class'],
                    'force_refresh' => false,
                ];

                WarmFlightCalendarHintsDayJob::dispatch($payload)
                    ->delay(now()->addSeconds($offset));
                $offset += $delay;
            }
        }

        Log::info('flights.calendar_hints.warm_queued', [
            'routes' => count($routes),
            'days' => $days,
            'jobs' => count($routes) * $days,
            'delay_seconds' => $delay,
        ]);
    }
}
