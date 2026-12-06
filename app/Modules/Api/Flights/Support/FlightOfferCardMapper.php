<?php

namespace App\Modules\Api\Flights\Support;

/**
 * Maps agency raw offers into display-only cache cards (no live search_uuid).
 */
final class FlightOfferCardMapper
{
    /**
     * @param  list<array<string, mixed>>  $rawOffers
     * @return list<array<string, mixed>>
     */
    public static function mapMany(array $rawOffers, bool $isRoundtrip, ?string $fallbackProviderId = null): array
    {
        $out = [];
        foreach ($rawOffers as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $card = self::mapOne($raw, $isRoundtrip, $fallbackProviderId);
            if ($card !== null) {
                $out[] = $card;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    public static function mapOne(array $raw, bool $isRoundtrip, ?string $fallbackProviderId = null): ?array
    {
        $payload = self::stripSessionFields($raw);
        $signature = self::signatureFromRaw($payload);
        if ($signature === null || $signature === '') {
            return null;
        }

        $providerId = $payload['provider_id']
            ?? $payload['airline_id']
            ?? $fallbackProviderId;
        $providerCode = (string) ($payload['airline_code']
            ?? $payload['carrier']
            ?? $payload['validating_carrier']
            ?? '');
        $providerName = (string) ($payload['airline_name']
            ?? $payload['airline']
            ?? $providerCode);

        $pricing = is_array($payload['pricing'] ?? null) ? $payload['pricing'] : [];
        $total = self::stringMoney($pricing['total'] ?? $payload['total'] ?? $payload['price'] ?? null);
        $currency = (string) ($pricing['currency'] ?? $payload['currency'] ?? 'LYD');
        $base = self::stringMoney($pricing['base'] ?? $pricing['base_fare'] ?? null);
        $tax = self::stringMoney($pricing['tax'] ?? $pricing['taxes'] ?? null);

        $segments = self::firstLegSegments($payload);
        $first = $segments[0] ?? [];
        $last = $segments !== [] ? $segments[array_key_last($segments)] : [];

        $depAt = (string) ($first['departure']['at']
            ?? $first['departure_at']
            ?? $payload['departure_at']
            ?? '');
        $arrAt = (string) ($last['arrival']['at']
            ?? $last['arrival_at']
            ?? $payload['arrival_at']
            ?? '');
        $origin = (string) ($first['departure']['iataCode']
            ?? $first['from']
            ?? $payload['origin']
            ?? '');
        $destination = (string) ($last['arrival']['iataCode']
            ?? $last['to']
            ?? $payload['destination']
            ?? '');
        $flightNumber = (string) ($first['number']
            ?? $first['flight_number']
            ?? $payload['flight_number']
            ?? '');
        $airlineCode = (string) ($first['carrierCode']
            ?? $first['airline_code']
            ?? $providerCode);

        return [
            'offer_signature' => $signature,
            'provider_id' => $providerId !== null ? (int) $providerId : null,
            'provider_code' => $providerCode !== '' ? $providerCode : $airlineCode,
            'provider_name' => $providerName !== '' ? $providerName : $airlineCode,
            'one_way' => ! $isRoundtrip,
            'trip_type' => $isRoundtrip ? 'roundtrip' : 'oneway',
            'display' => [
                'airline_code' => $airlineCode !== '' ? $airlineCode : $providerCode,
                'flight_number' => $flightNumber,
                'origin' => strtoupper($origin),
                'destination' => strtoupper($destination),
                'departure_at' => $depAt,
                'arrival_at' => $arrAt,
                'duration_minutes' => self::durationMinutes($payload, $depAt, $arrAt),
                'stops' => max(0, count($segments) - 1),
                'cabin' => strtolower((string) ($pricing['cabin'] ?? $payload['cabin_class'] ?? 'economy')),
                'seats_left' => isset($payload['seats_left']) ? (int) $payload['seats_left'] : null,
                'price' => [
                    'total' => $total,
                    'currency' => $currency,
                    'base' => $base,
                    'tax' => $tax,
                ],
                'baggage' => self::baggage($payload),
            ],
            'itineraries' => $payload['itineraries'] ?? [],
            'card_payload' => $payload,
        ];
    }

    /**
     * Stable signature used by ensure-session remap.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function signatureFromRaw(array $raw): ?string
    {
        $offerId = $raw['offer_id'] ?? $raw['id'] ?? null;
        $providerId = $raw['provider_id'] ?? $raw['airline_id'] ?? null;
        if (is_string($offerId) && $offerId !== '' && $providerId !== null) {
            // Preferable for remap when agency returns stable offer ids.
            // Still also compute segment form for display clients.
        }

        $segments = self::firstLegSegments($raw);
        if ($segments === []) {
            if (is_string($offerId) && $offerId !== '') {
                return 'oid:'.($providerId ?? '0').'|'.$offerId;
            }

            return null;
        }

        $first = $segments[0];
        $carrier = (string) ($first['carrierCode'] ?? $first['airline_code'] ?? $raw['airline_code'] ?? '');
        $number = (string) ($first['number'] ?? $first['flight_number'] ?? '');
        $origin = (string) ($first['departure']['iataCode'] ?? $first['from'] ?? $raw['origin'] ?? '');
        $dest = (string) ($first['arrival']['iataCode'] ?? $first['to'] ?? $raw['destination'] ?? '');
        // For multi-segment first leg, signature uses first segment origin and last segment dest of that leg.
        $last = $segments[array_key_last($segments)];
        $dest = (string) ($last['arrival']['iataCode'] ?? $last['to'] ?? $dest);
        $depAt = (string) ($first['departure']['at'] ?? $first['departure_at'] ?? '');

        if ($carrier === '' || $number === '' || $origin === '' || $dest === '' || $depAt === '') {
            if (is_string($offerId) && $offerId !== '') {
                return 'oid:'.($providerId ?? '0').'|'.$offerId;
            }

            return null;
        }

        return strtoupper($carrier).'|'.$number.'|'.strtoupper($origin).'|'.strtoupper($dest).'|'.$depAt;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $liveRaw
     */
    public static function signaturesMatch(array $card, array $liveRaw): bool
    {
        $want = (string) ($card['offer_signature'] ?? '');
        if ($want === '') {
            return false;
        }

        $liveSig = self::signatureFromRaw($liveRaw);
        if ($liveSig !== null && $liveSig === $want) {
            return true;
        }

        $payload = is_array($card['card_payload'] ?? null) ? $card['card_payload'] : [];
        $cachedOid = $payload['offer_id'] ?? $payload['id'] ?? null;
        $liveOid = $liveRaw['offer_id'] ?? $liveRaw['id'] ?? null;
        if (is_string($cachedOid) && $cachedOid !== '' && $cachedOid === $liveOid) {
            return true;
        }

        if (str_starts_with($want, 'oid:')) {
            $parts = explode('|', substr($want, 4), 2);
            $oid = $parts[1] ?? '';

            return $oid !== '' && $oid === (string) $liveOid;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function stripSessionFields(array $raw): array
    {
        $copy = $raw;
        unset(
            $copy['uuid'],
            $copy['search_uuid'],
            $copy['booking_session_uuid'],
            $copy['session_uuid'],
            $copy['__booknow_session'],
        );

        return $copy;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private static function firstLegSegments(array $raw): array
    {
        $itineraries = $raw['itineraries'] ?? null;
        if (is_array($itineraries) && $itineraries !== []) {
            $first = $itineraries[0];
            if (is_array($first)) {
                $segments = $first['segments'] ?? $first;
                if (is_array($segments)) {
                    return array_values(array_filter($segments, 'is_array'));
                }
            }
        }

        $segments = $raw['segments'] ?? $raw['flights'] ?? null;
        if (is_array($segments) && $segments !== []) {
            return array_values(array_filter($segments, 'is_array'));
        }

        // Flat Booknow one-way row (departure_airport / departure_time / flight_number).
        $origin = (string) ($raw['departure_airport'] ?? $raw['origin'] ?? '');
        $destination = (string) ($raw['arrival_airport'] ?? $raw['destination'] ?? '');
        $depAt = (string) ($raw['departure_time'] ?? $raw['departure_at'] ?? '');
        $arrAt = (string) ($raw['arrival_time'] ?? $raw['arrival_at'] ?? '');
        $number = (string) ($raw['flight_number'] ?? $raw['number'] ?? '');
        $carrier = (string) ($raw['airline_code'] ?? $raw['carrier_code'] ?? $raw['carrier'] ?? '');
        if ($origin !== '' || $destination !== '' || $depAt !== '' || $number !== '') {
            return [[
                'carrierCode' => $carrier,
                'airline_code' => $carrier,
                'number' => $number,
                'flight_number' => $number,
                'departure' => ['iataCode' => $origin, 'at' => $depAt],
                'arrival' => ['iataCode' => $destination, 'at' => $arrAt],
                'from' => $origin,
                'to' => $destination,
                'departure_at' => $depAt,
                'arrival_at' => $arrAt,
            ]];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{cabin: ?string, checked: ?string}
     */
    private static function baggage(array $raw): array
    {
        $bag = is_array($raw['baggage'] ?? null) ? $raw['baggage'] : [];

        return [
            'cabin' => isset($bag['cabin']) ? (string) $bag['cabin'] : null,
            'checked' => isset($bag['checked']) ? (string) $bag['checked'] : (
                isset($bag['checked_baggage']) ? (string) $bag['checked_baggage'] : null
            ),
        ];
    }

    private static function durationMinutes(array $raw, string $depAt, string $arrAt): ?int
    {
        if (isset($raw['duration_minutes']) && is_numeric($raw['duration_minutes'])) {
            return (int) $raw['duration_minutes'];
        }
        if ($depAt === '' || $arrAt === '') {
            return null;
        }
        try {
            $dep = \Illuminate\Support\Carbon::parse($depAt);
            $arr = \Illuminate\Support\Carbon::parse($arrAt);

            return max(0, $dep->diffInMinutes($arr));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function stringMoney(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return (string) $value;
    }
}
