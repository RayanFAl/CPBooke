<?php

namespace App\Modules\Notifications\Services;

use App\Models\Order;
use App\Models\PriceAlert;
use App\Models\SeatAlert;
use App\Models\TravelSearchIntent;
use App\Models\User;
use App\Modules\Notifications\Events\AbandonedFlightSearchDue;
use App\Modules\Notifications\Events\PriceAlertHit;
use App\Modules\Notifications\Events\SeatAlertAvailable;
use App\Modules\Notifications\Events\SeatAlertStillWatching;
use App\Modules\Notifications\Support\OrderNotificationContext;
use App\Support\Airports\AirportPopularityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class TravelMarketingService
{
    public function __construct(
        private readonly AirportPopularityService $airportPopularityService,
    ) {
    }

    /**
     * Upsert the traveler's latest product search for CRM history (and flight marketing hooks).
     *
     * @param  array<string, mixed>  $input
     */
    public function recordSearch(User $user, array $input): TravelSearchIntent
    {
        $productType = strtolower(trim((string) ($input['product_type'] ?? TravelSearchIntent::PRODUCT_FLIGHT)));
        if (! in_array($productType, TravelSearchIntent::productTypes(), true)) {
            $productType = TravelSearchIntent::PRODUCT_FLIGHT;
        }

        $normalized = $this->normalizeSearchInput($productType, $input);
        $routeKey = $normalized['route_key'];
        $origin = $normalized['origin'];
        $destination = $normalized['destination'];
        $departureDate = $normalized['departure_date'];
        $returnDate = $normalized['return_date'];
        $criteria = $normalized['criteria'];
        $price = $this->normalizePrice($input['lowest_price'] ?? null);
        $seats = $this->normalizeSeats($input['available_seats'] ?? null);
        $currency = strtoupper((string) ($input['currency'] ?? 'LYD')) ?: 'LYD';
        $flightNumber = $this->normalizeFlightNumber($input['flight_number'] ?? null);
        $offerId = $this->normalizeOptionalString($input['offer_id'] ?? null, 120);
        $cabin = $this->normalizeCabin($input['cabin'] ?? null);

        $lookup = [
            'user_id' => $user->id,
            'route_key' => $routeKey,
        ];

        if (Schema::hasColumn('travel_search_intents', 'product_type')) {
            $lookup['product_type'] = $productType;
        }

        $intent = TravelSearchIntent::query()->firstOrNew($lookup);

        $previousPrice = $intent->exists ? $intent->last_seen_price : null;

        $intent->fill([
            'origin' => $origin,
            'destination' => $destination,
            'departure_date' => $departureDate,
            'return_date' => $returnDate,
            'currency' => $currency,
            'last_searched_at' => now(),
        ]);

        if (Schema::hasColumn('travel_search_intents', 'product_type')) {
            $intent->product_type = $productType;
        }

        if (Schema::hasColumn('travel_search_intents', 'criteria_json')) {
            $intent->criteria_json = $criteria;
        }

        if ($productType === TravelSearchIntent::PRODUCT_FLIGHT) {
            if ($flightNumber !== null) {
                $intent->flight_number = $flightNumber;
            }

            if ($offerId !== null) {
                $intent->offer_id = $offerId;
            }

            if ($cabin !== null) {
                $intent->cabin = $cabin;
            }
        }

        if (Schema::hasColumn('travel_search_intents', 'search_count')) {
            $intent->search_count = (int) ($intent->search_count ?: 0) + 1;
        }

        if ($price !== null) {
            $intent->previous_seen_price = $previousPrice;
            $intent->last_seen_price = $price;
            if (Schema::hasColumn('travel_search_intents', 'results_viewed_at')) {
                $intent->results_viewed_at = $intent->results_viewed_at ?: now();
            }
        }

        if ($seats !== null) {
            $intent->last_seen_seats = $seats;
            if (Schema::hasColumn('travel_search_intents', 'results_viewed_at')) {
                $intent->results_viewed_at = $intent->results_viewed_at ?: now();
            }
        }

        if ($this->userConvertedSearch($user, $productType, $origin, $destination, $departureDate, $criteria)) {
            $intent->converted_at = $intent->converted_at ?: now();
        }

        $intent->save();

        if ($productType === TravelSearchIntent::PRODUCT_FLIGHT) {
            $this->airportPopularityService->recordFlightSearch($origin, $destination);
        }

        return $intent->fresh() ?? $intent;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{origin: string, destination: string, departure_date: ?string, return_date: ?string, route_key: string, criteria: array<string, mixed>}
     */
    private function normalizeSearchInput(string $productType, array $input): array
    {
        $criteriaInput = is_array($input['criteria'] ?? null) ? $input['criteria'] : [];

        if ($productType === TravelSearchIntent::PRODUCT_HOTEL) {
            $city = $this->normalizePlace((string) ($input['city'] ?? $input['destination'] ?? $criteriaInput['city'] ?? ''));
            $checkIn = $this->normalizeDate($input['check_in'] ?? $input['departure_date'] ?? $criteriaInput['check_in'] ?? null);
            $checkOut = $this->normalizeDate($input['check_out'] ?? $input['return_date'] ?? $criteriaInput['check_out'] ?? null);
            $hotelId = $this->normalizeOptionalString($input['hotel_id'] ?? $criteriaInput['hotel_id'] ?? null, 64);
            $hotelName = $this->normalizeOptionalString($input['hotel_name'] ?? $criteriaInput['hotel_name'] ?? null, 190);
            $adults = isset($input['adults']) ? max(1, (int) $input['adults']) : null;

            $criteria = array_filter([
                'city' => $city !== '' ? $city : null,
                'city_id' => $this->normalizeOptionalString($input['city_id'] ?? $criteriaInput['city_id'] ?? null, 64),
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'hotel_id' => $hotelId,
                'hotel_name' => $hotelName,
                'adults' => $adults,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            $routeSeed = implode('|', array_filter([
                $city,
                $checkIn ?: '*',
                $checkOut ?: '*',
                $hotelId ?: '',
            ], static fn (string $value): bool => $value !== ''));

            return [
                'origin' => $city !== '' ? $city : 'hotel',
                'destination' => $hotelName ?: ($city !== '' ? $city : 'hotel'),
                'departure_date' => $checkIn,
                'return_date' => $checkOut,
                'route_key' => TravelSearchIntent::productRouteKey($productType, $routeSeed !== '' ? $routeSeed : 'hotel'),
                'criteria' => $criteria,
            ];
        }

        if ($productType === TravelSearchIntent::PRODUCT_INSURANCE) {
            $destination = $this->normalizePlace((string) ($input['destination'] ?? $input['zone'] ?? $criteriaInput['destination'] ?? $criteriaInput['zone'] ?? ''));
            $startDate = $this->normalizeDate($input['start_date'] ?? $input['departure_date'] ?? $criteriaInput['start_date'] ?? null);
            $endDate = $this->normalizeDate($input['end_date'] ?? $input['return_date'] ?? $criteriaInput['end_date'] ?? null);
            $coverageDays = isset($input['coverage_days']) ? max(1, (int) $input['coverage_days']) : null;

            $criteria = array_filter([
                'destination' => $destination !== '' ? $destination : null,
                'zone' => $this->normalizeOptionalString($input['zone'] ?? $criteriaInput['zone'] ?? null, 120),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'coverage_days' => $coverageDays,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            $routeSeed = implode('|', array_filter([
                $destination,
                $startDate ?: '*',
                $endDate ?: '*',
            ], static fn (string $value): bool => $value !== ''));

            return [
                'origin' => $destination !== '' ? $destination : 'insurance',
                'destination' => $destination !== '' ? $destination : 'insurance',
                'departure_date' => $startDate,
                'return_date' => $endDate,
                'route_key' => TravelSearchIntent::productRouteKey($productType, $routeSeed !== '' ? $routeSeed : 'insurance'),
                'criteria' => $criteria,
            ];
        }

        if ($productType === TravelSearchIntent::PRODUCT_ESIM) {
            $country = $this->normalizePlace((string) ($input['country'] ?? $input['destination'] ?? $criteriaInput['country'] ?? ''));
            $packageId = $this->normalizeOptionalString($input['package_id'] ?? $criteriaInput['package_id'] ?? null, 120);

            $criteria = array_filter([
                'country' => $country !== '' ? $country : null,
                'package_id' => $packageId,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            $routeSeed = implode('|', array_filter([
                $country,
                $packageId ?: '',
            ], static fn (string $value): bool => $value !== ''));

            return [
                'origin' => $country !== '' ? $country : 'esim',
                'destination' => $country !== '' ? $country : 'esim',
                'departure_date' => null,
                'return_date' => null,
                'route_key' => TravelSearchIntent::productRouteKey($productType, $routeSeed !== '' ? $routeSeed : 'esim'),
                'criteria' => $criteria,
            ];
        }

        $origin = $this->normalizePlace((string) ($input['origin'] ?? ''));
        $destination = $this->normalizePlace((string) ($input['destination'] ?? ''));
        $departureDate = $this->normalizeDate($input['departure_date'] ?? null);
        $returnDate = $this->normalizeDate($input['return_date'] ?? null);

        return [
            'origin' => $origin,
            'destination' => $destination,
            'departure_date' => $departureDate,
            'return_date' => $returnDate,
            'route_key' => TravelSearchIntent::routeKeyFor($origin, $destination, $departureDate),
            'criteria' => [],
        ];
    }

    /**
     * @param  array{origin: string, destination: string, departure_date?: string|null, target_price: float|int|string, currency?: string|null}  $input
     */
    public function upsertPriceAlert(User $user, array $input): PriceAlert
    {
        $origin = $this->normalizePlace((string) $input['origin']);
        $destination = $this->normalizePlace((string) $input['destination']);
        $departureDate = $this->normalizeDate($input['departure_date'] ?? null);
        $routeKey = TravelSearchIntent::routeKeyFor($origin, $destination, $departureDate);
        $target = $this->normalizePrice($input['target_price']) ?? 0.0;
        $currency = strtoupper((string) ($input['currency'] ?? 'LYD')) ?: 'LYD';

        $alert = PriceAlert::query()->firstOrNew([
            'user_id' => $user->id,
            'route_key' => $routeKey,
            'target_price' => $target,
        ]);

        $alert->fill([
            'origin' => $origin,
            'destination' => $destination,
            'departure_date' => $departureDate,
            'currency' => $currency,
            'is_active' => true,
        ]);
        $alert->save();

        return $alert->fresh() ?? $alert;
    }

    /**
     * @param  array{origin: string, destination: string, departure_date?: string|null, flight_number?: string|null, offer_id?: string|null, cabin?: string|null, min_seats: int|string}  $input
     */
    public function upsertSeatAlert(User $user, array $input): SeatAlert
    {
        $origin = $this->normalizePlace((string) $input['origin']);
        $destination = $this->normalizePlace((string) $input['destination']);
        $departureDate = $this->normalizeDate($input['departure_date'] ?? null);
        $routeKey = TravelSearchIntent::routeKeyFor($origin, $destination, $departureDate);
        $flightNumber = $this->normalizeFlightNumber($input['flight_number'] ?? null);
        $offerId = $this->normalizeOptionalString($input['offer_id'] ?? null, 120);
        $cabin = $this->normalizeCabin($input['cabin'] ?? null);
        $minSeats = max(1, (int) ($input['min_seats'] ?? 1));
        $watchKey = SeatAlert::watchKeyFor($routeKey, $flightNumber, $offerId, $cabin);

        $alert = SeatAlert::query()->firstOrNew([
            'user_id' => $user->id,
            'watch_key' => $watchKey,
            'min_seats' => $minSeats,
        ]);

        $reactivating = ! $alert->exists || $alert->is_active === false;

        $alert->fill([
            'origin' => $origin,
            'destination' => $destination,
            'route_key' => $routeKey,
            'departure_date' => $departureDate,
            'flight_number' => $flightNumber,
            'offer_id' => $offerId,
            'cabin' => $cabin,
            'is_active' => true,
        ]);

        if ($reactivating) {
            $alert->last_triggered_seats = null;
            $alert->last_triggered_at = null;
            $alert->last_reminded_at = null;
        }

        $alert->save();

        return $alert->fresh() ?? $alert;
    }

    public function dispatchDue(Carbon $now): void
    {
        $this->markConvertedIntents();
        $this->dispatchAbandonedSearches($now);
        $this->dispatchPriceAlerts();
        $this->expirePastSeatAlerts($now);
        $this->dispatchSeatAlerts();
        $this->dispatchSeatAlertReminders($now);
    }

    private function dispatchAbandonedSearches(Carbon $now): void
    {
        TravelSearchIntent::query()
            ->with('user')
            ->whereNull('converted_at')
            ->when(
                Schema::hasColumn('travel_search_intents', 'product_type'),
                fn ($query) => $query->where(function ($inner): void {
                    $inner->where('product_type', TravelSearchIntent::PRODUCT_FLIGHT)
                        ->orWhereNull('product_type');
                }),
            )
            ->whereBetween('last_searched_at', [
                $now->copy()->subHours(48),
                $now->copy()->subHours(2),
            ])
            ->where(function ($query): void {
                $query->whereNull('abandoned_notified_at')
                    ->orWhereColumn('abandoned_notified_at', '<', 'last_searched_at');
            })
            ->orderBy('id')
            ->chunkById(100, function ($intents): void {
                foreach ($intents as $intent) {
                    if ($intent->user === null) {
                        continue;
                    }

                    event(new AbandonedFlightSearchDue($intent));
                    $intent->forceFill(['abandoned_notified_at' => now()])->save();
                }
            });
    }

    private function dispatchPriceAlerts(): void
    {
        PriceAlert::query()
            ->with('user')
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(100, function ($alerts): void {
                foreach ($alerts as $alert) {
                    if ($alert->user === null) {
                        continue;
                    }

                    $intent = TravelSearchIntent::query()
                        ->where('user_id', $alert->user_id)
                        ->where('route_key', $alert->route_key)
                        ->first();

                    if ($intent === null || $intent->last_seen_price === null) {
                        continue;
                    }

                    $current = (float) $intent->last_seen_price;
                    $target = (float) $alert->target_price;

                    if ($current > $target) {
                        continue;
                    }

                    $lastTriggered = $alert->last_triggered_price !== null
                        ? (float) $alert->last_triggered_price
                        : null;

                    if ($lastTriggered !== null && $current >= $lastTriggered) {
                        continue;
                    }

                    event(new PriceAlertHit($alert, $current));
                    $alert->forceFill([
                        'last_triggered_at' => now(),
                        'last_triggered_price' => $current,
                    ])->save();
                }
            });
    }

    private function dispatchSeatAlerts(): void
    {
        SeatAlert::query()
            ->with('user')
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(100, function ($alerts): void {
                foreach ($alerts as $alert) {
                    if ($alert->user === null) {
                        continue;
                    }

                    if ($this->deactivateSeatAlertIfBooked($alert)) {
                        continue;
                    }

                    $intent = TravelSearchIntent::query()
                        ->where('user_id', $alert->user_id)
                        ->where('route_key', $alert->route_key)
                        ->first();

                    if ($intent === null || $intent->last_seen_seats === null) {
                        continue;
                    }

                    if (! $this->seatAlertMatchesIntent($alert, $intent)) {
                        continue;
                    }

                    $current = (int) $intent->last_seen_seats;
                    $minSeats = (int) $alert->min_seats;

                    if ($current < $minSeats) {
                        continue;
                    }

                    event(new SeatAlertAvailable($alert, $current));
                    $alert->forceFill([
                        'last_triggered_at' => now(),
                        'last_triggered_seats' => $current,
                        'is_active' => false,
                    ])->save();
                }
            });
    }

    private function dispatchSeatAlertReminders(Carbon $now): void
    {
        $dueBefore = $now->copy()->subMinutes($this->seatAlertReminderMinutes());

        SeatAlert::query()
            ->with('user')
            ->where('is_active', true)
            ->where('created_at', '<=', $dueBefore)
            ->where(function ($query) use ($dueBefore): void {
                $query->whereNull('last_reminded_at')
                    ->orWhere('last_reminded_at', '<=', $dueBefore);
            })
            ->orderBy('id')
            ->chunkById(100, function ($alerts) use ($now): void {
                foreach ($alerts as $alert) {
                    if ($alert->user === null) {
                        continue;
                    }

                    if ($this->deactivateSeatAlertIfBooked($alert)) {
                        continue;
                    }

                    event(new SeatAlertStillWatching($alert));
                    $alert->forceFill(['last_reminded_at' => $now])->save();
                }
            });
    }

    private function expirePastSeatAlerts(Carbon $now): void
    {
        SeatAlert::query()
            ->where('is_active', true)
            ->whereNotNull('departure_date')
            ->whereDate('departure_date', '<', $now->toDateString())
            ->update(['is_active' => false]);
    }

    private function deactivateSeatAlertIfBooked(SeatAlert $alert): bool
    {
        if ($alert->user === null) {
            return true;
        }

        if (! $this->userBookedRoute(
            $alert->user,
            $alert->origin,
            $alert->destination,
            $alert->departure_date?->toDateString(),
        )) {
            return false;
        }

        $alert->forceFill(['is_active' => false])->save();

        return true;
    }

    private function seatAlertReminderMinutes(): int
    {
        return max(1, (int) config('notifications.seat_alert_reminder_minutes', 12 * 60));
    }

    private function seatAlertMatchesIntent(SeatAlert $alert, TravelSearchIntent $intent): bool
    {
        if ($alert->flight_number !== null && $alert->flight_number !== '') {
            if (strcasecmp((string) $intent->flight_number, $alert->flight_number) !== 0) {
                return false;
            }
        }

        if ($alert->offer_id !== null && $alert->offer_id !== '') {
            if ((string) $intent->offer_id !== $alert->offer_id) {
                return false;
            }
        }

        if ($alert->cabin !== null && $alert->cabin !== '') {
            if (strcasecmp((string) $intent->cabin, $alert->cabin) !== 0) {
                return false;
            }
        }

        return true;
    }

    public function markConvertedForCustomer(User $user): void
    {
        TravelSearchIntent::query()
            ->where('user_id', $user->id)
            ->whereNull('converted_at')
            ->orderBy('id')
            ->each(function (TravelSearchIntent $intent) use ($user): void {
                $productType = (string) ($intent->product_type ?: TravelSearchIntent::PRODUCT_FLIGHT);
                $criteria = is_array($intent->criteria_json) ? $intent->criteria_json : [];

                if ($this->userConvertedSearch(
                    $user,
                    $productType,
                    (string) $intent->origin,
                    (string) $intent->destination,
                    $intent->departure_date?->toDateString(),
                    $criteria,
                )) {
                    $intent->forceFill(['converted_at' => now()])->save();
                }
            });
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    private function userConvertedSearch(
        User $user,
        string $productType,
        string $origin,
        string $destination,
        ?string $departureDate,
        array $criteria = [],
    ): bool {
        if ($productType === TravelSearchIntent::PRODUCT_FLIGHT) {
            return $this->userBookedRoute($user, $origin, $destination, $departureDate);
        }

        $serviceType = match ($productType) {
            TravelSearchIntent::PRODUCT_HOTEL => Order::SERVICE_TYPE_HOTEL,
            TravelSearchIntent::PRODUCT_INSURANCE => Order::SERVICE_TYPE_INSURANCE,
            TravelSearchIntent::PRODUCT_ESIM => Order::SERVICE_TYPE_ESIM,
            default => null,
        };

        if ($serviceType === null) {
            return false;
        }

        $needle = strtolower(trim((string) (
            $criteria['city']
            ?? $criteria['country']
            ?? $criteria['destination']
            ?? $criteria['zone']
            ?? $destination
            ?? $origin
        )));

        return Order::query()
            ->where('customer_id', $user->id)
            ->where('service_type', $serviceType)
            ->whereIn('status', [
                Order::STATUS_PAID,
                Order::STATUS_PROCESSING,
                Order::STATUS_CONFIRMED,
                Order::STATUS_TICKETED,
                Order::STATUS_COMPLETED,
            ])
            ->where('created_at', '>=', now()->subDays(45))
            ->get()
            ->contains(function (Order $order) use ($needle): bool {
                if ($needle === '') {
                    return true;
                }

                $haystack = strtolower(trim(implode(' ', array_filter([
                    OrderNotificationContext::destinationLabel($order),
                    OrderNotificationContext::destinationCitySlug($order),
                    OrderNotificationContext::originLabel($order),
                ]))));

                return $haystack !== '' && str_contains($haystack, $needle);
            });
    }

    private function markConvertedIntents(): void
    {
        TravelSearchIntent::query()
            ->with('user')
            ->whereNull('converted_at')
            ->orderBy('id')
            ->chunkById(100, function ($intents): void {
                foreach ($intents as $intent) {
                    if ($intent->user === null) {
                        continue;
                    }

                    $this->markConvertedForCustomer($intent->user);
                }
            });
    }

    public function userBookedRoute(User $user, string $origin, string $destination, ?string $departureDate): bool
    {
        $originKey = strtolower($origin);
        $destinationKey = strtolower($destination);

        return Order::query()
            ->where('customer_id', $user->id)
            ->where('service_type', Order::SERVICE_TYPE_FLIGHT)
            ->whereIn('status', [
                Order::STATUS_PAID,
                Order::STATUS_PROCESSING,
                Order::STATUS_CONFIRMED,
                Order::STATUS_TICKETED,
                Order::STATUS_COMPLETED,
            ])
            ->where('created_at', '>=', now()->subDays(45))
            ->get()
            ->contains(function (Order $order) use ($originKey, $destinationKey, $departureDate): bool {
                $orderOrigin = strtolower(OrderNotificationContext::originLabel($order));
                $orderDestination = strtolower(OrderNotificationContext::destinationLabel($order));
                $orderCity = OrderNotificationContext::destinationCitySlug($order);

                if (! $this->placeMatches($originKey, $orderOrigin)
                    || (! $this->placeMatches($destinationKey, $orderDestination) && ! $this->placeMatches($destinationKey, $orderCity))
                ) {
                    return false;
                }

                if ($departureDate === null) {
                    return true;
                }

                $orderDeparture = OrderNotificationContext::departureTime($order)?->toDateString();

                return $orderDeparture === null || $orderDeparture === $departureDate;
            });
    }

    private function placeMatches(string $left, string $right): bool
    {
        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right
            || str_contains($left, $right)
            || str_contains($right, $left);
    }

    private function normalizePlace(string $value): string
    {
        $trimmed = trim($value);

        if (preg_match('/^[A-Za-z]{3}$/', $trimmed) === 1) {
            return strtoupper($trimmed);
        }

        return $trimmed;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizePrice(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 2);
    }

    private function normalizeSeats(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }

    private function normalizeFlightNumber(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($value, 32);

        return $normalized !== null ? strtoupper($normalized) : null;
    }

    private function normalizeCabin(mixed $value): ?string
    {
        $normalized = $this->normalizeOptionalString($value, 32);

        return $normalized !== null ? strtolower($normalized) : null;
    }

    private function normalizeOptionalString(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }
}
