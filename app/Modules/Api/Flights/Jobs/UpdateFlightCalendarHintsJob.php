<?php

namespace App\Modules\Api\Flights\Jobs;

use App\Modules\Api\Flights\Services\FlightCalendarHintsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateFlightCalendarHintsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $criteria
     * @param  list<array<string, mixed>>  $cards
     */
    public function __construct(
        public array $criteria,
        public array $cards,
    ) {}

    public function handle(FlightCalendarHintsService $hints): void
    {
        try {
            $hints->ingestFromSearchCacheWrite($this->criteria, $this->cards);
        } catch (Throwable $e) {
            Log::warning('flights.calendar_hints.ingest_failed', [
                'cache_key' => $this->criteria['cache_key'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
