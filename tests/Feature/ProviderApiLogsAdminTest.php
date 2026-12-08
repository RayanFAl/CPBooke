<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\ProviderApiLog;
use App\Models\User;
use App\Modules\Providers\Services\ProviderApiLogService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProviderApiLogsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_provider_api_logs(): void
    {
        $this->get(route('admin.provider-api-logs.index', absolute: false))
            ->assertRedirect();
    }

    public function test_admin_without_audit_permission_is_forbidden(): void
    {
        $admin = $this->makeAdmin('team_member');

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.index', absolute: false))
            ->assertForbidden();
    }

    public function test_index_excludes_request_and_response_bodies_and_shows_overview(): void
    {
        $admin = $this->makeAdmin('finance_manager');
        $provider = $this->makeProvider();

        $this->createLegacyLog($provider, [
            'success' => true,
            'status_code' => 200,
            'response_time_ms' => 100,
            'request_body' => ['passport_number' => 'P111', 'booking_id' => 'B1'],
            'response_body' => ['token' => 'secret'],
        ]);
        $this->createLegacyLog($provider, [
            'success' => false,
            'status_code' => 500,
            'response_time_ms' => 300,
            'endpoint_key' => 'sync.hotel',
            'service' => 'hotel',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/provider-api-logs/pages/Index', false)
                ->has('logs.data', 2)
                ->where('overview.total', 2)
                ->where('overview.successes', 1)
                ->where('overview.failures', 1)
                ->where('overview.success_rate', 50)
                ->where('overview.avg_response_time_ms', 200)
                ->where('retention_days', 30)
                ->missing('logs.data.0.request_body')
                ->missing('logs.data.0.response_body')
                ->missing('logs.data.0.context'));
    }

    public function test_index_filters_and_paginates(): void
    {
        $admin = $this->makeAdmin('finance_manager');
        $providerA = $this->makeProvider('booknow');
        $providerB = $this->makeProvider('booknow_hotels');

        $this->createLegacyLog($providerA, [
            'success' => true,
            'service' => 'flight',
            'endpoint_key' => 'sync.flight',
            'correlation_id' => 'CORR-A',
            'occurred_at' => now()->subDay(),
        ]);
        $this->createLegacyLog($providerB, [
            'success' => false,
            'service' => 'hotel',
            'endpoint_key' => 'sync.hotel',
            'correlation_id' => 'CORR-B',
            'occurred_at' => now(),
        ]);

        for ($i = 0; $i < 41; $i++) {
            $this->createLegacyLog($providerA, [
                'success' => true,
                'service' => 'flight',
                'endpoint_key' => 'sync.flight',
                'correlation_id' => 'CORR-PAGE-'.$i,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.index', [
                'provider_id' => $providerA->id,
                'success' => 'success',
                'service' => 'flight',
                'correlation_id' => 'CORR-PAGE',
            ], absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/provider-api-logs/pages/Index', false)
                ->has('logs.data', 40)
                ->where('logs.per_page', 40)
                ->where('overview.total', 41)
                ->where('filters.provider_id', $providerA->id)
                ->where('filters.service', 'flight'));
    }

    public function test_show_sanitizes_legacy_sensitive_payloads_on_read(): void
    {
        $admin = $this->makeAdmin('finance_manager');
        $provider = $this->makeProvider();

        $log = $this->createLegacyLog($provider, [
            'request_body' => [
                'contact' => ['email' => 'raw@example.com', 'phone' => '0911111111'],
                'passengers' => [['passport_number' => 'P999', 'seat' => '1A']],
                'authorization' => 'Bearer legacy-token',
                'booking_id' => 'KEEP-ME',
            ],
            'response_body' => ['access_token' => 'resp-secret', 'ok' => true],
            'context' => ['api_key' => 'ctx-secret', 'provider_key' => 'booknow'],
            'error_message' => 'boom for raw@example.com 998877665544',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.show', $log, absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/provider-api-logs/pages/Show', false)
                ->where('log.bodies_sanitized', true)
                ->where('log.request_body.booking_id', 'KEEP-ME')
                ->where('log.request_body.contact.email', '[REDACTED]')
                ->where('log.request_body.passengers.0.passport_number', '[REDACTED]')
                ->where('log.request_body.passengers.0.seat', '1A')
                ->where('log.request_body.authorization', '[REDACTED]')
                ->where('log.response_body.access_token', '[REDACTED]')
                ->where('log.response_body.ok', true)
                ->where('log.context.api_key', '[REDACTED]')
                ->where('log.context.provider_key', 'booknow')
                ->where('log.error_message', fn ($value) => is_string($value)
                    && ! str_contains($value, 'raw@example.com')
                    && ! str_contains($value, '998877665544')));
    }

    public function test_write_path_sanitizes_new_records(): void
    {
        $provider = $this->makeProvider();

        $log = app(ProviderApiLogService::class)->record(
            provider: $provider,
            endpointKey: 'sync.flight',
            statusCode: 200,
            success: true,
            responseTimeMs: 55,
            requestBody: [
                'email' => 'write@example.com',
                'passport_number' => 'P777',
                'booking_id' => 'SYNC-1',
                'nested' => ['token' => 'abc', 'cabin' => 'economy'],
            ],
            responseBody: ['password' => 'nope', 'status' => 'ok'],
            errorMessage: null,
            correlationId: 'WRITE-1',
            context: ['phone' => '0922222222', 'product_type' => 'flight'],
        );

        $this->assertDatabaseHas('provider_api_logs', [
            'id' => $log->id,
            'endpoint_key' => 'sync.flight',
        ]);

        $fresh = $log->fresh();
        $this->assertSame('[REDACTED]', $fresh->request_body['email'] ?? null);
        $this->assertSame('[REDACTED]', $fresh->request_body['passport_number'] ?? null);
        $this->assertSame('SYNC-1', $fresh->request_body['booking_id'] ?? null);
        $this->assertSame('[REDACTED]', $fresh->request_body['nested']['token'] ?? null);
        $this->assertSame('economy', $fresh->request_body['nested']['cabin'] ?? null);
        $this->assertSame('[REDACTED]', $fresh->response_body['password'] ?? null);
        $this->assertSame('ok', $fresh->response_body['status'] ?? null);
        $this->assertSame('[REDACTED]', $fresh->context['phone'] ?? null);
        $this->assertSame('flight', $fresh->context['product_type'] ?? null);
    }

    public function test_write_path_respects_body_size_limit_after_redaction(): void
    {
        config(['provider_api_logging.max_body_chars' => 180]);
        $provider = $this->makeProvider();

        $log = app(ProviderApiLogService::class)->record(
            provider: $provider,
            endpointKey: 'provider.connection_test',
            statusCode: 200,
            success: true,
            responseTimeMs: 10,
            requestBody: [
                'token' => 'must-not-appear',
                'blob' => str_repeat('z', 400),
            ],
        );

        $body = $log->fresh()->request_body;
        $this->assertTrue($body['_truncated'] ?? false);
        $this->assertStringNotContainsString('must-not-appear', json_encode($body));
    }

    public function test_write_and_read_sanitize_connection_test_urls(): void
    {
        $admin = $this->makeAdmin('finance_manager');
        $provider = $this->makeProvider();

        $log = app(ProviderApiLogService::class)->record(
            provider: $provider,
            endpointKey: 'provider.connection_test',
            statusCode: 200,
            success: true,
            responseTimeMs: 12,
            requestBody: [
                'url' => 'https://user:secret@agency.example/v1/health?api_key=abc&access_token=tok&origin=MJI&token=xyz',
                'environment' => 'sandbox',
            ],
        );

        $storedUrl = (string) ($log->fresh()->request_body['url'] ?? '');
        $this->assertStringContainsString('agency.example/v1/health', $storedUrl);
        $this->assertStringContainsString('origin=MJI', $storedUrl);
        $this->assertStringContainsString('REDACTED:REDACTED@', $storedUrl);
        $this->assertStringNotContainsString('user:secret@', $storedUrl);
        $this->assertStringNotContainsString('api_key=abc', $storedUrl);
        $this->assertStringNotContainsString('access_token=tok', $storedUrl);
        $this->assertStringNotContainsString('token=xyz', $storedUrl);
        $this->assertStringContainsString('api_key=%5BREDACTED%5D', $storedUrl);
        $this->assertStringContainsString('access_token=%5BREDACTED%5D', $storedUrl);
        $this->assertStringContainsString('token=%5BREDACTED%5D', $storedUrl);

        // Legacy unsanitized URL still redacted on admin read.
        $legacy = $this->createLegacyLog($provider, [
            'endpoint_key' => 'provider.connection_test',
            'endpoint_label' => 'Provider Connection Test',
            'endpoint_path' => '/',
            'http_method' => 'GET',
            'request_body' => [
                'url' => 'https://legacy:pass@agency.example/ping?api_key=legacy-key&cabin=y',
                'environment' => 'production',
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.show', $legacy, absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/provider-api-logs/pages/Show', false)
                ->where('log.bodies_sanitized', true)
                ->where('log.request_body.environment', 'production')
                ->where('log.request_body.url', fn ($value) => is_string($value)
                    && str_contains($value, 'agency.example/ping')
                    && str_contains($value, 'cabin=y')
                    && ! str_contains($value, 'pass')
                    && ! str_contains($value, 'legacy-key')));
    }

    public function test_index_coverage_note_describes_flight_metadata_logging(): void
    {
        $admin = $this->makeAdmin('finance_manager');

        $this->actingAs($admin)
            ->get(route('admin.provider-api-logs.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/provider-api-logs/pages/Index', false)
                ->where('coverage_note', fn ($note) => is_string($note)
                    && str_contains($note, 'flight search')
                    && str_contains($note, 'metadata only')
                    && str_contains($note, 'never store request or response bodies')
                    && str_contains($note, 'Not instrumented')
                    && str_contains($note, 'hotel')
                    && ! str_contains($note, 'are not instrumented')));
    }

    private function makeAdmin(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $user->syncRolesByName([$role]);

        return $user;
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createLegacyLog(Provider $provider, array $overrides = []): ProviderApiLog
    {
        return ProviderApiLog::query()->create(array_merge([
            'provider_id' => $provider->id,
            'correlation_id' => null,
            'service' => 'flight',
            'endpoint_key' => 'sync.flight',
            'endpoint_label' => 'Sync Flight Order',
            'endpoint_path' => '/api/v1/orders/sync-flight',
            'http_method' => 'POST',
            'status_code' => 200,
            'success' => true,
            'response_time_ms' => 50,
            'reference_type' => 'order',
            'reference_id' => '1',
            'request_body' => ['booking_id' => 'legacy'],
            'response_body' => ['ok' => true],
            'context' => ['provider_key' => $provider->key],
            'error_message' => null,
            'occurred_at' => now(),
        ], $overrides));
    }
}
