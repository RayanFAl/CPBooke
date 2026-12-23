<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds realistic hotel / insurance / eSIM orders for admin UI preview.
 *
 * Run: php artisan db:seed --class=DemoOrdersSeeder
 */
class DemoOrdersSeeder extends Seeder
{
    public function run(): void
    {
        $customer = $this->demoCustomer();

        foreach ($this->definitions($customer) as $definition) {
            Order::query()->updateOrCreate(
                ['external_booking_id' => $definition['external_booking_id']],
                $definition,
            );
        }
    }

    private function demoCustomer(): User
    {
        return User::query()->updateOrCreate(
            ['email' => 'demo.customer@booke.local'],
            [
                'name' => 'Ahmed Ali',
                'full_name' => 'Ahmed Ali',
                'phone' => '+218912345678',
                'country' => 'Libya',
                'password' => Hash::make('password'),
                'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
                'is_admin' => false,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definitions(User $customer): array
    {
        return [
            $this->hotelConfirmed($customer),
            $this->hotelPending($customer),
            $this->insuranceConfirmed($customer),
            $this->esimConfirmed($customer),
            $this->esimTurkey($customer),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hotelConfirmed(User $customer): array
    {
        $guests = [
            [
                'title' => 'Mr.',
                'first_name' => 'Ahmed',
                'last_name' => 'Ali',
                'email' => 'demo.customer@booke.local',
                'phone' => '+218912345678',
            ],
            [
                'first_name' => 'Sara',
                'last_name' => 'Ali',
            ],
        ];

        $itemDetails = [
            'hotel_id' => 'h_1001',
            'hotel_name' => 'Rixos Premium Tripoli',
            'city_id' => 'c_12',
            'city_name' => 'Tripoli',
            'country' => 'LY',
            'source' => 'booknow_hotels',
            'offer_id' => 'off_55',
            'room_name' => 'Deluxe Twin',
            'room_type' => 'deluxe',
            'board' => 'BB',
            'check_in' => '2026-08-10',
            'check_out' => '2026-08-12',
            'nights' => 2,
            'rooms' => 1,
            'adults' => 2,
            'children' => 0,
            'guests_count' => 2,
            'stars' => 5,
            'address' => 'Tripoli Corniche',
            'image_url' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800',
            'guests' => $guests,
        ];

        $items = [[
            'type' => 'hotel',
            'product_type' => 'hotel',
            'title' => 'Rixos Premium Tripoli',
            'quantity' => 1,
            'unit_price' => 850.0,
            'total' => 850.0,
            'currency' => 'LYD',
            'item_details' => $itemDetails,
        ]];

        $contact = [
            'name' => 'Ahmed Ali',
            'first_name' => 'Ahmed',
            'last_name' => 'Ali',
            'email' => 'demo.customer@booke.local',
            'phone' => '+218912345678',
        ];

        $payment = [
            'status' => 'paid',
            'method' => 'card',
            'method_code' => 1,
            'amount' => 850.0,
            'currency' => 'LYD',
            'transaction_id' => 'htl_demo_001',
            'paid_at' => '2026-07-29T12:00:00Z',
        ];

        $providerBooking = [
            'booking_id' => 'DEMO-HTL-001',
            'provider' => 'booknow_hotels',
            'provider_name' => 'booknow_hotels',
            'order_id' => '123456',
            'order_number' => 'HTL-98765',
            'booking_reference' => 'HTL-98765',
        ];

        $request = [
            'source' => 'demo_seeder',
            'product_type' => 'hotel',
            'status' => 'confirmed',
            'currency' => 'LYD',
            'grand_total' => 850.0,
            'contact' => $contact,
            'guests' => $guests,
            'passengers' => $guests,
            'provider_booking' => $providerBooking,
            'items' => $items,
            'payment' => $payment,
            'metadata' => [
                'source_screen' => 'demo_seeder',
                'booknow_booking_id' => 'DEMO-HTL-001',
            ],
        ];

        return [
            'customer_id' => $customer->id,
            'provider_name' => 'booknow_hotels',
            'source' => 'demo_seeder',
            'external_booking_id' => 'DEMO-HTL-001',
            'booking_reference' => 'CP-DEMO-HTL1',
            'status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_CARD,
            'service_type' => Order::SERVICE_TYPE_HOTEL,
            'currency' => 'LYD',
            'total_amount' => 850.00,
            'base_amount' => 800.00,
            'tax_amount' => 50.00,
            'final_amount' => 850.00,
            'internal_notes' => 'Demo hotel order — confirmed stay in Tripoli.',
            'details' => [
                'provider_status' => 'confirmed',
                'product_type' => 'hotel',
                'title' => 'Rixos Premium Tripoli',
                'quantity' => 1,
                'hotel_id' => 'h_1001',
                'hotel_name' => 'Rixos Premium Tripoli',
                'city_id' => 'c_12',
                'city_name' => 'Tripoli',
                'country' => 'LY',
                'source' => 'booknow_hotels',
                'offer_id' => 'off_55',
                'room_name' => 'Deluxe Twin',
                'room_type' => 'deluxe',
                'board' => 'BB',
                'check_in' => '2026-08-10',
                'check_out' => '2026-08-12',
                'nights' => 2,
                'rooms' => 1,
                'adults' => 2,
                'children' => 0,
                'guests_count' => 2,
                'stars' => 5,
                'address' => 'Tripoli Corniche',
                'image_url' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800',
                'guests' => $guests,
                'contact' => $contact,
                'payment' => $payment,
                'provider_order_number' => 'HTL-98765',
                'booking_reference' => 'HTL-98765',
                'items' => $items,
            ],
            'request_payload' => $request,
            'response_payload' => array_merge($request, [
                'id' => 'DEMO-HTL-001',
                'number' => 'CP-DEMO-HTL1',
                'provider_order_number' => 'HTL-98765',
                'internal_status' => 'confirmed',
            ]),
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(4),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hotelPending(User $customer): array
    {
        $guests = [
            [
                'title' => 'Ms.',
                'first_name' => 'Nour',
                'last_name' => 'Hassan',
                'email' => 'nour@example.com',
                'phone' => '+218921112233',
            ],
        ];

        $itemDetails = [
            'hotel_id' => 'h_2208',
            'hotel_name' => 'Four Seasons Tunis',
            'city_id' => 'c_88',
            'city_name' => 'Tunis',
            'country' => 'TN',
            'source' => 'booknow_hotels',
            'offer_id' => 'off_91',
            'room_name' => 'Sea View King',
            'room_type' => 'suite',
            'board' => 'HB',
            'check_in' => '2026-09-01',
            'check_out' => '2026-09-04',
            'nights' => 3,
            'rooms' => 1,
            'adults' => 1,
            'children' => 0,
            'guests_count' => 1,
            'stars' => 5,
            'address' => 'Gammarth, Tunis',
            'image_url' => 'https://images.unsplash.com/photo-1582719508461-905c673771fd?w=800',
            'guests' => $guests,
        ];

        $items = [[
            'type' => 'hotel',
            'product_type' => 'hotel',
            'title' => 'Four Seasons Tunis',
            'quantity' => 1,
            'unit_price' => 1240.0,
            'total' => 1240.0,
            'currency' => 'LYD',
            'item_details' => $itemDetails,
        ]];

        $contact = [
            'name' => 'Nour Hassan',
            'first_name' => 'Nour',
            'last_name' => 'Hassan',
            'email' => 'nour@example.com',
            'phone' => '+218921112233',
        ];

        $payment = [
            'status' => 'unpaid',
            'method' => 'wallet',
            'amount' => 1240.0,
            'currency' => 'LYD',
        ];

        $providerBooking = [
            'booking_id' => 'DEMO-HTL-002',
            'provider' => 'booknow_hotels',
            'provider_name' => 'booknow_hotels',
            'order_number' => 'HTL-55421',
            'booking_reference' => 'HTL-55421',
        ];

        $request = [
            'source' => 'demo_seeder',
            'product_type' => 'hotel',
            'status' => 'pending_payment',
            'currency' => 'LYD',
            'grand_total' => 1240.0,
            'contact' => $contact,
            'guests' => $guests,
            'passengers' => $guests,
            'provider_booking' => $providerBooking,
            'items' => $items,
            'payment' => $payment,
        ];

        return [
            'customer_id' => $customer->id,
            'provider_name' => 'booknow_hotels',
            'source' => 'demo_seeder',
            'external_booking_id' => 'DEMO-HTL-002',
            'booking_reference' => 'CP-DEMO-HTL2',
            'status' => Order::STATUS_PENDING_PAYMENT,
            'payment_status' => Order::PAYMENT_STATUS_UNPAID,
            'payment_method' => Order::PAYMENT_METHOD_WALLET,
            'service_type' => Order::SERVICE_TYPE_HOTEL,
            'currency' => 'LYD',
            'total_amount' => 1240.00,
            'base_amount' => 1100.00,
            'tax_amount' => 140.00,
            'final_amount' => 1240.00,
            'internal_notes' => 'Demo hotel order — awaiting payment.',
            'details' => [
                'provider_status' => 'pending_payment',
                'product_type' => 'hotel',
                'title' => 'Four Seasons Tunis',
                'quantity' => 1,
                'hotel_id' => 'h_2208',
                'hotel_name' => 'Four Seasons Tunis',
                'city_id' => 'c_88',
                'city_name' => 'Tunis',
                'country' => 'TN',
                'room_name' => 'Sea View King',
                'room_type' => 'suite',
                'board' => 'HB',
                'check_in' => '2026-09-01',
                'check_out' => '2026-09-04',
                'nights' => 3,
                'rooms' => 1,
                'adults' => 1,
                'children' => 0,
                'guests_count' => 1,
                'stars' => 5,
                'address' => 'Gammarth, Tunis',
                'image_url' => 'https://images.unsplash.com/photo-1582719508461-905c673771fd?w=800',
                'guests' => $guests,
                'contact' => $contact,
                'payment' => $payment,
                'provider_order_number' => 'HTL-55421',
                'booking_reference' => 'HTL-55421',
                'items' => $items,
            ],
            'request_payload' => $request,
            'response_payload' => array_merge($request, [
                'id' => 'DEMO-HTL-002',
                'number' => 'CP-DEMO-HTL2',
                'provider_order_number' => 'HTL-55421',
                'internal_status' => 'pending_payment',
            ]),
            'created_at' => now()->subDays(1),
            'updated_at' => now()->subHours(6),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function insuranceConfirmed(User $customer): array
    {
        $itemDetails = [
            'item_id' => '34',
            'provider' => 'albaraka',
            'ticket_number' => 'CMP-58737',
            'report_reference' => 'ENC789',
            'zone_id' => 1,
            'zone_name' => 'Europe',
            'duration_id' => 1,
            'duration_label' => '7 Days',
            'policy_date_from' => '2026-08-01',
            'policy_date_to' => '2026-08-07',
        ];

        $items = [[
            'type' => 'insurance',
            'product_type' => 'insurance',
            'product_subtype' => 'travel',
            'title' => 'Travel Insurance · 7 Days',
            'quantity' => 1,
            'unit_price' => 150.0,
            'total' => 150.0,
            'currency' => 'LYD',
            'item_details' => $itemDetails,
        ]];

        $contact = [
            'name' => 'Ahmed Ali',
            'first_name' => 'Ahmed',
            'last_name' => 'Ali',
            'email' => 'demo.customer@booke.local',
            'phone' => '+218912345678',
        ];

        $passengers = [
            [
                'type' => 'adult',
                'first_name' => 'Ahmed',
                'last_name' => 'Ali',
            ],
        ];

        $payment = [
            'status' => 'paid',
            'method' => 'card',
            'amount' => 150.0,
            'currency' => 'LYD',
            'transaction_id' => 'ins_demo_001',
            'paid_at' => '2026-07-20T09:30:00Z',
        ];

        $providerBooking = [
            'booking_id' => 'DEMO-INS-001',
            'provider' => 'booknow_insurance',
            'provider_name' => 'booknow_insurance',
            'order_id' => '12',
            'order_number' => 'ORD-2026-0002',
        ];

        $metadata = [
            'source_screen' => 'demo_seeder',
            'booknow_insurance_item_id' => '34',
            'related_flight_booking_id' => 'BN-FLIGHT-DEMO',
        ];

        $request = [
            'source' => 'demo_seeder',
            'product_type' => 'insurance',
            'status' => 'confirmed',
            'currency' => 'LYD',
            'grand_total' => 150.0,
            'contact' => $contact,
            'passengers' => $passengers,
            'provider_booking' => $providerBooking,
            'items' => $items,
            'payment' => $payment,
            'metadata' => $metadata,
        ];

        return [
            'customer_id' => $customer->id,
            'provider_name' => 'booknow_insurance',
            'source' => 'demo_seeder',
            'external_booking_id' => 'DEMO-INS-001',
            'booking_reference' => 'CP-DEMO-INS1',
            'status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_CARD,
            'service_type' => Order::SERVICE_TYPE_INSURANCE,
            'currency' => 'LYD',
            'total_amount' => 150.00,
            'base_amount' => 150.00,
            'tax_amount' => 0.00,
            'final_amount' => 150.00,
            'internal_notes' => 'Demo insurance policy — Europe 7 days.',
            'details' => [
                'provider_status' => 'confirmed',
                'product_type' => 'insurance',
                'product_subtype' => 'travel',
                'title' => 'Travel Insurance · 7 Days',
                'quantity' => 1,
                'item_id' => '34',
                'provider' => 'albaraka',
                'ticket_number' => 'CMP-58737',
                'report_reference' => 'ENC789',
                'zone_id' => 1,
                'zone_name' => 'Europe',
                'duration_id' => 1,
                'duration_label' => '7 Days',
                'policy_date_from' => '2026-08-01',
                'policy_date_to' => '2026-08-07',
                'contact' => $contact,
                'payment' => $payment,
                'metadata' => $metadata,
                'provider_order_number' => 'ORD-2026-0002',
                'items' => $items,
            ],
            'request_payload' => $request,
            'response_payload' => array_merge($request, [
                'id' => 'DEMO-INS-001',
                'number' => 'CP-DEMO-INS1',
                'provider_order_number' => 'ORD-2026-0002',
                'internal_status' => 'confirmed',
            ]),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(7),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function esimConfirmed(User $customer): array
    {
        $itemDetails = [
            'country' => 'TN',
            'data' => '1GB',
            'validity_days' => 30,
            'iccid' => '8901234567890123456',
            'activation_code' => 'ACTIVATION-CODE-DEMO-001',
            'qr' => 'LPA:1$rsp.example.com$ACTIVATION-CODE-DEMO-001',
        ];

        $items = [[
            'type' => 'esim',
            'product_type' => 'esim',
            'title' => 'Tunisia 1GB 30 Days',
            'quantity' => 1,
            'unit_price' => 12.5,
            'total' => 12.5,
            'currency' => 'USD',
            'item_details' => $itemDetails,
        ]];

        $contact = [
            'name' => 'Ahmed Ali',
            'first_name' => 'Ahmed',
            'last_name' => 'Ali',
            'email' => 'demo.customer@booke.local',
            'phone' => '+218912345678',
        ];

        $payment = [
            'status' => 'paid',
            'method' => 'wallet',
            'amount' => 12.5,
            'currency' => 'USD',
            'transaction_id' => 'esim_demo_001',
            'paid_at' => '2026-07-15T14:00:00Z',
        ];

        $providerBooking = [
            'booking_id' => 'DEMO-ESIM-001',
            'provider' => 'booknow_esim',
            'provider_name' => 'booknow_esim',
            'order_id' => 'BN-ESIM-7788',
            'order_number' => 'BN-ESIM-7788',
        ];

        $request = [
            'source' => 'demo_seeder',
            'product_type' => 'esim',
            'status' => 'confirmed',
            'currency' => 'USD',
            'grand_total' => 12.5,
            'contact' => $contact,
            'provider_booking' => $providerBooking,
            'items' => $items,
            'payment' => $payment,
            'metadata' => [
                'source_screen' => 'demo_seeder',
            ],
        ];

        return [
            'customer_id' => $customer->id,
            'provider_name' => 'booknow_esim',
            'source' => 'demo_seeder',
            'external_booking_id' => 'DEMO-ESIM-001',
            'booking_reference' => 'CP-DEMO-ESIM1',
            'status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_WALLET,
            'service_type' => Order::SERVICE_TYPE_ESIM,
            'currency' => 'USD',
            'total_amount' => 12.50,
            'base_amount' => 12.50,
            'tax_amount' => 0.00,
            'final_amount' => 12.50,
            'internal_notes' => 'Demo eSIM — Tunisia 1GB with activation code + QR.',
            'details' => [
                'provider_status' => 'confirmed',
                'product_type' => 'esim',
                'title' => 'Tunisia 1GB 30 Days',
                'quantity' => 1,
                'country' => 'TN',
                'data' => '1GB',
                'validity_days' => 30,
                'iccid' => '8901234567890123456',
                'activation_code' => 'ACTIVATION-CODE-DEMO-001',
                'qr' => 'LPA:1$rsp.example.com$ACTIVATION-CODE-DEMO-001',
                'contact' => $contact,
                'payment' => $payment,
                'provider_order_number' => 'BN-ESIM-7788',
                'items' => $items,
            ],
            'request_payload' => $request,
            'response_payload' => array_merge($request, [
                'id' => 'DEMO-ESIM-001',
                'number' => 'CP-DEMO-ESIM1',
                'provider_order_number' => 'BN-ESIM-7788',
                'internal_status' => 'confirmed',
            ]),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function esimTurkey(User $customer): array
    {
        $itemDetails = [
            'country' => 'TR',
            'data' => '3GB',
            'validity_days' => 7,
            'iccid' => '8901987654321098765',
            'activation_code' => 'TR-ESIM-ACT-7788',
            'qr' => 'LPA:1$rsp.example.com$TR-ESIM-ACT-7788',
        ];

        $items = [[
            'type' => 'esim',
            'product_type' => 'esim',
            'title' => 'Turkey 3GB / 7 Days',
            'quantity' => 1,
            'unit_price' => 18.0,
            'total' => 18.0,
            'currency' => 'USD',
            'item_details' => $itemDetails,
        ]];

        $contact = [
            'name' => 'Ahmed Ali',
            'first_name' => 'Ahmed',
            'last_name' => 'Ali',
            'email' => 'demo.customer@booke.local',
            'phone' => '+218912345678',
        ];

        $payment = [
            'status' => 'paid',
            'method' => 'card',
            'amount' => 18.0,
            'currency' => 'USD',
            'transaction_id' => 'esim_demo_002',
            'paid_at' => '2026-07-18T11:00:00Z',
        ];

        $providerBooking = [
            'booking_id' => 'DEMO-ESIM-002',
            'provider' => 'booknow_esim',
            'provider_name' => 'booknow_esim',
            'order_id' => 'BN-ESIM-9901',
            'order_number' => 'BN-ESIM-9901',
        ];

        $request = [
            'source' => 'demo_seeder',
            'product_type' => 'esim',
            'status' => 'confirmed',
            'currency' => 'USD',
            'grand_total' => 18.0,
            'contact' => $contact,
            'provider_booking' => $providerBooking,
            'items' => $items,
            'payment' => $payment,
            'metadata' => [
                'related_flight_booking_id' => 'BN-FLIGHT-DEMO',
            ],
        ];

        return [
            'customer_id' => $customer->id,
            'provider_name' => 'booknow_esim',
            'source' => 'demo_seeder',
            'external_booking_id' => 'DEMO-ESIM-002',
            'booking_reference' => 'CP-DEMO-ESIM2',
            'status' => Order::STATUS_CONFIRMED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_CARD,
            'service_type' => Order::SERVICE_TYPE_ESIM,
            'currency' => 'USD',
            'total_amount' => 18.00,
            'base_amount' => 18.00,
            'tax_amount' => 0.00,
            'final_amount' => 18.00,
            'internal_notes' => 'Demo eSIM — Turkey 3GB linked to a flight booking.',
            'details' => [
                'provider_status' => 'confirmed',
                'product_type' => 'esim',
                'title' => 'Turkey 3GB / 7 Days',
                'quantity' => 1,
                'country' => 'TR',
                'data' => '3GB',
                'validity_days' => 7,
                'iccid' => '8901987654321098765',
                'activation_code' => 'TR-ESIM-ACT-7788',
                'qr' => 'LPA:1$rsp.example.com$TR-ESIM-ACT-7788',
                'contact' => $contact,
                'payment' => $payment,
                'provider_order_number' => 'BN-ESIM-9901',
                'items' => $items,
            ],
            'request_payload' => $request,
            'response_payload' => array_merge($request, [
                'id' => 'DEMO-ESIM-002',
                'number' => 'CP-DEMO-ESIM2',
                'provider_order_number' => 'BN-ESIM-9901',
                'internal_status' => 'confirmed',
            ]),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ];
    }
}