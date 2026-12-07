<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Models\User;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiFlightsSearchCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'flights.enabled' => true,
            'flights.swr_enabled' => false,
            // Most cases seed cache via sync fill; async path has its own test.
            'flights.async_miss_enabled' => false,
            'flights.agency_fill_timeout_seconds' => 5,
            'flights.agency_result_polls' => 1,
            'flights.agency_result_poll_sleep_ms' => 1,
            'queue.default' => 'sync',
        ]);
    }

    public function test_guest_cannot_search_cache(): void
    {
        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertUnauthorized();
    }

    public function test_search_cache_validates_input(): void
    {
        $this->actingAsCustomer();

        $this->postJson('/api/v1/flights/search-cache', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation_failed');
    }

    public function test_search_cache_miss_fills_from_agency_and_second_call_hits_cache(): void
    {
        $this->configureProvider();
        $this->actingAsCustomer();
        $this->fakeAgencyRoundtrip();

        $first = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking.session_usable', false)
            ->assertJsonPath('data.booking.next', 'ensure-session')
            ->assertJsonPath('data.cache.status', 'fresh');

        $this->assertNotEmpty($first->json('data.offers'));
        $this->assertSame(
            false,
            $first->json('data.booking.session_usable'),
        );
        // Cached cards must not expose a live booking uuid.
        $payload = $first->json('data.offers.0.card_payload');
        $this->assertIsArray($payload);
        $this->assertArrayNotHasKey('search_uuid', $payload);
        $this->assertArrayNotHasKey('booking_session_uuid', $payload);

        Http::fake([
            '*' => Http::response(['success' => false], 500),
        ]);

        $second = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('data.booking.session_usable', false)
            ->assertJsonPath('data.offers.0.offer_signature', $first->json('data.offers.0.offer_signature'));

        $this->assertContains($second->json('data.cache.status'), ['fresh', 'stale']);
    }

    public function test_async_miss_returns_202_immediately_then_second_call_hits_cache(): void
    {
        config(['flights.async_miss_enabled' => true]);

        $this->configureProvider();
        $this->actingAsCustomer();
        $this->fakeAgencyRoundtrip();

        $sw = microtime(true);
        $first = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cache.status', 'miss')
            ->assertJsonPath('data.cache.refreshing', true)
            ->assertJsonPath('data.booking.next', 'poll')
            ->assertJsonPath('data.offers', []);
        $this->assertLessThan(
            2.0,
            microtime(true) - $sw,
            'Async miss must not wait on agency collect',
        );

        $this->assertNotEmpty($first->json('data.cache.search_id'));

        // Job is pushed to an async queue (not run inline). Fill explicitly.
        $criteria = FlightSearchCacheKey::normalize($this->searchPayload());
        app(\App\Modules\Api\Flights\Services\FlightSearchCacheService::class)
            ->refreshFromAgency($criteria);

        $second = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('data.booking.session_usable', false);

        $this->assertNotEmpty($second->json('data.offers'));
        $this->assertContains($second->json('data.cache.status'), ['fresh', 'stale']);
    }

    public function test_ensure_session_returns_live_uuid_and_match(): void
    {
        $this->configureProvider();
        $this->actingAsCustomer();

        $searchCalls = 0;
        $this->fakeAgencyRoundtripWithSearchCounter($searchCalls, [
            1 => 'cache-fill-uuid',
            2 => 'live-session-uuid-001',
        ]);

        $search = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk();
        $signature = $search->json('data.offers.0.offer_signature');
        $this->assertIsString($signature);

        $this->postJson('/api/v1/flights/ensure-session', [
            ...$this->searchPayload(),
            'offer_signature' => $signature,
            'preferred_provider_id' => 12,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.session.session_usable', true)
            ->assertJsonPath('data.session.search_uuid', 'live-session-uuid-001')
            ->assertJsonPath('data.offer.matched', true)
            ->assertJsonPath('data.offer.booking_session_uuid', 'live-session-uuid-001');
    }

    public function test_ensure_session_returns_offer_unavailable_when_no_match(): void
    {
        $this->configureProvider();
        $this->actingAsCustomer();
        $this->fakeAgencyRoundtrip();

        $this->postJson('/api/v1/flights/ensure-session', [
            ...$this->searchPayload(),
            'offer_signature' => 'ZZ|999|XXX|YYY|2099-01-01T00:00:00',
        ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'offer_unavailable');
    }

    public function test_cache_key_normalization(): void
    {
        $a = FlightSearchCacheKey::normalize([
            'origin' => 'mji',
            'destination' => 'tun',
            'date' => '2026-12-24',
            'return_date' => '2026-12-31',
            'adults' => 1,
            'cabin_class' => 'Economy',
        ]);
        $b = FlightSearchCacheKey::normalize([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'return_date' => '2026-12-31',
            'adults' => '1',
            'cabin_class' => 'economy',
        ]);

        $this->assertSame($a['cache_key'], $b['cache_key']);
        $this->assertSame('MJI|TUN|2026-12-24|2026-12-31|1|0|0|economy', $a['cache_key']);
        $this->assertStringStartsWith('flight_search_cache:v1:', $a['storage_key']);
    }

    /**
     * @return array<string, mixed>
     */
    private function searchPayload(): array
    {
        return [
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'return_date' => '2026-12-31',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
        ];
    }

    private function actingAsCustomer(): User
    {
        $customer = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]);
        Sanctum::actingAs($customer);

        return $customer;
    }

    private function configureProvider(): void
    {
        config([
            'provider_api.base_url' => 'https://agency.example.test/agency/median/api/v1',
            'provider_api.access_token' => 'test-token',
            'provider_api.environment' => 'production',
            'provider_api.auth_type' => 'bearer_token',
        ]);

        $provider = Provider::query()->create([
            'key' => Provider::KEY_BOOKNOW,
            'name' => 'BookNow',
            'status' => Provider::STATUS_ACTIVE,
        ]);

        ProviderApiConfig::query()->create([
            'provider_id' => $provider->id,
            'environment' => ProviderApiConfig::ENVIRONMENT_PRODUCTION,
            'base_url' => 'https://agency.example.test/agency/median/api/v1',
            'auth_type' => ProviderApiConfig::AUTH_BEARER_TOKEN,
            'access_token' => 'test-token',
            'status' => ProviderApiConfig::STATUS_ACTIVE,
            'timeout' => 30,
        ]);
    }

    private function fakeAgencyRoundtrip(string $liveUuid = 'cache-fill-uuid'): void
    {
        $calls = 0;
        $this->fakeAgencyRoundtripWithSearchCounter($calls, [1 => $liveUuid]);
    }

    /**
     * @param  array<int, string>  $uuidBySearchCall
     */
    private function fakeAgencyRoundtripWithSearchCounter(int &$searchCalls, array $uuidBySearchCall): void
    {
        $offer = [
            'offer_id' => 'off_abc123',
            'provider_id' => 12,
            'airline_code' => '8U',
            'airline_name' => 'Africana',
            'pricing' => [
                'total' => 850,
                'currency' => 'LYD',
                'base' => 800,
                'tax' => 50,
                'cabin' => 'economy',
            ],
            'itineraries' => [[
                'segments' => [[
                    'carrierCode' => '8U',
                    'number' => '801',
                    'departure' => [
                        'iataCode' => 'MJI',
                        'at' => '2026-12-24T08:30:00',
                    ],
                    'arrival' => [
                        'iataCode' => 'TUN',
                        'at' => '2026-12-24T10:45:00',
                    ],
                ]],
            ]],
        ];

        Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$searchCalls, $uuidBySearchCall, $offer) {
            $url = $request->url();
            $isSearch = str_contains($url, '/flights/roundtrip-search')
                || (str_contains($url, '/flights/search') && ! str_contains($url, 'results'));

            if ($isSearch) {
                $searchCalls++;
                $uuid = $uuidBySearchCall[$searchCalls]
                    ?? $uuidBySearchCall[array_key_last($uuidBySearchCall)]
                    ?? 'cache-fill-uuid';

                return Http::response([
                    'success' => true,
                    'data' => [
                        'uuid' => $uuid,
                        'providers' => [
                            ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                        ],
                    ],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [
                    'status' => 'complete',
                    'offers' => [$offer],
                ],
            ], 200);
        });
    }
}
