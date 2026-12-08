<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiEvent;
use App\Models\User;
use App\Modules\ProviderHealth\Services\ProviderApiEventRecorder;
use App\Modules\Providers\Services\ProviderApiMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProviderLoggingSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_logs_never_returns_raw_sensitive_payloads(): void
    {
        $provider = $this->makeProvider();

        // Bypass write redactor to simulate legacy raw storage.
        $log = \App\Models\ProviderApiLog::query()->create([
            'provider_id' => $provider->id,
            'service' => 'flight',
            'endpoint_key' => 'sync.flight',
            'endpoint_label' => 'Sync Flight Order',
            'endpoint_path' => '/api/v1/orders/sync-flight',
            'http_method' => 'POST',
            'status_code' => 200,
            'success' => true,
            'response_time_ms' => 12,
            'request_body' => [
                'email' => 'legacy@example.com',
                'passport_number' => 'P9999999',
                'booking_id' => 'KEEP',
            ],
            'response_body' => ['access_token' => 'raw-token'],
            'context' => ['api_key' => 'ctx-key'],
            'error_message' => 'fail legacy@example.com',
            'occurred_at' => now(),
        ]);

        $rows = app(ProviderApiMonitoringService::class)->recentLogs($provider);
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $log->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['bodies_sanitized'] ?? false);
        $this->assertSame('[REDACTED]', $row['request_body']['email'] ?? null);
        $this->assertSame('[REDACTED]', $row['request_body']['passport_number'] ?? null);
        $this->assertSame('KEEP', $row['request_body']['booking_id'] ?? null);
        $this->assertSame('[REDACTED]', $row['response_body']['access_token'] ?? null);
        $this->assertSame('[REDACTED]', $row['context']['api_key'] ?? null);
        $this->assertStringNotContainsString('legacy@example.com', (string) $row['error_message']);
    }

    public function test_provider_event_recorder_sanitizes_failure_messages(): void
    {
        $provider = $this->makeProvider();

        app(ProviderApiEventRecorder::class)->recordSyncFailure(
            $provider,
            40,
            new RuntimeException('Order failed for user@example.com passport CD9988776'),
        );

        $event = ProviderApiEvent::query()->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('user@example.com', (string) $event->message);
        $this->assertStringNotContainsString('CD9988776', (string) $event->message);
    }

    public function test_sync_correlation_prefers_inbound_request_id(): void
    {
        request()->attributes->set(\App\Support\Logging\RequestCorrelation::ATTRIBUTE_KEY, 'inbound-corr-123');

        $this->assertSame('inbound-corr-123', $this->invokeSyncCorrelation('BOOK99'));

        request()->headers->remove('X-Request-Id');
        request()->headers->remove('X-Correlation-Id');
        request()->attributes->remove(\App\Support\Logging\RequestCorrelation::ATTRIBUTE_KEY);

        $fallback = $this->invokeSyncCorrelation('BOOK99');
        $this->assertMatchesRegularExpression('/^CP-BOOK99-[A-Z0-9]{5}$/', $fallback);
    }

    public function test_user_api_logging_redacts_aligned_pii_keys(): void
    {
        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'email' => 'traffic.user@example.com',
            'password' => 'SecretPass123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'traffic.user@example.com',
            'password' => 'SecretPass123!',
            'device_name' => 'phpunit',
            'passport_number' => 'ZZ1234567',
            'passenger_name' => 'Hidden Name',
            'phone' => '0912345678',
            'bearer' => 'raw-bearer-value',
            'credentials' => ['user' => 'x', 'pass' => 'y'],
            'passport_issue_date' => '2020-01-01',
            'nationality_id' => 'NAT-9',
            'traveler' => [
                'bearer' => 'nested-bearer',
                'credentials' => 'nested-creds',
                'passport_issue_date' => '2019-05-05',
                'nationality_id' => 'NAT-NEST',
                'cabin' => 'economy',
            ],
        ])->assertOk();

        $log = \App\Models\UserApiLog::query()
            ->where('path', '/api/v1/auth/login')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('[REDACTED]', $log->request_body['password'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['passport_number'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['passenger_name'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['phone'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['bearer'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['credentials'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['passport_issue_date'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['nationality_id'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['traveler']['bearer'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['traveler']['credentials'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['traveler']['passport_issue_date'] ?? null);
        $this->assertSame('[REDACTED]', $log->request_body['traveler']['nationality_id'] ?? null);
        $this->assertSame('economy', $log->request_body['traveler']['cabin'] ?? null);
        $this->assertSame('phpunit', $log->request_body['device_name'] ?? null);
        $this->assertSame($user->id, $log->user_id);

        $detail = app(\App\Modules\Monitoring\Services\UserApiTrafficAdminService::class)
            ->serializeDetail($log);
        $this->assertTrue($detail['bodies_sanitized'] ?? false);
        $this->assertSame('[REDACTED]', $detail['request_body']['bearer'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['nationality_id'] ?? null);
        $this->assertSame('economy', $detail['request_body']['traveler']['cabin'] ?? null);
    }

    private function invokeSyncCorrelation(string $seed): string
    {
        $service = app(\App\Modules\Api\Orders\Services\BooknowOrderSyncService::class);
        $method = new \ReflectionMethod($service, 'buildCorrelationId');
        $method->setAccessible(true);

        return (string) $method->invoke($service, $seed);
    }

    private function makeProvider(string $key = 'booknow'): Provider
    {
        return Provider::query()->create([
            'name' => 'Provider '.$key,
            'key' => $key,
            'status' => Provider::STATUS_ACTIVE,
            'default_currency' => 'LYD',
            'integration_status' => Provider::INTEGRATION_SANDBOX,
        ]);
    }
}
