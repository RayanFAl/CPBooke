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

    public int $tries = 1;

    public int $timeout = 180;

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function __construct(
        public array $criteria,
    ) {}

    public function handle(FlightSearchCacheService $cache): void
    {
        try {
            $result = $cache->refreshFromAgency($this->criteria);

            if (! ($result['ok'] ?? false)) {
                Log::warning('flights.cache.queue_fill_failed', [
                    'cache_key' => $this->criteria['cache_key'] ?? null,
                    'code' => $result['code'] ?? null,
                    'error' => $result['error'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('flights.cache.swr_refresh_failed', [
                'cache_key' => $this->criteria['cache_key'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
