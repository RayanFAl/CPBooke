<?php

namespace App\Modules\Api\Flights\Jobs;

use App\Modules\Api\Flights\Services\FlightCacheSettings;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class WarmFlightCalendarHintsDayJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $payload,
    ) {}

    public function handle(FlightSearchCacheService $searchCache, FlightCacheSettings $cacheSettings): void
    {
        if (! $cacheSettings->warmEnabled()) {
            return;
        }

        try {
            // Direct agency write — do not go through async search-cache miss (afterResponse).
            $criteria = FlightSearchCacheKey::normalize($this->payload);
            $searchCache->refreshFromAgency($criteria);
        } catch (Throwable $e) {
            Log::warning('flights.calendar_hints.warm_day_failed', [
                'origin' => $this->payload['origin'] ?? null,
                'destination' => $this->payload['destination'] ?? null,
                'date' => $this->payload['date'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
