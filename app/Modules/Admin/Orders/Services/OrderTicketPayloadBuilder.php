<?php

namespace App\Modules\Admin\Orders\Services;

use App\Models\Order;

class OrderTicketPayloadBuilder
{
    /**
     * Build a structured ticket snapshot from stored order payloads.
     *
     * @return array<string, mixed>
     */
    public function build(Order $order, bool $canViewFinancials = false): array
    {
        $details = is_array($order->details) ? $order->details : [];
        $responsePayload = is_array($order->response_payload) ? $order->response_payload : [];
        $requestPayload = is_array($order->request_payload) ? $order->request_payload : [];

        $passengers = $responsePayload['passengers'] ?? $requestPayload['passengers'] ?? [];
        $guests = $responsePayload['guests'] ?? $requestPayload['guests'] ?? $details['guests'] ?? [];
        $items = $responsePayload['items'] ?? $requestPayload['items'] ?? [];
        $contact = $responsePayload['contact'] ?? $requestPayload['contact'] ?? $details['contact'] ?? [];
        $payment = $responsePayload['payment'] ?? $requestPayload['payment'] ?? $details['payment'] ?? [];
        $metadata = $responsePayload['metadata'] ?? $requestPayload['metadata'] ?? $details['metadata'] ?? null;
        $bookingFlightData = $responsePayload['booking_flight_data']
            ?? $requestPayload['booking_flight_data']
            ?? $details['booking_flight_data']
            ?? null;
        $firstType = is_array($items[0] ?? null)
            ? strtolower((string) (($items[0]['type'] ?? $items[0]['product_type'] ?? '')))
            : '';
        $isHotel = $order->service_type === Order::SERVICE_TYPE_HOTEL
            || strtolower((string) ($details['product_type'] ?? '')) === 'hotel'
            || $firstType === 'hotel';

        $firstItem = $items[0] ?? [];
        $itemDetails = is_array($firstItem['item_details'] ?? null) ? $firstItem['item_details'] : [];
        $segments = is_array($details['segments'] ?? null) ? $details['segments'] : [];

        if ($segments === []) {
            $segments = is_array($itemDetails['segments'] ?? null) ? $itemDetails['segments'] : [];
        }

        if ($segments === [] && is_array($bookingFlightData)) {
            $segments = is_array($bookingFlightData['segments'] ?? null) ? $bookingFlightData['segments'] : [];
        }

        $segments = $this->mergeSegmentMetadata(
            is_array($segments) ? $segments : [],
            is_array($itemDetails['segments'] ?? null) ? $itemDetails['segments'] : [],
            is_array($bookingFlightData['segments'] ?? null) ? $bookingFlightData['segments'] : [],
        );

        $firstSegment = is_array($segments[0] ?? null) ? $segments[0] : [];
        $hasSegments = $segments !== [];
        $passengers = $this->mergePassengerRecords(
            is_array($passengers) ? $passengers : [],
            is_array($guests) ? $guests : [],
            is_array($itemDetails['guests'] ?? null) ? $itemDetails['guests'] : [],
            is_array($itemDetails['passengers'] ?? null) ? $itemDetails['passengers'] : [],
        );
        $pnr = $details['pnr'] ?? ($itemDetails['pnr'] ?? ($firstItem['provider_reference'] ?? null));
        $hotel = $isHotel ? $this->buildHotelSummary($details, $firstItem, $itemDetails, $requestPayload, $responsePayload) : null;

        if (count($items) === 1) {
            $onlyItem = $items[0];
            $isDuplicateFlightItem = ($onlyItem['type'] ?? null) === 'flight'
                && ($onlyItem['provider_reference'] ?? null) === $pnr
                && $hasSegments;

            if ($isDuplicateFlightItem) {
                $items = [];
            }
        }

        if ($isHotel) {
            $items = [];
        }

        $coveredDetailKeys = [
            'provider_status',
            'pnr',
            'airline',
            'airline_code',
            'passenger_name',
            'origin',
            'destination',
            'departure_time',
            'product_subtype',
            'product_type',
            'title',
            'quantity',
            'hotel_id',
            'hotel_name',
            'city_id',
            'city_name',
            'country',
            'source',
            'offer_id',
            'room_name',
            'room_type',
            'board',
            'check_in',
            'check_out',
            'nights',
            'rooms',
            'adults',
            'children',
            'guests_count',
            'stars',
            'address',
            'image_url',
            'guests',
            'items',
            'booking_reference',
            'contact',
            'payment',
            'metadata',
            'provider_order_number',
            'booking_flight_data',
            'segments',
            'baggage',
            'fare_rules',
            'rules',
            'trip_type',
            'cities',
            'countries',
            'return_date',
            'seed_context',
        ];

        $baggage = $this->resolveBaggage($details, $itemDetails, is_array($bookingFlightData) ? $bookingFlightData : [], $segments);
        $fareRules = $this->resolveFareRules($details, $itemDetails, is_array($bookingFlightData) ? $bookingFlightData : [], $responsePayload, $requestPayload);

        $extra = [];

        foreach ($details as $key => $value) {
            if (in_array($key, $coveredDetailKeys, true) || $value === null || $value === '') {
                continue;
            }

            $extra[$key] = $value;
        }

        $providerOrderNumber = $details['provider_order_number']
            ?? ($responsePayload['provider_order_number'] ?? null)
            ?? ($requestPayload['provider_booking']['order_number'] ?? null)
            ?? ($requestPayload['provider_booking']['booking_reference'] ?? null);

        return [
            'service_type' => $order->service_type,
            'pnr' => $isHotel ? null : $pnr,
            'provider_order_number' => $providerOrderNumber,
            'ticket_number' => $providerOrderNumber,
            'provider_status' => $details['provider_status'] ?? ($responsePayload['status'] ?? null),
            'airline' => $isHotel ? null : ($details['airline'] ?? ($itemDetails['airline_name'] ?? null)),
            'airline_code' => $isHotel ? null : ($details['airline_code'] ?? ($itemDetails['airline_code'] ?? null)),
            'origin' => $isHotel || $hasSegments ? null : (
                $details['origin']
                ?? ($firstSegment['departure_airport'] ?? null)
                ?? (is_array($bookingFlightData) ? ($bookingFlightData['departure_airport'] ?? null) : null)
            ),
            'destination' => $isHotel || $hasSegments ? null : (
                $details['destination']
                ?? ($firstSegment['arrival_airport'] ?? null)
                ?? (is_array($bookingFlightData) ? ($bookingFlightData['arrival_airport'] ?? null) : null)
            ),
            'departure_time' => $isHotel || $hasSegments ? null : (
                $details['departure_time']
                ?? ($firstSegment['departure_time'] ?? null)
                ?? (is_array($bookingFlightData) ? ($bookingFlightData['departure_time'] ?? null) : null)
            ),
            'product_subtype' => $details['product_subtype'] ?? ($firstItem['product_subtype'] ?? null),
            'trip_type' => $isHotel ? null : ($details['trip_type'] ?? ($firstItem['product_subtype'] ?? null)),
            'hotel' => $hotel,
            'guests' => $isHotel ? $passengers : [],
            'passengers' => $passengers,
            'segments' => $isHotel ? [] : $segments,
            'segment_coupons' => $isHotel ? [] : $this->buildSegmentCouponRows(
                is_array($segments) ? $segments : [],
                $passengers,
                is_array($items) ? $items : [],
            ),
            'baggage' => $isHotel ? null : $baggage,
            'fare_rules' => $isHotel ? [] : $fareRules,
            'contact' => is_array($contact) ? $contact : [],
            'payment' => is_array($payment) ? $payment : [],
            'metadata' => is_array($metadata) ? $metadata : null,
            'items' => is_array($items) ? $items : [],
            'extra' => $extra,
            'order_context' => [
                'provider_name' => $order->provider_name,
                'service_type' => $order->service_type,
                'created_at' => $order->created_at?->toIso8601String(),
                'updated_at' => $order->updated_at?->toIso8601String(),
                'total_amount' => $canViewFinancials ? $order->total_amount : null,
                'base_amount' => $canViewFinancials ? $order->base_amount : null,
                'tax_amount' => $canViewFinancials ? $order->tax_amount : null,
                'currency' => $canViewFinancials ? $order->currency : null,
                'customer_phone' => $order->customer?->phone,
                'payment_status' => $order->payment_status,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $firstItem
     * @param  array<string, mixed>  $itemDetails
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $responsePayload
     * @return array<string, mixed>
     */
    private function buildHotelSummary(
        array $details,
        array $firstItem,
        array $itemDetails,
        array $requestPayload,
        array $responsePayload,
    ): array {
        $providerBooking = is_array($responsePayload['provider_booking'] ?? null)
            ? $responsePayload['provider_booking']
            : (is_array($requestPayload['provider_booking'] ?? null) ? $requestPayload['provider_booking'] : []);

        return [
            'hotel_id' => isset($details['hotel_id'])
                ? (string) $details['hotel_id']
                : (isset($itemDetails['hotel_id']) ? (string) $itemDetails['hotel_id'] : null),
            'hotel_name' => $details['hotel_name']
                ?? ($itemDetails['hotel_name'] ?? null)
                ?? ($firstItem['title'] ?? null)
                ?? ($details['title'] ?? null),
            'city_id' => isset($details['city_id'])
                ? (string) $details['city_id']
                : (isset($itemDetails['city_id']) ? (string) $itemDetails['city_id'] : null),
            'city_name' => $details['city_name'] ?? ($itemDetails['city_name'] ?? null),
            'country' => $details['country'] ?? ($itemDetails['country'] ?? null),
            'room_name' => $details['room_name'] ?? ($itemDetails['room_name'] ?? null),
            'room_type' => $details['room_type'] ?? ($itemDetails['room_type'] ?? null),
            'board' => $details['board'] ?? ($itemDetails['board'] ?? null),
            'check_in' => $details['check_in'] ?? ($itemDetails['check_in'] ?? null),
            'check_out' => $details['check_out'] ?? ($itemDetails['check_out'] ?? null),
            'nights' => $details['nights'] ?? ($itemDetails['nights'] ?? null),
            'rooms' => $details['rooms'] ?? ($itemDetails['rooms'] ?? null),
            'adults' => $details['adults'] ?? ($itemDetails['adults'] ?? null),
            'children' => $details['children'] ?? ($itemDetails['children'] ?? null),
            'guests_count' => $details['guests_count'] ?? ($itemDetails['guests_count'] ?? null),
            'stars' => $details['stars'] ?? ($itemDetails['stars'] ?? null),
            'address' => $details['address'] ?? ($itemDetails['address'] ?? null),
            'image_url' => $details['image_url'] ?? ($itemDetails['image_url'] ?? null),
            'offer_id' => isset($details['offer_id'])
                ? (string) $details['offer_id']
                : (isset($itemDetails['offer_id']) ? (string) $itemDetails['offer_id'] : null),
            'booking_reference' => $details['booking_reference']
                ?? ($providerBooking['booking_reference'] ?? null)
                ?? ($providerBooking['order_number'] ?? null),
            'booking_id' => $providerBooking['booking_id'] ?? null,
        ];
    }

    /**
     * Build compact coupon rows for the admin ticket view.
     *
     * @param  array<int, array<string, mixed>>  $segments
     * @param  array<int, array<string, mixed>>  $passengers
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function buildSegmentCouponRows(array $segments, array $passengers, array $items): array
    {
        if ($segments === []) {
            return [];
        }

        $firstItem = $items[0] ?? [];
        $itemTotal = $firstItem['total'] ?? null;
        $itemCurrency = $firstItem['currency'] ?? null;
        $passengerList = $passengers !== [] ? $passengers : [[]];
        $rows = [];

        foreach ($segments as $segmentIndex => $segment) {
            if (! is_array($segment)) {
                continue;
            }

            foreach ($passengerList as $passengerIndex => $passenger) {
                if (! is_array($passenger)) {
                    $passenger = [];
                }

                $couponNumber = $segment['coupon']
                    ?? $segment['coupon_number']
                    ?? sprintf('%02d', $segmentIndex + 1);

                $rows[] = [
                    'segment_index' => $segmentIndex,
                    'flight_number' => $segment['flight_number'] ?? null,
                    'departure_airport' => $segment['departure_airport'] ?? null,
                    'arrival_airport' => $segment['arrival_airport'] ?? null,
                    'departure_time' => $segment['departure_time'] ?? null,
                    'arrival_time' => $segment['arrival_time'] ?? null,
                    'etkt' => $this->resolveSegmentEtkt($segment, $passenger, $segmentIndex, $passengerIndex),
                    'status_code' => $this->resolveSegmentStatusCode($segment, $passenger, $segmentIndex, $passengerIndex),
                    'cabin_type' => $segment['cabin_type'] ?? null,
                    'booking_class' => $segment['class'] ?? $segment['booking_class'] ?? null,
                    'coupon' => is_string($couponNumber) || is_numeric($couponNumber) ? (string) $couponNumber : null,
                    'passenger_name' => $this->formatPassengerName($passenger),
                    'price' => $segment['price'] ?? $segment['fare'] ?? $itemTotal,
                    'currency' => $segment['currency'] ?? $itemCurrency,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $segments
     * @param  array<int, array<string, mixed>>  ...$fallbackLists
     * @return array<int, array<string, mixed>>
     */
    private function mergeSegmentMetadata(array $segments, array ...$fallbackLists): array
    {
        $merged = $segments;

        foreach ($fallbackLists as $fallbackList) {
            foreach ($fallbackList as $index => $fallback) {
                if (! is_array($fallback)) {
                    continue;
                }

                if (! isset($merged[$index])) {
                    $merged[$index] = $fallback;

                    continue;
                }

                foreach ([
                    'cabin_type',
                    'class',
                    'booking_class',
                    'action_code',
                    'segment_status',
                    'status',
                    'etkt',
                    'e_ticket',
                    'ticket_number',
                    'electronic_ticket',
                    'coupon',
                    'coupon_number',
                ] as $key) {
                    $current = $merged[$index][$key] ?? null;

                    if (($current === null || $current === '') && isset($fallback[$key]) && $fallback[$key] !== '') {
                        $merged[$index][$key] = $fallback[$key];
                    }
                }

                if (($merged[$index]['booking_class'] ?? null) === null && isset($fallback['class']) && $fallback['class'] !== '') {
                    $merged[$index]['booking_class'] = $fallback['class'];
                }
            }
        }

        return array_values($merged);
    }

    /**
     * @param  array<int, array<string, mixed>>  $passengers
     * @param  array<int, array<string, mixed>>  ...$fallbackLists
     * @return array<int, array<string, mixed>>
     */
    private function mergePassengerRecords(array $passengers, array ...$fallbackLists): array
    {
        $merged = $passengers;

        if ($merged === []) {
            foreach ($fallbackLists as $fallbackList) {
                if ($fallbackList !== []) {
                    $merged = $fallbackList;

                    break;
                }
            }
        }

        foreach ($fallbackLists as $fallbackList) {
            foreach ($fallbackList as $index => $fallback) {
                if (! is_array($fallback)) {
                    continue;
                }

                if (! isset($merged[$index])) {
                    $merged[$index] = $fallback;

                    continue;
                }

                foreach (['tickets', 'etkt', 'e_ticket', 'ticket_number', 'electronic_ticket'] as $key) {
                    $current = $merged[$index][$key] ?? null;

                    if (($current === null || $current === '') && isset($fallback[$key]) && $fallback[$key] !== '') {
                        $merged[$index][$key] = $fallback[$key];
                    }
                }
            }
        }

        return array_values($merged);
    }

    /**
     * @param  array<string, mixed>  $segment
     * @param  array<string, mixed>  $passenger
     */
    private function resolveSegmentStatusCode(array $segment, array $passenger, int $segmentIndex, int $passengerIndex): ?string
    {
        foreach (['action_code', 'segment_status', 'status'] as $key) {
            $value = $segment[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $tickets = is_array($passenger['tickets'] ?? null) ? $passenger['tickets'] : [];

        foreach ($tickets as $ticket) {
            if (! is_array($ticket)) {
                continue;
            }

            $coupons = is_array($ticket['coupons'] ?? null) ? $ticket['coupons'] : [];

            foreach ($coupons as $couponIndex => $coupon) {
                if (! is_array($coupon)) {
                    continue;
                }

                $couponSegmentIndex = $coupon['segment_index'] ?? $couponIndex;
                $couponPassengerIndex = $coupon['passenger_index'] ?? $passengerIndex;

                if ((int) $couponSegmentIndex !== $segmentIndex || (int) $couponPassengerIndex !== $passengerIndex) {
                    continue;
                }

                foreach (['action_code', 'status', 'segment_status'] as $key) {
                    $value = $coupon[$key] ?? null;

                    if (is_string($value) && $value !== '') {
                        return $value;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $passenger
     */
    private function formatPassengerName(array $passenger): ?string
    {
        $title = isset($passenger['title']) && $passenger['title'] !== ''
            ? strtoupper(trim((string) $passenger['title'])).' '
            : '';
        $name = trim(($passenger['first_name'] ?? '').' '.($passenger['last_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        return strtoupper(trim($title.$name));
    }

    /**
     * @param  array<string, mixed>  $segment
     * @param  array<string, mixed>  $passenger
     */
    private function resolveSegmentEtkt(array $segment, array $passenger, int $segmentIndex, int $passengerIndex): ?string
    {
        foreach (['etkt', 'e_ticket', 'ticket_number', 'electronic_ticket'] as $key) {
            $value = $segment[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        foreach (['etkt', 'e_ticket', 'ticket_number', 'electronic_ticket'] as $key) {
            $value = $passenger[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $tickets = is_array($passenger['tickets'] ?? null) ? $passenger['tickets'] : [];

        foreach ($tickets as $ticketIndex => $ticket) {
            if (! is_array($ticket)) {
                continue;
            }

            $number = $ticket['number'] ?? $ticket['ticket_number'] ?? $ticket['etkt'] ?? null;
            $coupons = is_array($ticket['coupons'] ?? null) ? $ticket['coupons'] : [];

            if ($coupons !== []) {
                foreach ($coupons as $couponIndex => $coupon) {
                    if (! is_array($coupon)) {
                        continue;
                    }

                    $couponSegmentIndex = $coupon['segment_index'] ?? $couponIndex;
                    $couponPassengerIndex = $coupon['passenger_index'] ?? $passengerIndex;

                    if ((int) $couponSegmentIndex !== $segmentIndex || (int) $couponPassengerIndex !== $passengerIndex) {
                        continue;
                    }

                    $couponNumber = $coupon['number'] ?? $coupon['etkt'] ?? $number;

                    if (! is_string($couponNumber) || $couponNumber === '') {
                        continue;
                    }

                    $couponSuffix = $coupon['coupon'] ?? $coupon['coupon_number'] ?? null;

                    if ($couponSuffix !== null && $couponSuffix !== '') {
                        return str_contains($couponNumber, '/')
                            ? $couponNumber
                            : $couponNumber.'/'.ltrim((string) $couponSuffix, '/');
                    }

                    return $couponNumber;
                }
            }

            if (is_string($number) && $number !== '' && ($ticketIndex === $passengerIndex || count($tickets) === 1)) {
                $couponSuffix = $segment['coupon'] ?? $segment['coupon_number'] ?? sprintf('%02d', $segmentIndex + 1);

                return str_contains($number, '/')
                    ? $number
                    : $number.'/'.ltrim((string) $couponSuffix, '/');
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $itemDetails
     * @param  array<string, mixed>  $bookingFlightData
     * @param  list<array<string, mixed>>  $segments
     * @return array{
     *   cabin: ?string,
     *   checked: ?string,
     *   pieces: ?string,
     *   notes: ?string,
     *   cabin_pieces: ?string,
     *   checked_pieces: ?string,
     *   cabin_weight: ?string,
     *   checked_weight: ?string
     * }|null
     */
    private function resolveBaggage(array $details, array $itemDetails, array $bookingFlightData, array $segments): ?array
    {
        $candidates = [
            $details['baggage'] ?? null,
            $itemDetails['baggage'] ?? null,
            $bookingFlightData['baggage'] ?? null,
            $segments[0]['baggage'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate) || $candidate === []) {
                continue;
            }

            $cabin = $this->firstNonEmptyString($candidate, [
                'cabin', 'cabin_baggage', 'carry_on', 'hand_baggage', 'cabin_bag',
            ]);
            $checked = $this->firstNonEmptyString($candidate, [
                'checked', 'checked_baggage', 'hold', 'checked_bag', 'allowance',
            ]);
            $pieces = $this->firstNonEmptyString($candidate, ['pieces', 'piece', 'quantity']);
            $notes = $this->firstNonEmptyString($candidate, ['notes', 'note', 'description', 'text']);
            $cabinPieces = $this->firstNonEmptyString($candidate, ['cabin_pieces', 'cabin_count', 'hand_pieces']);
            $checkedPieces = $this->firstNonEmptyString($candidate, ['checked_pieces', 'checked_count', 'hold_pieces']);
            $cabinWeight = $this->firstNonEmptyString($candidate, ['cabin_weight', 'cabin_kg', 'hand_weight']);
            $checkedWeight = $this->firstNonEmptyString($candidate, ['checked_weight', 'checked_kg', 'hold_weight']);

            if ($cabin === null && $checked === null && $pieces === null && $notes === null
                && $cabinPieces === null && $checkedPieces === null
                && $cabinWeight === null && $checkedWeight === null) {
                $cabin = isset($candidate['cabin_kg']) ? ((string) $candidate['cabin_kg']).'kg' : null;
                $checked = isset($candidate['checked_kg']) ? ((string) $candidate['checked_kg']).'kg' : null;
            }

            if ($cabin === null && $checked === null && $pieces === null && $notes === null
                && $cabinPieces === null && $checkedPieces === null
                && $cabinWeight === null && $checkedWeight === null) {
                continue;
            }

            $cabinParsed = $this->parseAllowanceLabel($cabin);
            $checkedParsed = $this->parseAllowanceLabel($checked);

            return [
                'cabin' => $cabin,
                'checked' => $checked,
                'pieces' => $pieces,
                'notes' => $notes,
                'cabin_pieces' => $cabinPieces ?? $cabinParsed['count'],
                'checked_pieces' => $checkedPieces ?? $checkedParsed['count'],
                'cabin_weight' => $cabinWeight ?? $cabinParsed['weight'],
                'checked_weight' => $checkedWeight ?? $checkedParsed['weight'],
            ];
        }

        // Scalar fallbacks sometimes stored beside segments.
        $cabin = $this->firstNonEmptyString($details, ['cabin_baggage', 'hand_baggage'])
            ?? $this->firstNonEmptyString($itemDetails, ['cabin_baggage', 'hand_baggage']);
        $checked = $this->firstNonEmptyString($details, ['checked_baggage', 'baggage_allowance'])
            ?? $this->firstNonEmptyString($itemDetails, ['checked_baggage', 'baggage_allowance']);

        if ($cabin === null && $checked === null) {
            return null;
        }

        $cabinParsed = $this->parseAllowanceLabel($cabin);
        $checkedParsed = $this->parseAllowanceLabel($checked);

        return [
            'cabin' => $cabin,
            'checked' => $checked,
            'pieces' => null,
            'notes' => null,
            'cabin_pieces' => $cabinParsed['count'],
            'checked_pieces' => $checkedParsed['count'],
            'cabin_weight' => $cabinParsed['weight'],
            'checked_weight' => $checkedParsed['weight'],
        ];
    }

    /**
     * @return array{count: ?string, weight: ?string}
     */
    private function parseAllowanceLabel(?string $label): array
    {
        if ($label === null || trim($label) === '') {
            return ['count' => null, 'weight' => null];
        }

        if (preg_match('/(\d+)\s*[x×*]\s*(\d+(?:\.\d+)?)\s*kg/iu', $label, $matches) === 1) {
            return [
                'count' => $matches[1],
                'weight' => $matches[2].'kg',
            ];
        }

        $count = null;
        $weight = null;
        if (preg_match('/(\d+(?:\.\d+)?)\s*kg/iu', $label, $weightMatch) === 1) {
            $weight = $weightMatch[1].'kg';
        }
        if (preg_match('/(\d+)\s*(?:pc|pcs|piece|pieces|bag|bags)/iu', $label, $countMatch) === 1) {
            $count = $countMatch[1];
        }

        return ['count' => $count, 'weight' => $weight];
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $itemDetails
     * @param  array<string, mixed>  $bookingFlightData
     * @param  array<string, mixed>  $responsePayload
     * @param  array<string, mixed>  $requestPayload
     * @return list<array{title: ?string, text: string}>
     */
    private function resolveFareRules(
        array $details,
        array $itemDetails,
        array $bookingFlightData,
        array $responsePayload,
        array $requestPayload,
    ): array {
        $candidates = [
            $details['fare_rules'] ?? null,
            $details['rules'] ?? null,
            $itemDetails['fare_rules'] ?? null,
            $itemDetails['rules'] ?? null,
            $bookingFlightData['fare_rules'] ?? null,
            $bookingFlightData['rules'] ?? null,
            $responsePayload['fare_rules'] ?? null,
            $requestPayload['fare_rules'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeFareRules($candidate);
            if ($normalized !== []) {
                return $normalized;
            }
        }

        return [];
    }

    /**
     * @return list<array{title: ?string, text: string}>
     */
    private function normalizeFareRules(mixed $raw): array
    {
        if (is_string($raw)) {
            $text = trim($raw);

            return $text === '' ? [] : [['title' => null, 'text' => $text]];
        }

        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $rules = [];

        foreach ($raw as $key => $value) {
            if (is_string($value)) {
                $text = trim($value);
                if ($text === '') {
                    continue;
                }
                $rules[] = [
                    'title' => is_string($key) ? $key : null,
                    'text' => $text,
                ];

                continue;
            }

            if (! is_array($value)) {
                continue;
            }

            $text = $this->firstNonEmptyString($value, [
                'text', 'description', 'rule', 'value', 'content', 'body',
            ]);
            if ($text === null) {
                continue;
            }

            $title = $this->firstNonEmptyString($value, ['title', 'name', 'label', 'type', 'code']);
            if ($title === null && is_string($key)) {
                $title = $key;
            }

            $rules[] = [
                'title' => $title,
                'text' => $text,
            ];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<string>  $keys
     */
    private function firstNonEmptyString(array $source, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $source)) {
                continue;
            }
            $value = $source[$key];
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
            if (! is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return null;
    }

    public function resolveTicketNumber(Order $order): ?string
    {
        $ticket = $this->build($order, false);
        $ticketNumber = $ticket['provider_order_number'] ?? null;

        return is_string($ticketNumber) && $ticketNumber !== '' ? $ticketNumber : null;
    }
}
