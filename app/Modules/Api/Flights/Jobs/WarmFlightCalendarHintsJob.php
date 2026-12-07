<?php

namespace App\Modules\Api\Flights\Jobs;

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

    public function handle(): void
    {
        if (! (bool) config('flights.calendar_hints.warm_enabled', false)) {
            return;
        }

        $routes = $this->parsedRoutes();
        if ($routes === []) {
            return;
        }

        $days = max(1, min(60, (int) config('flights.calendar_hints.warm_days', 30)));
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

    /**
     * @return list<array{origin: string, destination: string, adults: int, children: int, infants: int, cabin_class: string}>
     */
    private function parsedRoutes(): array
    {
        $raw = config('flights.calendar_hints.warm_routes', '[]');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $defaults = [
            'adults' => (int) config('flights.calendar_hints.default_adults', 1),
            'children' => (int) config('flights.calendar_hints.default_children', 0),
            'infants' => (int) config('flights.calendar_hints.default_infants', 0),
            'cabin_class' => (string) config('flights.calendar_hints.default_cabin_class', 'economy'),
        ];

        $out = [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $parts = explode('|', $item);
                if (count($parts) < 2) {
                    continue;
                }
                $out[] = [
                    'origin' => strtoupper(trim($parts[0])),
                    'destination' => strtoupper(trim($parts[1])),
                    ...$defaults,
                ];
                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            $origin = strtoupper(trim((string) ($item['origin'] ?? '')));
            $destination = strtoupper(trim((string) ($item['destination'] ?? '')));
            if ($origin === '' || $destination === '') {
                continue;
            }
            $out[] = [
                'origin' => $origin,
                'destination' => $destination,
                'adults' => max(1, (int) ($item['adults'] ?? $defaults['adults'])),
                'children' => max(0, (int) ($item['children'] ?? $defaults['children'])),
                'infants' => max(0, (int) ($item['infants'] ?? $defaults['infants'])),
                'cabin_class' => (string) ($item['cabin_class'] ?? $defaults['cabin_class']),
            ];
        }

        return $out;
    }
}
