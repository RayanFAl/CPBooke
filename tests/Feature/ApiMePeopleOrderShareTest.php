<?php

namespace Tests\Feature;

use App\Models\LinkedAccount;
use App\Models\Order;
use App\Models\Provider;
use App\Models\ProviderWallet;
use App\Models\SavedPassenger;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiMePeopleOrderShareTest extends TestCase
{
    use RefreshDatabase;

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'is_active' => true,
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function passportPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => SavedPassenger::TYPE_ADT,
            'first_name' => 'RITAJ',
            'last_name' => 'HEMMAL',
            'date_of_birth' => '1995-03-15',
            'gender' => SavedPassenger::GENDER_FEMALE,
            'nationality' => 'LBY',
            'document_type' => SavedPassenger::DOCUMENT_PASSPORT,
            'passport_number' => 'P12345678',
            'passport_expiry' => '2030-01-01',
            'phone' => '+218911111111',
            'email' => 'ritaj@example.com',
        ], $overrides);
    }

    private function seedBooknowProviderWallet(): void
    {
        $provider = Provider::query()->firstOrCreate(
            ['key' => Provider::KEY_BOOKNOW],
            [
                'name' => 'BookNow',
                'status' => Provider::STATUS_ACTIVE,
            ],
        );

        ProviderWallet::query()->firstOrCreate(
            [
                'provider_id' => $provider->id,
                'currency' => 'LYD',
                'environment' => ProviderWallet::ENVIRONMENT_PRODUCTION,
            ],
            [
                'balance' => '10000.00',
                'allow_negative' => true,
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $passengers
     * @return array<string, mixed>
     */
    private function flightPayload(array $passengers, string $bookingId = 'share-booking-1'): array
    {
        return [
            'source' => 'mobile_app',
            'product_type' => 'flight',
            'status' => 'confirmed',
            'currency' => 'LYD',
            'grand_total' => 590.00,
            'provider_booking' => [
                'booking_id' => $bookingId,
                'order_number' => 'WFQ0001OZ',
                'pnr' => 'AAXKDO',
                'provider_name' => 'Buraq Air',
            ],
            'contact' => [
                'first_name' => 'OWNER',
                'last_name' => 'BOOKER',
                'email' => 'owner@example.com',
                'phone' => '+218900000001',
            ],
            'passengers' => $passengers,
            'items' => [
                [
                    'type' => 'flight',
                    'product_type' => 'ticket',
                    'product_subtype' => 'oneway',
                    'provider_reference' => 'AAXKDO',
                    'total' => 590.00,
                    'currency' => 'LYD',
                    'item_details' => [
                        'pnr' => 'AAXKDO',
                        'airline_code' => 'BM',
                        'airline_name' => 'Buraq Air',
                        'segments' => [
                            [
                                'flight_number' => 'BM0400',
                                'departure_airport' => 'MJI',
                                'arrival_airport' => 'TUN',
                                'departure_time' => '2026-06-20 10:25:00',
                                'arrival_time' => '2026-06-20 10:35:00',
                            ],
                        ],
                    ],
                ],
            ],
            'payment' => [
                'status' => 'paid',
                'method' => 'card',
                'amount' => 590.00,
                'currency' => 'LYD',
            ],
        ];
    }

    public function test_customer_can_save_and_fetch_own_passport(): void
    {
        $customer = $this->customer();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/me/passenger')
            ->assertNotFound();

        $this->putJson('/api/v1/me/passenger', $this->passportPayload())
            ->assertOk()
            ->assertJsonPath('data.is_self', true)
            ->assertJsonPath('data.first_name', 'RITAJ')
            ->assertJsonPath('data.link_status', null);

        $this->getJson('/api/v1/me/passenger')
            ->assertOk()
            ->assertJsonPath('data.is_self', true)
            ->assertJsonPath('data.passport_number', 'P12345678');

        $this->putJson('/api/v1/me/passenger', $this->passportPayload([
            'first_name' => 'UPDATED',
        ]))
            ->assertOk()
            ->assertJsonPath('data.first_name', 'UPDATED');

        $this->assertSame(1, SavedPassenger::query()->where('user_id', $customer->id)->where('is_self', true)->count());
    }

    public function test_saved_passenger_exposes_link_status_and_cannot_link_self(): void
    {
        $owner = $this->customer();
        Sanctum::actingAs($owner);

        $this->putJson('/api/v1/me/passenger', $this->passportPayload())->assertOk();

        $created = $this->postJson('/api/v1/saved-passengers', $this->passportPayload([
            'first_name' => 'AHMED',
            'last_name' => 'ALI',
            'passport_number' => 'P99999999',
            'phone' => '+218922222222',
        ]))->assertCreated();

        $passengerId = $created->json('data.id');

        $this->getJson('/api/v1/saved-passengers')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $passengerId,
                'is_self' => false,
                'link_status' => 'saved',
                'linked_user_id' => null,
            ]);

        $selfId = SavedPassenger::query()->where('user_id', $owner->id)->where('is_self', true)->value('id');

        $this->postJson("/api/v1/saved-passengers/{$selfId}/link", [
            'identifier' => '1842',
            'relationship_type' => 'sibling',
        ])->assertUnprocessable();
    }

    public function test_link_saved_passenger_returns_found_false_or_pending(): void
    {
        $owner = $this->customer(['full_name' => 'Owner User']);
        $other = $this->customer([
            'phone' => '+218933333333',
            'full_name' => 'Ahmed Ali',
        ]);

        Sanctum::actingAs($owner);

        $passengerId = $this->postJson('/api/v1/saved-passengers', $this->passportPayload([
            'first_name' => 'AHMED',
            'passport_number' => 'P88888888',
        ]))->json('data.id');

        $this->postJson("/api/v1/saved-passengers/{$passengerId}/link", [
            'identifier' => '+218900000099',
            'relationship_type' => 'sibling',
            'nickname' => 'أحمد',
        ])
            ->assertOk()
            ->assertJsonPath('data.found', false);

        $this->postJson("/api/v1/saved-passengers/{$passengerId}/link", [
            'identifier' => (string) $other->customer_code,
            'relationship_type' => 'sibling',
            'nickname' => 'أحمد',
        ])
            ->assertOk()
            ->assertJsonPath('data.found', true)
            ->assertJsonPath('data.passenger.link_status', 'pending')
            ->assertJsonPath('data.passenger.linked_user_id', null);

        $this->assertDatabaseHas('linked_account_requests', [
            'from_user_id' => $owner->id,
            'to_user_id' => $other->id,
            'status' => 'pending',
        ]);
    }

    public function test_invite_and_register_creates_pending_link_without_auto_accept(): void
    {
        $owner = $this->customer();
        Sanctum::actingAs($owner);

        $passengerId = $this->postJson('/api/v1/saved-passengers', $this->passportPayload([
            'passport_number' => 'P77777777',
        ]))->json('data.id');

        $invite = $this->postJson("/api/v1/saved-passengers/{$passengerId}/invite", [
            'phone' => '+218944444444',
        ])
            ->assertOk()
            ->assertJsonPath('data.invite_status', 'invited');

        $this->assertNotEmpty($invite->json('data.invite_url'));
        $this->assertNotEmpty($invite->json('data.expires_at'));

        $this->getJson('/api/v1/saved-passengers/'.$passengerId)
            ->assertOk()
            ->assertJsonPath('data.link_status', 'invited')
            ->assertJsonPath('data.invite_status', 'invited');

        $registered = $this->postJson('/api/v1/auth/register', [
            'name' => 'Invited User',
            'email' => 'invited@example.com',
            'phone' => '+218944444444',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'device_name' => 'phpunit',
        ])->assertCreated();

        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $registered->json('data.user.customer_id'));

        $invited = User::query()->where('email', 'invited@example.com')->firstOrFail();

        $this->assertDatabaseHas('linked_account_requests', [
            'from_user_id' => $owner->id,
            'to_user_id' => $invited->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseMissing('linked_accounts', [
            'user_id' => $owner->id,
            'linked_user_id' => $invited->id,
        ]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/saved-passengers/'.$passengerId)
            ->assertOk()
            ->assertJsonPath('data.link_status', 'pending');
    }

    public function test_confirmed_order_is_shared_only_after_accepted_link(): void
    {
        $owner = $this->customer(['full_name' => 'Booker']);
        $companion = $this->customer(['full_name' => 'Companion']);
        $stranger = $this->customer();

        $passenger = SavedPassenger::factory()->create([
            'user_id' => $owner->id,
            'is_self' => false,
            'linked_user_id' => $companion->id,
            'passport_number' => 'P55555555',
        ]);

        LinkedAccount::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);
        LinkedAccount::factory()->create([
            'user_id' => $companion->id,
            'linked_user_id' => $owner->id,
        ]);

        $this->seedBooknowProviderWallet();
        Sanctum::actingAs($owner);

        $payload = $this->flightPayload([
            [
                'type' => 'adult',
                'first_name' => 'OWNER',
                'last_name' => 'BOOKER',
                'passport_number' => 'OWN123',
            ],
            [
                'type' => 'adult',
                'first_name' => 'COMPANION',
                'last_name' => 'USER',
                'passport_number' => 'P55555555',
                'saved_passenger_id' => $passenger->id,
                'linked_user_id' => (string) $companion->id,
            ],
        ]);

        $created = $this->postJson('/api/v1/orders/sync-flight', $payload)
            ->assertCreated()
            ->assertJsonPath('data.viewer_role', 'owner')
            ->assertJsonPath('data.shared_with_me', false);

        $orderId = (int) $created->json('data.cpbooke_id');

        $this->assertTrue(
            UserNotification::query()
                ->where('user_id', $companion->id)
                ->where('template_code', 'ORDER_SHARED')
                ->exists(),
        );

        Sanctum::actingAs($companion);

        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.orders.0.viewer_role', 'passenger')
            ->assertJsonPath('data.orders.0.shared_with_me', true)
            ->assertJsonMissingPath('data.orders.0.payment');

        $this->getJson('/api/v1/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.viewer_role', 'passenger')
            ->assertJsonPath('data.shared_with_me', true)
            ->assertJsonMissingPath('data.payment');

        Sanctum::actingAs($stranger);

        $this->getJson('/api/v1/orders/'.$orderId)
            ->assertForbidden();
    }

    public function test_unlinked_passenger_does_not_see_the_order(): void
    {
        $owner = $this->customer();
        $companion = $this->customer();

        $passenger = SavedPassenger::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);

        $this->seedBooknowProviderWallet();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/orders/sync-flight', $this->flightPayload([
            [
                'type' => 'adult',
                'first_name' => 'OWNER',
                'last_name' => 'BOOKER',
            ],
            [
                'type' => 'adult',
                'first_name' => 'COMPANION',
                'last_name' => 'USER',
                'saved_passenger_id' => $passenger->id,
                'linked_user_id' => (string) $companion->id,
            ],
        ], 'share-booking-unlinked'))->assertCreated();

        Sanctum::actingAs($companion);

        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(0, 'data.orders');
    }

    public function test_unlink_keeps_previous_shared_orders_readable(): void
    {
        $owner = $this->customer();
        $companion = $this->customer();

        $passenger = SavedPassenger::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);

        $link = LinkedAccount::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);
        LinkedAccount::factory()->create([
            'user_id' => $companion->id,
            'linked_user_id' => $owner->id,
        ]);

        $this->seedBooknowProviderWallet();
        Sanctum::actingAs($owner);

        $orderId = (int) $this->postJson('/api/v1/orders/sync-flight', $this->flightPayload([
            [
                'type' => 'adult',
                'first_name' => 'OWNER',
                'last_name' => 'BOOKER',
            ],
            [
                'type' => 'adult',
                'first_name' => 'COMPANION',
                'last_name' => 'USER',
                'saved_passenger_id' => $passenger->id,
                'linked_user_id' => (string) $companion->id,
            ],
        ], 'share-booking-unlink'))->json('data.cpbooke_id');

        $this->deleteJson('/api/v1/linked-accounts/'.$link->id)->assertOk();

        Sanctum::actingAs($companion);

        $this->getJson('/api/v1/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.viewer_role', 'passenger');
    }

    public function test_status_change_notifies_shared_passenger(): void
    {
        $owner = $this->customer();
        $companion = $this->customer();

        $passenger = SavedPassenger::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);

        LinkedAccount::factory()->create([
            'user_id' => $owner->id,
            'linked_user_id' => $companion->id,
        ]);
        LinkedAccount::factory()->create([
            'user_id' => $companion->id,
            'linked_user_id' => $owner->id,
        ]);

        $this->seedBooknowProviderWallet();
        Sanctum::actingAs($owner);

        $payload = $this->flightPayload([
            [
                'type' => 'adult',
                'first_name' => 'OWNER',
                'last_name' => 'BOOKER',
            ],
            [
                'type' => 'adult',
                'first_name' => 'COMPANION',
                'last_name' => 'USER',
                'saved_passenger_id' => $passenger->id,
                'linked_user_id' => (string) $companion->id,
            ],
        ], 'share-booking-status');

        $this->postJson('/api/v1/orders/sync-flight', $payload)->assertCreated();

        $payload['status'] = 'cancelled';
        $this->postJson('/api/v1/orders/sync-flight', $payload)->assertOk();

        $this->assertTrue(
            UserNotification::query()
                ->where('user_id', $companion->id)
                ->where('template_code', 'ORDER_STATUS_CHANGED')
                ->exists(),
        );

        $this->assertSame(
            Order::STATUS_CANCELLED,
            Order::query()->where('external_booking_id', 'share-booking-status')->value('status'),
        );
    }
}
