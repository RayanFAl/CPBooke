<?php

namespace App\Modules\Api\Flights\Support;

final class FlightSearchCacheKey
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *   cache_key: string,
     *   storage_key: string,
     *   origin: string,
     *   destination: string,
     *   date: string,
     *   return_date: string,
     *   adults: int,
     *   children: int,
     *   infants: int,
     *   cabin_class: string,
     *   trip_type: string,
     *   is_roundtrip: bool
     * }
     */
    public static function normalize(array $input): array
    {
        $origin = self::normalizeAirports((string) ($input['origin'] ?? ''));
        $destination = self::normalizeAirports((string) ($input['destination'] ?? ''));
        $date = self::normalizeDate((string) ($input['date'] ?? $input['departure_date'] ?? ''));
        $returnDate = self::normalizeDate((string) ($input['return_date'] ?? ''));
        $adults = max(1, (int) ($input['adults'] ?? 1));
        $children = max(0, (int) ($input['children'] ?? 0));
        $infants = max(0, (int) ($input['infants'] ?? 0));
        $cabin = self::normalizeCabin((string) ($input['cabin_class'] ?? $input['cabin'] ?? 'all'));

        $cacheKey = implode('|', [
            $origin,
            $destination,
            $date,
            $returnDate,
            (string) $adults,
            (string) $children,
            (string) $infants,
            $cabin,
        ]);

        $prefix = rtrim((string) config('flights.cache_key_prefix', 'flight_search_cache:v1'), ':');

        return [
            'cache_key' => $cacheKey,
            'storage_key' => $prefix.':'.hash('sha256', $cacheKey),
            'origin' => $origin,
            'destination' => $destination,
            'date' => $date,
            'return_date' => $returnDate,
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
            'cabin_class' => $cabin,
            'trip_type' => $returnDate !== '' ? 'roundtrip' : 'oneway',
            'is_roundtrip' => $returnDate !== '',
        ];
    }

    public static function normalizeAirports(string $raw): string
    {
        $parts = preg_split('/[,\s]+/', strtoupper(trim($raw))) ?: [];
        $codes = [];
        foreach ($parts as $part) {
            $code = preg_replace('/[^A-Z]/', '', $part) ?? '';
            if (strlen($code) === 3) {
                $codes[] = $code;
            }
        }
        $codes = array_values(array_unique($codes));
        sort($codes);

        return implode(',', $codes);
    }

    public static function normalizeDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw, $m) === 1) {
            return $m[0];
        }
        try {
            return \Illuminate\Support\Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    public static function normalizeCabin(string $raw): string
    {
        $cabin = strtolower(trim(str_replace([' ', '-'], '_', $raw)));
        $cabin = match ($cabin) {
            'eco', 'y', 'economy_class' => 'economy',
            'business_class', 'c', 'j' => 'business',
            'first_class', 'f' => 'first',
            'premium_economy', 'w', 'premium' => 'economy',
            default => $cabin,
        };

        return in_array($cabin, ['economy', 'business', 'first', 'all'], true)
            ? $cabin
            : 'all';
    }
}
