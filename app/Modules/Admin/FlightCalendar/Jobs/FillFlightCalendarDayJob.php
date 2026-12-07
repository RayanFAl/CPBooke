<?php

namespace App\Modules\Admin\FlightCalendar\Jobs;

use App\Modules\Admin\FlightCalendar\Support\FlightCalendarFillProgress;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One departure day: agency fill → search-cache write → calendar hint (sync ingest).
 */
class FillFlightCalendarDayJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * @param  array<string, mixed>  $payload  origin,destination,date,cabin_class,adults…
     */
    public function __construct(
        public array $payload,
    ) {}

    public function handle(FlightSearchCacheService $searchCache): void
    {
        $criteria = FlightSearchCacheKey::normalize($this->payload);
        $date = (string) ($criteria['date'] ?? '');

        if ($criteria['origin'] === '' || $criteria['destination'] === '' || $date === '') {
            return;
        }

        $context = [
            'origin' => (string) $criteria['origin'],
            'destination' => (string) $criteria['destination'],
            'month' => substr($date, 0, 7),
        ];

        FlightCalendarFillProgress::markRunning($date, $context);

        $ok = false;

        try {
            $result = $searchCache->refreshFromAgency($criteria);
            $ok = (bool) ($result['ok'] ?? false);

            if (! $ok) {
                Log::info('admin.flight_calendar.day_fill_failed', [
                    'date' => $date,
                    'origin' => $criteria['origin'],
                    'destination' => $criteria['destination'],
                    'code' => $result['code'] ?? null,
                    'error' => $result['error'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('admin.flight_calendar.day_fill_exception', [
                'date' => $date,
                'message' => $e->getMessage(),
            ]);
        } finally {
            FlightCalendarFillProgress::markDayResult($date, $ok, $context);
        }
    }
}
