<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Models\ProviderApiEvent;
use App\Models\ProviderApiLog;
use App\Models\User;
use App\Models\UserApiLog;
use App\Modules\Api\Orders\Services\BooknowOrderSyncService;
use App\Modules\ProviderHealth\Services\ProviderApiEventRecorder;
use App\Modules\Providers\Services\ProviderApiHttpClient;
use App\Support\Logging\RequestCorrelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

class RequestCorrelationTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_id_takes_precedence_over_correlation_id(): void
    {
        $response = $this->withHeaders([
            'X-Request-Id' => 'req-priority-1',
            'X-Correlation-Id' => 'corr-secondary-1',
        ])->getJson('/api/v1/home/content');

        $response->assertOk()->assertHeader('X-Correlation-Id', 'req-priority-1');
    }

    public function test_correlation_id_used_when_request_id_absent(): void
    {
        $this->withHeaders([
            'X-Correlation-Id' => 'corr-only-abc',
        ])->getJson('/api/v1/home/content')
            ->assertOk()
            ->assertHeader('X-Correlation-Id', 'corr-only-abc');
    }

    public function test_missing_headers_generate_uuid_v4(): void
    {
        $response = $this->getJson('/api/v1/home/content');
        $response->assertOk();
        $id = $response->headers->get('X-Correlation-Id');

        $this->assertIsString($id);
        $this->assertTrue(Str::isUuid($id));
        $this->assertLessThanOrEqual(RequestCorrelation::MAX_LENGTH, strlen($id));
    }

    public function test_invalid_empty_oversized_and_unsafe_values_generate_uuid(): void
    {
        $cases = [
            '',
            '   ',
            str_repeat('a', 65),
            'bad value with spaces',
            'has/slash',
            "evil\ninjection",
        ];

        foreach ($cases as $invalid) {
            $response = $this->withHeaders([
                'X-Request-Id' => $invalid,
            ])->getJson('/api/v1/home/content');

            $response->assertOk();
            $id = $response->headers->get('X-Correlation-Id');
            $this->assertTrue(Str::isUuid((string) $id), 'Expected UUID for invalid: '.json_encode($invalid));
            $this->assertNotSame(trim($invalid), $id);
        }
    }

    public function test_same_id_throughout_request_and_user_api_log(): void
    {
        config(['user_api_logging.enabled' => true]);

        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]);
        Sanctum::actingAs($user);

        $response = $this->withHeaders([
            'X-Request-Id' => 'lifecycle-corr-42',
        ])->getJson('/api/v1/auth/me');

        $response->assertOk()->assertHeader('X-Correlation-Id', 'lifecycle-corr-42');

        $log = UserApiLog::query()->where('path', '/api/v1/auth/me')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('lifecycle-corr-42', $log->correlation_id);
    }

    public function test_provider_meta_log_reuses_request_correlation_not_search_uuid(): void
    {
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
            'queue.default' => 'sync',
        ]);

        $this->configureBooknowProvider();
        Sanctum::actingAs(User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]));

        $outboundCorrelation = null;
        Http::fake(function (HttpRequest $request) use (&$outboundCorrelation) {
            $outboundCorrelation = $request->header('X-Correlation-Id')[0]
                ?? $request->header('X-Correlation-Id')
                ?? null;

            $url = $request->url();
            $isSearch = str_contains($url, '/flights/search') && ! str_contains($url, 'results');
            if ($isSearch) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        'uuid' => 'search-uuid-meta',
                        'providers' => [['id' => 12, 'code' => '8U', 'name' => 'Africana']],
                    ],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [
                    'status' => 'complete',
                    'offers' => [[
                        'offer_id' => 'off_abc123',
                        'provider_id' => 12,
                        'airline_code' => '8U',
                        'airline_name' => 'Africana',
                        'pricing' => ['total' => 850, 'currency' => 'LYD', 'base' => 800, 'tax' => 50, 'cabin' => 'economy'],
                        'itineraries' => [[
                            'segments' => [[
                                'carrierCode' => '8U',
                                'number' => '801',
                                'departure' => ['iataCode' => 'MJI', 'at' => '2026-12-24T08:30:00'],
                                'arrival' => ['iataCode' => 'TUN', 'at' => '2026-12-24T10:45:00'],
                            ]],
                        ]],
                    ]],
                ],
            ], 200);
        });

        $response = $this->withHeaders([
            'X-Request-Id' => 'flight-corr-shared',
        ])->postJson('/api/v1/flights/search-cache', [
            'origin' => 'MJI',
            'destination' => 'TUN',
            'date' => '2026-12-24',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
            'force_refresh' => true,
        ]);

        $response->assertOk()->assertHeader('X-Correlation-Id', 'flight-corr-shared');

        $searchLog = ProviderApiLog::query()->where('endpoint_key', 'flight.search')->latest('id')->first();
        $this->assertNotNull($searchLog);
        $this->assertSame('flight-corr-shared', $searchLog->correlation_id);
        $this->assertSame('search-uuid-meta', $searchLog->context['search_uuid'] ?? null);
        $this->assertSame('search_uuid', $searchLog->reference_type);
        $this->assertSame('search-uuid-meta', $searchLog->reference_id);
        $this->assertNotSame('search-uuid-meta', $searchLog->correlation_id);

        $this->assertSame('flight-corr-shared', $outboundCorrelation);
    }

    public function test_custom_configured_correlation_header_takes_precedence(): void
    {
        $provider = Provider::query()->create([
            'key' => Provider::KEY_BOOKNOW,
            'name' => 'BookNow',
            'status' => Provider::STATUS_ACTIVE,
        ]);

        $config = ProviderApiConfig::query()->create([
            'provider_id' => $provider->id,
            'environment' => ProviderApiConfig::ENVIRONMENT_PRODUCTION,
            'base_url' => 'https://agency.example.test/v1',
            'auth_type' => ProviderApiConfig::AUTH_BEARER_TOKEN,
            'access_token' => 'tok',
            'status' => ProviderApiConfig::STATUS_ACTIVE,
            'timeout' => 5,
            'custom_headers' => [
                'X-Correlation-Id' => 'custom-configured-corr',
            ],
        ]);
        $config->setRelation('provider', $provider);

        request()->attributes->set(RequestCorrelation::ATTRIBUTE_KEY, 'request-attr-corr');

        Http::fake([
            'https://agency.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        app(ProviderApiHttpClient::class)->get($config, '/ping');

        Http::assertSent(function (HttpRequest $request): bool {
            $header = $request->header('X-Correlation-Id');
            $value = is_array($header) ? ($header[0] ?? null) : $header;

            return $value === 'custom-configured-corr';
        });
    }

    public function test_sync_background_fallback_when_no_request_correlation(): void
    {
        request()->headers->remove('X-Request-Id');
        request()->headers->remove('X-Correlation-Id');
        request()->attributes->remove(RequestCorrelation::ATTRIBUTE_KEY);

        $service = app(BooknowOrderSyncService::class);
        $method = new ReflectionMethod($service, 'buildCorrelationId');
        $method->setAccessible(true);

        $fallback = (string) $method->invoke($service, 'BOOK99');
        $this->assertMatchesRegularExpression('/^CP-BOOK99-[A-Z0-9]{5}$/', $fallback);
    }

    public function test_sync_reuses_resolved_request_correlation(): void
    {
        request()->attributes->set(RequestCorrelation::ATTRIBUTE_KEY, 'sync-http-corr');

        $service = app(BooknowOrderSyncService::class);
        $method = new ReflectionMethod($service, 'buildCorrelationId');
        $method->setAccessible(true);

        $this->assertSame('sync-http-corr', $method->invoke($service, 'BOOK99'));
    }

    public function test_provider_event_metadata_includes_correlation_when_present(): void
    {
        request()->attributes->set(RequestCorrelation::ATTRIBUTE_KEY, 'event-corr-9');

        $provider = Provider::query()->create([
            'name' => 'Events Provider',
            'key' => 'events_'.uniqid(),
            'status' => Provider::STATUS_ACTIVE,
        ]);

        app(ProviderApiEventRecorder::class)->recordSyncSuccess($provider, 12, 99);

        $event = ProviderApiEvent::query()->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame('event-corr-9', $event->metadata['correlation_id'] ?? null);
    }

    public function test_resolver_rejects_oversized_without_truncating(): void
    {
        $resolver = app(RequestCorrelation::class);
        $oversized = str_repeat('b', 65);
        $this->assertFalse($resolver->isValid($oversized));

        $request = request();
        $request->headers->set('X-Request-Id', $oversized);
        $request->attributes->remove(RequestCorrelation::ATTRIBUTE_KEY);

        $resolved = $resolver->resolve($request);
        $this->assertTrue(Str::isUuid($resolved));
        $this->assertNotSame($oversized, $resolved);
    }

    private function configureBooknowProvider(): void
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
}
