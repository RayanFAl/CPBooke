<?php

namespace App\Modules\Api\Flights\Support;

/**
 * Route-level key for calendar fare hints (no departure date in the hash).
 */
final class FlightCalendarHintsKey
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *   route_key: string,
     *   route_hash: string,
     *   origin: string,
     *   destination: string,
     *   adults: int,
     *   children: int,
     *   infants: int,
     *   cabin_class: string
     * }
     */
    public static function normalizeRoute(array $input): array
    {
        $origin = FlightSearchCacheKey::normalizeAirports((string) ($input['origin'] ?? ''));
        $destination = FlightSearchCacheKey::normalizeAirports((string) ($input['destination'] ?? ''));
        $adults = max(1, (int) ($input['adults'] ?? config('flights.calendar_hints.default_adults', 1)));
        $children = max(0, (int) ($input['children'] ?? config('flights.calendar_hints.default_children', 0)));
        $infants = max(0, (int) ($input['infants'] ?? config('flights.calendar_hints.default_infants', 0)));
        $cabin = FlightSearchCacheKey::normalizeCabin((string) (
            $input['cabin_class']
            ?? $input['cabin']
            ?? config('flights.calendar_hints.default_cabin_class', 'economy')
        ));

        $routeKey = implode('|', [
            $origin,
            $destination,
            (string) $adults,
            (string) $children,
            (string) $infants,
            $cabin,
        ]);

        return [
            'route_key' => $routeKey,
            'route_hash' => hash('sha256', $routeKey),
            'origin' => $origin,
            'destination' => $destination,
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
            'cabin_class' => $cabin,
        ];
    }

    public static function monthStorageKey(string $routeHash, string $month): string
    {
        $prefix = rtrim((string) config(
            'flights.calendar_hints.cache_key_prefix',
            'flight_calendar_hints:v1',
        ), ':');

        return $prefix.':'.$routeHash.':'.$month;
    }

    public static function normalizeMonth(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/^\d{4}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw, $m) === 1) {
            return substr($m[0], 0, 7);
        }

        try {
            return \Illuminate\Support\Carbon::parse($raw)->format('Y-m');
        } catch (\Throwable) {
            return '';
        }
    }
}
