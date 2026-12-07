<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Models\User;
use App\Modules\Api\Flights\Services\FlightCalendarHintsService;
use App\Modules\Api\Flights\Support\FlightCalendarHintsKey;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiFlightsCalendarHintsTest extends TestCase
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
            'flights.agency_fill_timeout_seconds' => 5,
            'flights.agency_result_polls' => 1,
            'flights.agency_result_poll_sleep_ms' => 1,
            'flights.calendar_hints.enabled' => true,
            'flights.calendar_hints.ttl_seconds' => 1_209_600,
            'flights.calendar_hints.stale_seconds' => 86_400,
            'flights.calendar_hints.default_cabin_class' => 'economy',
            'queue.default' => 'sync',
        ]);
    }

    public function test_guest_cannot_fetch_calendar_hints(): void
    {
        $this->getJson('/api/v1/flights/calendar-hints?origin=MJI&destination=TUN&month=2026-12')
            ->assertUnauthorized();
    }

    public function test_calendar_hints_validates_month(): void
    {
        $this->actingAsCustomer();

        $this->getJson('/api/v1/flights/calendar-hints?origin=MJI&destination=TUN&month=bad')
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_search_cache_write_updates_calendar_hint_and_get_returns_month_map(): void
    {
        $this->configureProvider();
        $this->actingAsCustomer();
        $this->fakeAgencyWithPrice(850);

        $this->postJson('/api/v1/flights/search-cache', $this->searchPayload())
            ->assertOk()
            ->assertJsonPath('success', true);

        $response = $this->getJson(
            '/api/v1/flights/calendar-hints?origin=MJI&destination=TUN&month=2026-12&cabin_class=economy'
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.origin', 'MJI')
            ->assertJsonPath('data.destination', 'TUN')
            ->assertJsonPath('data.month', '2026-12')
            ->assertJsonPath('data.currency', 'LYD')
            ->assertJsonPath('data.hints.2026-12-24', 850)
            ->assertJsonPath('data.meta.updated_policy', 'min_price_with_stale_overwrite');

        $hints = $response->json('data.hints');
        $this->assertIsArray($hints);
        $this->assertCount(31, $hints);
        $this->assertNull($hints['2026-12-01']);
        $this->assertSame(850.0, (float) $hints['2026-12-24']);
    }

    public function test_cheaper_search_lowers_hint_and_immediate_higher_does_not(): void
    {
        $service = app(FlightCalendarHintsService::class);
        $criteria = FlightSearchCacheKey::normalize($this->searchPayload());

        $service->ingestFromSearchCacheWrite($criteria, [$this->card(900)]);
        $this->assertSame(900.0, $this->hintPrice('2026-12-24'));

        $service->ingestFromSearchCacheWrite($criteria, [$this->card(750)]);
        $this->assertSame(750.0, $this->hintPrice('2026-12-24'));

        $service->ingestFromSearchCacheWrite($criteria, [$this->card(999)]);
        // Fresh min window — higher price must not raise the hint.
        $this->assertSame(750.0, $this->hintPrice('2026-12-24'));
    }

    public function test_stale_hint_can_be_overwritten_by_higher_price(): void
    {
        $service = app(FlightCalendarHintsService::class);
        $criteria = FlightSearchCacheKey::normalize($this->searchPayload());

        Carbon::setTestNow(Carbon::parse('2026-12-01T10:00:00Z'));
        $service->ingestFromSearchCacheWrite($criteria, [
            $this->card(700),
        ]);
        $this->assertSame(700.0, $this->hintPrice('2026-12-24'));

        Carbon::setTestNow(Carbon::parse('2026-12-03T11:00:00Z')); // > 1 day stale
        $service->ingestFromSearchCacheWrite($criteria, [
            $this->card(880),
        ]);
        $this->assertSame(880.0, $this->hintPrice('2026-12-24'));

        Carbon::setTestNow();
    }

    public function test_route_key_normalization(): void
    {
        $a = FlightCalendarHintsKey::normalizeRoute([
            'origin' => 'mji',
            'destination' => 'tun',
            'cabin_class' => 'Economy',
        ]);
        $b = FlightCalendarHintsKey::normalizeRoute([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'cabin_class' => 'economy',
            'adults' => 1,
        ]);

        $this->assertSame($a['route_key'], $b['route_key']);
        $this->assertSame('MJI|TUN|1|0|0|economy', $a['route_key']);
        $this->assertSame(
            FlightCalendarHintsKey::monthStorageKey($a['route_hash'], '2026-12'),
            'flight_calendar_hints:v1:'.$a['route_hash'].':2026-12',
        );
    }

    private function hintPrice(string $date): ?float
    {
        $this->actingAsCustomer();
        $month = substr($date, 0, 7);
        $value = $this->getJson(
            "/api/v1/flights/calendar-hints?origin=MJI&destination=TUN&month={$month}&cabin_class=economy"
        )->json("data.hints.{$date}");

        return $value === null ? null : (float) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(float $total): array
    {
        return [
            'offer_signature' => '8U|801|MJI|TUN|2026-12-24T08:30:00',
            'display' => [
                'price' => [
                    'total' => (string) $total,
                    'currency' => 'LYD',
                ],
            ],
        ];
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

    private function fakeAgencyWithPrice(float $total): void
    {
        $offer = [
            'offer_id' => 'off_abc123',
            'provider_id' => 12,
            'airline_code' => '8U',
            'airline_name' => 'Africana',
            'pricing' => [
                'total' => $total,
                'currency' => 'LYD',
                'base' => $total - 50,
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

        Http::fake([
            '*/flights/roundtrip-search' => Http::response([
                'success' => true,
                'data' => [
                    'uuid' => 'cache-fill-uuid-'.str_replace('.', '', (string) $total),
                    'providers' => [
                        ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                    ],
                ],
            ], 200),
            '*/flights/roundtrip-results/*' => Http::response([
                'success' => true,
                'data' => [
                    'status' => 'complete',
                    'offers' => [$offer],
                ],
            ], 200),
            '*/flights/search' => Http::response([
                'success' => true,
                'data' => [
                    'uuid' => 'ow-uuid',
                    'providers' => [['id' => 12, 'code' => '8U']],
                ],
            ], 200),
            '*/flights/results/*' => Http::response([
                'success' => true,
                'data' => [
                    'status' => 'complete',
                    'offers' => [$offer],
                ],
            ], 200),
        ]);
    }
}
