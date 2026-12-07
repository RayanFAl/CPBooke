<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiFlightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'flights.enabled' => true,
            'flights.swr_enabled' => false,
            'flights.async_miss_enabled' => false,
            'flights.use_locks' => false,
            'flights.agency_result_polls' => 1,
            'flights.agency_result_poll_sleep_ms' => 0,
            'flights.fresh_seconds' => 900,
            'flights.ttl_seconds' => 3600,
        ]);
    }

    public function test_guest_cannot_search_cache(): void
    {
        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertUnauthorized();
    }

    public function test_search_cache_validates_request(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson('/api/v1/flights/search-cache', [
            'origin' => 'M',
            'destination' => 'TUN',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation_failed');
    }

    public function test_search_cache_miss_fetches_agency_and_caches(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgencySearch();

        $first = $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking.session_usable', false)
            ->assertJsonPath('data.booking.next', 'ensure-session')
            ->assertJsonPath('data.offers.0.offer_signature', '8U|801|MJI|TUN|2026-12-24T08:30:00')
            ->assertJsonPath('data.offers.0.display.price.total', '850.00');

        $this->assertContains($first->json('data.cache.status'), ['fresh', 'stale']);
        $this->assertFalse((bool) data_get($first->json('data.offers.0.card_payload'), 'uuid'));

        Http::assertSentCount(2); // search + results

        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('data.offers.0.offer_signature', '8U|801|MJI|TUN|2026-12-24T08:30:00')
            ->assertJsonPath('data.booking.session_usable', false);

        Http::assertSentCount(2); // no extra agency calls on cache hit
    }

    public function test_search_cache_force_refresh_bypasses_cache(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgencySearch();

        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())->assertOk();
        Http::assertSentCount(2);

        $this->postJson('/api/v1/flights/search-cache', array_merge($this->searchPayload(), [
            'force_refresh' => true,
        ]))->assertOk();

        Http::assertSentCount(4);
    }

    public function test_search_cache_returns_503_when_provider_missing(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'provider_not_configured');
    }

    public function test_search_cache_returns_502_when_agency_fails(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());

        Http::fake([
            '*/flights/search' => Http::response(['message' => 'boom'], 500),
        ]);

        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'provider_unavailable');
    }

    public function test_ensure_session_remaps_offer_onto_live_uuid(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());

        $searchCalls = 0;
        Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$searchCalls) {
            $url = $request->url();
            if (str_contains($url, '/flights/search') && ! str_contains($url, 'results')) {
                $searchCalls++;
                $uuid = $searchCalls === 1 ? 'cache-session-uuid' : 'fresh-booking-uuid';
                $total = $searchCalls === 1 ? 850 : 875;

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

            if (str_contains($url, '/flights/results/')) {
                $total = $searchCalls <= 1 ? 850 : 875;

                return Http::response([
                    'success' => true,
                    'data' => [
                        'status' => 'ready',
                        'offers' => [$this->sampleOffer(total: $total)],
                    ],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        // Seed display cache first (indicative price).
        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())->assertOk();

        $this->postJson('/api/v1/flights/ensure-session', array_merge($this->searchPayload(), [
            'offer_signature' => '8U|801|MJI|TUN|2026-12-24T08:30:00',
            'preferred_provider_id' => 12,
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.session.session_usable', true)
            ->assertJsonPath('data.session.search_uuid', 'fresh-booking-uuid')
            ->assertJsonPath('data.offer.booking_session_uuid', 'fresh-booking-uuid')
            ->assertJsonPath('data.offer.matched', true)
            ->assertJsonPath('data.price_delta.live_total', '875.00')
            ->assertJsonPath('data.price_delta.changed', true);
    }

    public function test_ensure_session_returns_offer_unavailable(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());

        Http::fake([
            '*/flights/search' => Http::response([
                'success' => true,
                'data' => [
                    'uuid' => 'fresh-booking-uuid',
                    'providers' => [
                        ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                    ],
                ],
            ], 200),
            '*/flights/results/*' => Http::response([
                'success' => true,
                'data' => [
                    'status' => 'ready',
                    'offers' => [$this->sampleOffer()],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/flights/ensure-session', array_merge($this->searchPayload(), [
            'offer_signature' => 'XX|999|MJI|TUN|2026-12-24T01:00:00',
        ]))
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'offer_unavailable')
            ->assertJsonPath('data.offer_signature', 'XX|999|MJI|TUN|2026-12-24T01:00:00');
    }

    public function test_roundtrip_uses_roundtrip_agency_paths(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());

        Http::fake([
            '*/flights/roundtrip-search' => Http::response([
                'success' => true,
                'data' => [
                    'uuid' => 'rt-uuid',
                    'providers' => [
                        ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                    ],
                ],
            ], 200),
            '*/flights/roundtrip-results/*' => Http::response([
                'success' => true,
                'data' => [
                    'status' => 'ready',
                    'offers' => [$this->sampleOffer()],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/flights/search-cache', array_merge($this->searchPayload(), [
            'return_date' => '2026-12-31',
        ]))
            ->assertOk()
            ->assertJsonPath('data.offers.0.trip_type', 'roundtrip')
            ->assertJsonPath('data.booking.session_usable', false);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/flights/roundtrip-search'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/flights/roundtrip-results/'));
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
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleOffer(float|int $total = 850): array
    {
        return [
            'offer_id' => 'off_abc123',
            'airline_code' => '8U',
            'uuid' => 'should-be-stripped',
            'departure_airport' => 'MJI',
            'arrival_airport' => 'TUN',
            'departure_time' => '2026-12-24T08:30:00',
            'arrival_time' => '2026-12-24T10:45:00',
            'flight_number' => '801',
            'provider_id' => 12,
            'available_seats' => 4,
            'seats_left' => 4,
            'pricing' => [
                'total' => $total,
                'currency' => 'LYD',
                'base' => 800,
                'tax' => 50,
                'cabin' => 'economy',
            ],
        ];
    }

    private function fakeAgencySearch(string $searchUuid = 'cache-session-uuid'): void
    {
        Http::fake([
            '*/flights/search' => Http::response([
                'success' => true,
                'data' => [
                    'uuid' => $searchUuid,
                    'providers' => [
                        ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                    ],
                ],
            ], 200),
            '*/flights/results/*' => Http::response([
                'success' => true,
                'data' => [
                    'status' => 'ready',
                    'offers' => [$this->sampleOffer()],
                ],
            ], 200),
        ]);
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

    private function customer(): User
    {
        return User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]);
    }
}
