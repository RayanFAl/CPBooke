<?php

namespace App\Modules\Api\Flights\Jobs;

use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshFlightSearchCacheJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function __construct(
        public array $criteria,
    ) {}

    public function handle(FlightSearchCacheService $cache): void
    {
        try {
            $cache->refreshFromAgency($this->criteria);
        } catch (Throwable $e) {
            Log::warning('flights.cache.swr_refresh_failed', [
                'cache_key' => $this->criteria['cache_key'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
