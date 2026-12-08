<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Models\ProviderApiLog;
use App\Models\User;
use App\Modules\Providers\Services\ProviderApiOutboundMetaLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

class ProviderFlightMetaLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'flights.enabled' => true,
            'flights.swr_enabled' => false,
            'flights.async_miss_enabled' => false,
            'flights.agency_fill_timeout_seconds' => 5,
            'flights.agency_result_polls' => 2,
            'flights.agency_result_poll_sleep_ms' => 1,
            'provider_api.base_url' => 'https://agency.example.test/agency/median/api/v1',
            'provider_api.access_token' => 'test-token-secret',
            'provider_api.environment' => 'production',
            'provider_api.auth_type' => 'bearer_token',
            'provider_api_logging.flight_meta_logging_enabled' => true,
            'provider_api_logging.flight_results_log_mode' => 'failures_and_first_success',
            'provider_api_logging.flight_results_dedupe_ttl_minutes' => 10,
            'queue.default' => 'sync',
        ]);
    }

    public function test_flight_search_writes_metadata_only_provider_logs(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgency();

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-24',
            'force_refresh' => true,
        ]))->assertOk();

        $searchLog = ProviderApiLog::query()
            ->where('endpoint_key', 'flight.search')
            ->latest('id')
            ->first();

        $this->assertNotNull($searchLog);
        $this->assertNull($searchLog->request_body);
        $this->assertNull($searchLog->response_body);
        $this->assertTrue((bool) ($searchLog->context['meta_only'] ?? false));
        $this->assertNotEmpty($searchLog->context['search_uuid'] ?? null);

        $all = json_encode(ProviderApiLog::query()->get()->toArray());
        $this->assertStringNotContainsString('off_abc123', (string) $all);
        $this->assertStringNotContainsString('test-token-secret', (string) $all);
    }

    public function test_results_success_logs_are_deduplicated_per_provider(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgency();

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-25',
            'force_refresh' => true,
        ]))->assertOk();

        $resultLogs = ProviderApiLog::query()
            ->where('endpoint_key', 'flight.results')
            ->where('success', true)
            ->get();

        $this->assertLessThanOrEqual(1, $resultLogs->count());
        foreach ($resultLogs as $log) {
            $this->assertNull($log->request_body);
            $this->assertNull($log->response_body);
            $this->assertTrue((bool) ($log->context['meta_only'] ?? false));
        }
    }

    public function test_logging_failure_does_not_break_search(): void
    {
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgency();

        $this->mock(ProviderApiOutboundMetaLogger::class, function ($mock) {
            $mock->shouldReceive('logFlightCall')->andThrow(new \RuntimeException('meta logger boom'));
        });

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-24',
            'force_refresh' => true,
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.offers.0.offer_signature', '8U|801|MJI|TUN|2026-12-24T08:30:00');
    }

    public function test_failures_only_mode_suppresses_successful_results_logs(): void
    {
        config(['provider_api_logging.flight_results_log_mode' => 'failures_only']);
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgency();

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-24',
            'force_refresh' => true,
        ]))->assertOk();

        $this->assertGreaterThan(0, ProviderApiLog::query()->where('endpoint_key', 'flight.search')->count());
        $this->assertSame(0, ProviderApiLog::query()
            ->where('endpoint_key', 'flight.results')
            ->where('success', true)
            ->count());
    }

    public function test_failures_only_mode_still_logs_failed_results(): void
    {
        config(['provider_api_logging.flight_results_log_mode' => 'failures_only']);
        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgencyWithFailedResults();

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-24',
            'force_refresh' => true,
        ]));

        $failures = ProviderApiLog::query()
            ->where('endpoint_key', 'flight.results')
            ->where('success', false)
            ->get();

        $this->assertGreaterThan(0, $failures->count());
        foreach ($failures as $log) {
            $this->assertNull($log->request_body);
            $this->assertNull($log->response_body);
        }
    }

    public function test_invalid_results_mode_falls_back_and_warns(): void
    {
        $warnings = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$warnings): void {
            if ($event->level === 'warning') {
                $warnings[] = $event;
            }
        });

        config(['provider_api_logging.flight_results_log_mode' => 'not-a-real-mode']);

        $logger = app(ProviderApiOutboundMetaLogger::class);
        $modeMethod = new ReflectionMethod($logger, 'resolvedResultsLogMode');
        $modeMethod->setAccessible(true);
        $this->assertSame('failures_and_first_success', $modeMethod->invoke($logger));

        $this->assertTrue(collect($warnings)->contains(function (MessageLogged $event): bool {
            return str_contains((string) $event->message, 'provider_api.flight_results_log_mode_invalid')
                && ($event->context['fallback'] ?? null) === 'failures_and_first_success'
                && ! str_contains(json_encode($event->context) ?: '', 'token');
        }));

        $this->configureProvider();
        Sanctum::actingAs($this->customer());
        $this->fakeAgency();

        $this->postJson('/api/v1/flights/search-cache', $this->payload([
            'date' => '2026-12-24',
            'force_refresh' => true,
        ]))->assertOk();

        $this->assertLessThanOrEqual(1, ProviderApiLog::query()
            ->where('endpoint_key', 'flight.results')
            ->where('success', true)
            ->count());
    }

    public function test_dedupe_ttl_defaults_and_clamps_safely(): void
    {
        $logger = app(ProviderApiOutboundMetaLogger::class);
        $method = new ReflectionMethod($logger, 'resolvedResultsDedupeTtlMinutes');
        $method->setAccessible(true);

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 10]);
        $this->assertSame(10, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 3]);
        $this->assertSame(3, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 0]);
        $this->assertSame(10, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => -5]);
        $this->assertSame(10, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 1]);
        $this->assertSame(1, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 60]);
        $this->assertSame(60, $method->invoke($logger));

        config(['provider_api_logging.flight_results_dedupe_ttl_minutes' => 999]);
        $this->assertSame(60, $method->invoke($logger));
    }

    public function test_dedupe_key_format_unchanged_and_custom_ttl_applied(): void
    {
        config([
            'provider_api_logging.flight_results_log_mode' => 'failures_and_first_success',
            'provider_api_logging.flight_results_dedupe_ttl_minutes' => 7,
        ]);

        $key = 'provider_api_log:flight_results:search-uuid-meta:12';
        Cache::forget($key);

        $logger = app(ProviderApiOutboundMetaLogger::class);
        $method = new ReflectionMethod($logger, 'shouldLogResults');
        $method->setAccessible(true);

        $ttlMethod = new ReflectionMethod($logger, 'resolvedResultsDedupeTtlMinutes');
        $ttlMethod->setAccessible(true);
        $this->assertSame(7, $ttlMethod->invoke($logger));

        $this->assertTrue($method->invoke($logger, 'search-uuid-meta', 12, true));
        $this->assertTrue(Cache::has($key));
        $this->assertFalse($method->invoke($logger, 'search-uuid-meta', 12, true));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
        ], $overrides);
    }

    private function configureProvider(): void
    {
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
            'access_token' => 'test-token-secret',
            'status' => ProviderApiConfig::STATUS_ACTIVE,
            'timeout' => 30,
        ]);
    }

    private function fakeAgency(): void
    {
        $offer = $this->sampleOffer();

        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($offer) {
            $url = $request->url();
            $isSearch = str_contains($url, '/flights/search') && ! str_contains($url, 'results');

            if ($isSearch) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        'uuid' => 'search-uuid-meta',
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

    private function fakeAgencyWithFailedResults(): void
    {
        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            $isSearch = str_contains($url, '/flights/search') && ! str_contains($url, 'results');

            if ($isSearch) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        'uuid' => 'search-uuid-fail',
                        'providers' => [
                            ['id' => 12, 'code' => '8U', 'name' => 'Africana'],
                        ],
                    ],
                ], 200);
            }

            return Http::response(['success' => false, 'message' => 'upstream timeout'], 502);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleOffer(): array
    {
        return [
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
                    'departure' => ['iataCode' => 'MJI', 'at' => '2026-12-24T08:30:00'],
                    'arrival' => ['iataCode' => 'TUN', 'at' => '2026-12-24T10:45:00'],
                ]],
            ]],
        ];
    }

    private function customer(): User
    {
        return User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]);
    }
}
