<?php

namespace App\Modules\Api\Flights\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class FlightSearchCacheRepository
{
    public function store(): Repository
    {
        $name = config('flights.cache_store');

        return ($name === null || $name === '')
            ? Cache::store()
            : Cache::store((string) $name);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $storageKey): ?array
    {
        $value = $this->store()->get($storageKey);

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function put(string $storageKey, array $entry, int $ttlSeconds): void
    {
        $this->store()->put($storageKey, $entry, $ttlSeconds);
    }

    public function forget(string $storageKey): void
    {
        $this->store()->forget($storageKey);
    }
}
