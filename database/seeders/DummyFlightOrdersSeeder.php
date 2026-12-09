<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo flight bookings: one-way, round-trip, and multi-city (4 countries).
 */
class DummyFlightOrdersSeeder extends Seeder
{
    public function run(): void
    {
        $customer = User::query()
            ->where('email', 'a.rayan@median.ly')
            ->first()
            ?? User::query()->where('account_type', User::ACCOUNT_TYPE_CUSTOMER)->orderBy('id')->first();

        if ($customer === null) {
            $customer = User::factory()->create([
                'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
                'is_admin' => false,
                'email' => 'demo.flyer@example.com',
                'name' => 'Demo Flyer',
            ]);
        }

        $passenger = [
            'type' => 'adult',
            'first_name' => 'RAYAN',
            'last_name' => 'FATHI',
            'dob' => '1998-05-10',
            'gender' => 'M',
            'nationality' => 'LY',
            'passport_number' => 'AB1234567',
            'passport_expiry' => '2030-01-01',
            'passport_issue_country' => 'LY',
        ];

        $contact = [
            'first_name' => 'RAYAN',
            'last_name' => 'FATHI',
            'email' => $customer->email,
            'phone' => '+218943215277',
        ];

        $this->upsertOrder([
            'customer_id' => $customer->id,
            'provider_name' => 'Buraq Air',
            'external_booking_id' => 'dummy-oneway-001',
            'booking_reference' => 'CP-DUMMY-OW',
            'status' => Order::STATUS_TICKETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_CARD,
            'source' => Order::SOURCE_ADMIN_MANUAL,
            'service_type' => Order::SERVICE_TYPE_FLIGHT,
            'currency' => 'LYD',
            'total_amount' => 590.00,
            'final_amount' => 590.00,
            'base_amount' => 520.00,
            'tax_amount' => 70.00,
            'details' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'oneWay',
                'product_subtype' => 'oneway',
                'pnr' => 'DUMMYOW',
                'airline' => 'Buraq Air',
                'airline_code' => 'BM',
                'origin' => 'MJI',
                'destination' => 'TUN',
                'departure_time' => '2026-06-20 10:25:00',
                'provider_order_number' => 'DUM-OW-001',
                'baggage' => [
                    'cabin' => '1×7kg',
                    'checked' => '1×23kg',
                    'notes' => 'One cabin bag + one checked bag per adult.',
                ],
                'fare_rules' => [
                    ['title' => 'Changes', 'text' => 'Date change allowed with fee of 80 LYD before departure.'],
                    ['title' => 'Refund', 'text' => 'Non-refundable after ticketing. No-show forfeits the fare.'],
                    ['title' => 'Baggage', 'text' => 'Checked baggage 23kg. Excess weight charged at airport rates.'],
                ],
                'segments' => [
                    $this->segment('BM0400', 'MJI', 'TUN', '2026-06-20 10:25:00', '2026-06-20 11:35:00', 'Y'),
                ],
            ],
            'request_payload' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'oneWay',
                'passengers' => [$passenger],
                'contact' => $contact,
                'items' => [[
                    'type' => 'flight',
                    'product_type' => 'ticket',
                    'product_subtype' => 'oneway',
                    'provider_reference' => 'DUMMYOW',
                    'total' => 590.00,
                    'currency' => 'LYD',
                ]],
            ],
            'response_payload' => [
                'provider_order_number' => 'DUM-OW-001',
                'status' => 'ticketed',
                'passengers' => [$passenger],
                'contact' => $contact,
            ],
        ]);

        $this->upsertOrder([
            'customer_id' => $customer->id,
            'provider_name' => 'Turkish Airlines',
            'external_booking_id' => 'dummy-roundtrip-001',
            'booking_reference' => 'CP-DUMMY-RT',
            'status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_WALLET,
            'source' => Order::SOURCE_ADMIN_MANUAL,
            'service_type' => Order::SERVICE_TYPE_FLIGHT,
            'currency' => 'LYD',
            'total_amount' => 1850.00,
            'final_amount' => 1850.00,
            'base_amount' => 1620.00,
            'tax_amount' => 230.00,
            'details' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'roundTrip',
                'product_subtype' => 'roundtrip',
                'pnr' => 'DUMMYRT',
                'airline' => 'Turkish Airlines',
                'airline_code' => 'TK',
                'origin' => 'MJI',
                'destination' => 'IST',
                'departure_time' => '2026-07-05 08:10:00',
                'return_date' => '2026-07-15',
                'provider_order_number' => 'DUM-RT-001',
                'baggage' => [
                    'cabin' => '1×8kg',
                    'checked' => '2×23kg',
                    'notes' => 'Round-trip allowance applies on both directions.',
                ],
                'fare_rules' => [
                    ['title' => 'Changes', 'text' => 'Free date change once more than 48h before departure; otherwise 120 LYD fee.'],
                    ['title' => 'Refund', 'text' => 'Refundable with 25% penalty before departure.'],
                    ['title' => 'No-show', 'text' => 'No-show on outbound cancels the return segment.'],
                ],
                'segments' => [
                    $this->segment('TK1489', 'MJI', 'IST', '2026-07-05 08:10:00', '2026-07-05 13:40:00', 'Y'),
                    $this->segment('TK1488', 'IST', 'MJI', '2026-07-15 14:20:00', '2026-07-15 16:55:00', 'Y'),
                ],
            ],
            'request_payload' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'roundTrip',
                'passengers' => [$passenger],
                'contact' => $contact,
                'items' => [[
                    'type' => 'flight',
                    'product_type' => 'ticket',
                    'product_subtype' => 'roundtrip',
                    'provider_reference' => 'DUMMYRT',
                    'total' => 1850.00,
                    'currency' => 'LYD',
                ]],
            ],
            'response_payload' => [
                'provider_order_number' => 'DUM-RT-001',
                'status' => 'confirmed',
                'passengers' => [$passenger],
                'contact' => $contact,
            ],
        ]);

        $this->upsertOrder([
            'customer_id' => $customer->id,
            'provider_name' => 'Emirates',
            'external_booking_id' => 'dummy-multicity-001',
            'booking_reference' => 'CP-DUMMY-MC',
            'status' => Order::STATUS_TICKETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_CARD,
            'source' => Order::SOURCE_ADMIN_MANUAL,
            'service_type' => Order::SERVICE_TYPE_FLIGHT,
            'currency' => 'LYD',
            'total_amount' => 3420.00,
            'final_amount' => 3420.00,
            'base_amount' => 2980.00,
            'tax_amount' => 440.00,
            'details' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'multiCity',
                'product_subtype' => 'multicity',
                'pnr' => 'DUMMYMC',
                'airline' => 'Emirates',
                'airline_code' => 'EK',
                'origin' => 'MJI',
                'destination' => 'DXB',
                'departure_time' => '2026-08-01 07:00:00',
                'provider_order_number' => 'DUM-MC-001',
                'cities' => ['MJI', 'TUN', 'IST', 'DXB'],
                'countries' => ['LY', 'TN', 'TR', 'AE'],
                'baggage' => [
                    'cabin' => '1×7kg',
                    'checked' => '1×30kg',
                    'notes' => 'Multi-city: checked allowance is total for the itinerary, not per leg.',
                ],
                'fare_rules' => [
                    ['title' => 'Changes', 'text' => 'Each unused segment can be changed for 150 LYD + fare difference.'],
                    ['title' => 'Refund', 'text' => 'Partially used tickets are refundable only for unused segments, minus fees.'],
                    ['title' => 'Stopovers', 'text' => 'Stopovers in Tunis and Istanbul are included as booked.'],
                ],
                'segments' => [
                    // 4 countries: Libya → Tunisia → Turkey → UAE
                    $this->segment('BM0400', 'MJI', 'TUN', '2026-08-01 07:00:00', '2026-08-01 08:15:00', 'Y'),
                    $this->segment('TU714', 'TUN', 'IST', '2026-08-03 11:30:00', '2026-08-03 15:55:00', 'Y'),
                    $this->segment('TK760', 'IST', 'DXB', '2026-08-06 22:10:00', '2026-08-07 03:40:00', 'Y'),
                ],
            ],
            'request_payload' => [
                'seed_context' => 'dummy_flight_orders',
                'trip_type' => 'multiCity',
                'passengers' => [$passenger],
                'contact' => $contact,
                'items' => [[
                    'type' => 'flight',
                    'product_type' => 'ticket',
                    'product_subtype' => 'multicity',
                    'provider_reference' => 'DUMMYMC',
                    'total' => 3420.00,
                    'currency' => 'LYD',
                ]],
            ],
            'response_payload' => [
                'provider_order_number' => 'DUM-MC-001',
                'status' => 'ticketed',
                'passengers' => [$passenger],
                'contact' => $contact,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertOrder(array $attributes): Order
    {
        $existing = Order::query()
            ->where(function ($query) use ($attributes): void {
                $query->where('booking_reference', $attributes['booking_reference'])
                    ->orWhere('external_booking_id', $attributes['external_booking_id']);
            })
            ->first();

        if ($existing !== null) {
            $existing->fill($attributes);
            $existing->save();

            return $existing->fresh();
        }

        return Order::query()->create($attributes);
    }

    /**
     * @return array<string, mixed>
     */
    private function segment(
        string $flightNumber,
        string $from,
        string $to,
        string $depart,
        string $arrive,
        string $cabin,
    ): array {
        return [
            'flight_number' => $flightNumber,
            'departure_airport' => $from,
            'arrival_airport' => $to,
            'departure_time' => $depart,
            'arrival_time' => $arrive,
            'action_code' => 'HK',
            'cabin_type' => $cabin,
            'class' => $cabin,
            'etkt' => '999 '.fake()->numerify('##########').'/01',
        ];
    }
}
