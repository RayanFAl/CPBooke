<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserApiLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserApiTrafficLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_api_request_is_logged_with_redacted_secrets(): void
    {
        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'password' => 'SecretPass123!',
            'email' => 'traffic.user@example.com',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'traffic.user@example.com',
            'password' => 'SecretPass123!',
            'device_name' => 'phpunit',
        ])->assertOk();

        $log = UserApiLog::query()
            ->where('path', '/api/v1/auth/login')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('POST', $log->method);
        $this->assertSame(200, $log->status_code);
        $this->assertIsArray($log->request_body);
        $this->assertSame('[REDACTED]', $log->request_body['password'] ?? null);
        $this->assertSame('[REDACTED_EMAIL]', $log->request_body['login'] ?? null);
        $this->assertIsArray($log->response_body);
        $this->assertNotNull($log->duration_ms);
    }

    public function test_logging_can_be_disabled(): void
    {
        config(['user_api_logging.enabled' => false]);

        $user = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertDatabaseCount('user_api_logs', 0);
    }

    public function test_admin_can_view_api_traffic_index(): void
    {
        $admin = $this->makeAdmin('finance_manager');

        UserApiLog::query()->create([
            'user_id' => $admin->id,
            'method' => 'GET',
            'path' => '/api/v1/home/content',
            'route_name' => 'api.v1.home.content',
            'status_code' => 200,
            'duration_ms' => 12,
            'ip_address' => '127.0.0.1',
            'request_body' => null,
            'response_body' => ['ok' => true],
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.api-traffic.index', absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/api-traffic/pages/Index', false)
                ->has('logs.data', 1)
                ->where('retention_days', 30));
    }

    public function test_admin_show_never_returns_raw_legacy_sensitive_payloads(): void
    {
        $admin = $this->makeAdmin('finance_manager');

        $log = UserApiLog::query()->create([
            'user_id' => $admin->id,
            'method' => 'POST',
            'path' => '/api/v1/orders/legacy',
            'route_name' => 'api.v1.orders.legacy',
            'status_code' => 200,
            'duration_ms' => 44,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'LegacyAgent/1.0 contact legacy.leak@example.com',
            'correlation_id' => 'corr-keep-123',
            'request_headers' => [
                'content-type' => 'application/json',
                'authorization' => 'Bearer raw-legacy-token',
            ],
            'request_query' => [
                'token' => 'query-token-secret',
                'origin' => 'MJI',
            ],
            'request_body' => [
                'booking_id' => 'BK-SAFE-1',
                'email' => 'passenger.legacy@example.com',
                'phone' => '0912345678',
                'passport_number' => 'P9988776',
                'passenger_name' => 'Hidden Passenger',
                'access_token' => 'access-secret',
                'esim' => [
                    'iccid' => '89014103211118510720',
                    'activation_code' => 'LPA:1$example$CODE',
                    'qr_code' => 'data:image/png;base64,AAA',
                ],
                'callback_url' => 'https://user:pass@hooks.example/cb?api_key=abc&status=ok',
            ],
            'response_body' => [
                'ok' => true,
                'order_ref' => 'ORD-KEEP',
                'token' => 'response-token-secret',
                'url' => 'https://agency.example/v1?access_token=resp-tok&cabin=economy',
            ],
            'occurred_at' => now(),
        ]);

        $detail = app(\App\Modules\Monitoring\Services\UserApiTrafficAdminService::class)
            ->serializeDetail($log);
        $encoded = (string) json_encode($detail);

        $this->assertTrue($detail['bodies_sanitized'] ?? false);
        $this->assertSame('corr-keep-123', $detail['correlation_id']);
        $this->assertSame('BK-SAFE-1', $detail['request_body']['booking_id'] ?? null);
        $this->assertSame('ORD-KEEP', $detail['response_body']['order_ref'] ?? null);
        $this->assertSame(true, $detail['response_body']['ok'] ?? null);
        $this->assertSame('MJI', $detail['request_query']['origin'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['email'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['phone'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['passport_number'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['passenger_name'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['access_token'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['esim']['iccid'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['esim']['activation_code'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_body']['esim']['qr_code'] ?? null);
        $this->assertSame('[REDACTED]', $detail['response_body']['token'] ?? null);
        $this->assertSame('[REDACTED]', $detail['request_query']['token'] ?? null);
        $this->assertStringNotContainsString('passenger.legacy@example.com', $encoded);
        $this->assertStringNotContainsString('P9988776', $encoded);
        $this->assertStringNotContainsString('access-secret', $encoded);
        $this->assertStringNotContainsString('raw-legacy-token', $encoded);
        $this->assertStringNotContainsString('query-token-secret', $encoded);
        $this->assertStringNotContainsString('response-token-secret', $encoded);
        $this->assertStringNotContainsString('89014103211118510720', $encoded);
        $this->assertStringNotContainsString('LPA:1$example$CODE', $encoded);
        $this->assertStringNotContainsString('resp-tok', $encoded);
        $this->assertStringNotContainsString('legacy.leak@example.com', $encoded);
        $this->assertStringContainsString('hooks.example', $encoded);
        $this->assertStringContainsString('status=ok', $encoded);
        $this->assertStringContainsString('cabin=economy', $encoded);

        $this->actingAs($admin)
            ->get(route('admin.api-traffic.show', $log, absolute: false))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/api-traffic/pages/Show', false)
                ->where('log.bodies_sanitized', true)
                ->where('log.correlation_id', 'corr-keep-123')
                ->where('log.request_body.booking_id', 'BK-SAFE-1')
                ->where('log.request_body.email', '[REDACTED]')
                ->where('log.response_body.token', '[REDACTED]')
                ->where('log.request_query.origin', 'MJI'));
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
}
