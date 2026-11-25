<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'product_type',
    'origin',
    'destination',
    'route_key',
    'departure_date',
    'return_date',
    'flight_number',
    'offer_id',
    'cabin',
    'criteria_json',
    'last_seen_price',
    'last_seen_seats',
    'previous_seen_price',
    'currency',
    'last_searched_at',
    'abandoned_notified_at',
    'price_drop_notified_at',
    'converted_at',
    'search_count',
    'results_viewed_at',
])]
class TravelSearchIntent extends Model
{
    public const PRODUCT_FLIGHT = 'flight';

    public const PRODUCT_HOTEL = 'hotel';

    public const PRODUCT_INSURANCE = 'insurance';

    public const PRODUCT_ESIM = 'esim';

    /**
     * @return list<string>
     */
    public static function productTypes(): array
    {
        return [
            self::PRODUCT_FLIGHT,
            self::PRODUCT_HOTEL,
            self::PRODUCT_INSURANCE,
            self::PRODUCT_ESIM,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'return_date' => 'date',
            'criteria_json' => 'array',
            'last_seen_price' => 'decimal:2',
            'last_seen_seats' => 'integer',
            'previous_seen_price' => 'decimal:2',
            'last_searched_at' => 'datetime',
            'abandoned_notified_at' => 'datetime',
            'price_drop_notified_at' => 'datetime',
            'converted_at' => 'datetime',
            'search_count' => 'integer',
            'results_viewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFlight(): bool
    {
        return ($this->product_type ?: self::PRODUCT_FLIGHT) === self::PRODUCT_FLIGHT;
    }

    /**
     * @return array<string, mixed>
     */
    public function notificationPayload(): array
    {
        $price = $this->last_seen_price !== null
            ? number_format((float) $this->last_seen_price, 0, '.', ',')
            : '—';

        return [
            'user_name' => $this->user?->full_name ?: $this->user?->name ?: 'Customer',
            'origin' => $this->origin,
            'destination' => $this->destination,
            'route' => $this->summaryLabel(),
            'departure_date' => $this->departure_date?->toFormattedDateString() ?: '',
            'price' => $price,
            'currency' => $this->currency ?: 'LYD',
            'deep_link' => $this->deepLink(),
            'notification_type' => 'tag',
            'product_type' => $this->product_type ?: self::PRODUCT_FLIGHT,
        ];
    }

    public function summaryLabel(): string
    {
        $product = $this->product_type ?: self::PRODUCT_FLIGHT;
        $criteria = is_array($this->criteria_json) ? $this->criteria_json : [];

        return match ($product) {
            self::PRODUCT_HOTEL => trim((string) ($criteria['city'] ?? $this->destination ?? $this->origin ?? 'Hotel')),
            self::PRODUCT_INSURANCE => trim((string) ($criteria['destination'] ?? $criteria['zone'] ?? $this->destination ?? 'Insurance')),
            self::PRODUCT_ESIM => trim((string) ($criteria['country'] ?? $this->destination ?? $this->origin ?? 'eSIM')),
            default => trim(($this->origin ?: '—').' → '.($this->destination ?: '—')),
        };
    }

    public function deepLink(): string
    {
        $product = $this->product_type ?: self::PRODUCT_FLIGHT;
        $criteria = is_array($this->criteria_json) ? $this->criteria_json : [];

        if ($product === self::PRODUCT_HOTEL) {
            $query = http_build_query(array_filter([
                'city' => $criteria['city'] ?? $this->destination,
                'check_in' => $criteria['check_in'] ?? $this->departure_date?->toDateString(),
                'check_out' => $criteria['check_out'] ?? $this->return_date?->toDateString(),
                'hotel_id' => $criteria['hotel_id'] ?? null,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return '/hotel-search'.($query !== '' ? '?'.$query : '');
        }

        if ($product === self::PRODUCT_INSURANCE) {
            $query = http_build_query(array_filter([
                'destination' => $criteria['destination'] ?? $criteria['zone'] ?? $this->destination,
                'start_date' => $criteria['start_date'] ?? $this->departure_date?->toDateString(),
                'end_date' => $criteria['end_date'] ?? $this->return_date?->toDateString(),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return '/travel-insurance'.($query !== '' ? '?'.$query : '');
        }

        if ($product === self::PRODUCT_ESIM) {
            $query = http_build_query(array_filter([
                'country' => $criteria['country'] ?? $this->destination ?? $this->origin,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return '/esim-countries'.($query !== '' ? '?'.$query : '');
        }

        if (is_string($this->offer_id) && $this->offer_id !== '') {
            $query = http_build_query(array_filter([
                'offer_id' => $this->offer_id,
                'origin' => $this->origin,
                'destination' => $this->destination,
                'date' => $this->departure_date?->toDateString(),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return '/flights?'.$query;
        }

        $query = http_build_query(array_filter([
            'origin' => $this->origin,
            'destination' => $this->destination,
            'date' => $this->departure_date?->toDateString(),
            'return_date' => $this->return_date?->toDateString(),
            'flight_number' => $this->flight_number,
            'cabin' => $this->cabin,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        return '/flights?'.$query;
    }

    public static function routeKeyFor(string $origin, string $destination, ?string $departureDate): string
    {
        return strtolower(trim($origin)).'|'.strtolower(trim($destination)).'|'.($departureDate ?: '*');
    }

    public static function productRouteKey(string $productType, string $key): string
    {
        return strtolower(trim($productType)).'|'.strtolower(trim($key));
    }
}
