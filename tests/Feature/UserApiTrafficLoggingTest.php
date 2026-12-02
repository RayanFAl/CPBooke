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
        $this->assertSame('traffic.user@example.com', $log->request_body['login'] ?? null);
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
                ->has('logs.data', 1));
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
