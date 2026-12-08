<?php

namespace Tests\Feature;

use App\Jobs\CleanupMonitoringDataJob;
use App\Models\ApplicationEvent;
use App\Models\Provider;
use App\Models\ProviderApiLog;
use App\Models\User;
use App\Models\UserApiLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CleanupMonitoringDataJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_api_logs_older_than_retention_are_deleted(): void
    {
        config([
            'user_api_logging.retention_days' => 30,
            'monitoring.retention.provider_api_logs_days' => 30,
        ]);

        $user = User::factory()->create();

        $fresh = UserApiLog::query()->create([
            'user_id' => $user->id,
            'method' => 'GET',
            'path' => '/api/v1/auth/me',
            'status_code' => 200,
            'duration_ms' => 10,
            'occurred_at' => now()->subDays(5),
        ]);

        $stale = UserApiLog::query()->create([
            'user_id' => $user->id,
            'method' => 'GET',
            'path' => '/api/v1/home/content',
            'status_code' => 200,
            'duration_ms' => 12,
            'occurred_at' => now()->subDays(31),
        ]);

        $provider = Provider::query()->create([
            'name' => 'Cleanup Provider',
            'key' => 'cleanup_provider_'.uniqid(),
            'status' => Provider::STATUS_ACTIVE,
        ]);

        $freshProviderLog = ProviderApiLog::query()->create([
            'provider_id' => $provider->id,
            'service' => 'flights',
            'endpoint_key' => 'search',
            'endpoint_label' => 'Search',
            'endpoint_path' => '/search',
            'http_method' => 'POST',
            'status_code' => 200,
            'success' => true,
            'occurred_at' => now()->subDays(2),
        ]);

        $staleProviderLog = ProviderApiLog::query()->create([
            'provider_id' => $provider->id,
            'service' => 'flights',
            'endpoint_key' => 'search',
            'endpoint_label' => 'Search',
            'endpoint_path' => '/search',
            'http_method' => 'POST',
            'status_code' => 200,
            'success' => true,
            'occurred_at' => now()->subDays(45),
        ]);

        (new CleanupMonitoringDataJob)->handle();

        $this->assertDatabaseHas('user_api_logs', ['id' => $fresh->id]);
        $this->assertDatabaseMissing('user_api_logs', ['id' => $stale->id]);
        $this->assertDatabaseHas('provider_api_logs', ['id' => $freshProviderLog->id]);
        $this->assertDatabaseMissing('provider_api_logs', ['id' => $staleProviderLog->id]);
    }

    public function test_zero_retention_skips_deletion(): void
    {
        config([
            'user_api_logging.retention_days' => 0,
            'monitoring.retention.provider_api_logs_days' => 0,
            'monitoring.retention.application_events_days' => 0,
            'monitoring.retention.health_checks_days' => 0,
            'monitoring.retention.api_events_days' => 0,
            'audit.retention_days' => 0,
        ]);

        $warnings = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$warnings): void {
            if ($event->level === 'warning') {
                $warnings[] = $event;
            }
        });

        $user = User::factory()->create();
        $stale = $this->createUserLog($user, now()->subDays(90));

        (new CleanupMonitoringDataJob)->handle();

        $this->assertDatabaseHas('user_api_logs', ['id' => $stale->id]);
        $this->assertTrue(collect($warnings)->contains(
            fn (MessageLogged $event): bool => str_contains((string) $event->message, 'monitoring.cleanup_invalid_retention')
                && ($event->context['reason'] ?? null) === 'non_positive'
        ));
    }

    public function test_negative_and_invalid_retention_skip_deletion(): void
    {
        config([
            'user_api_logging.retention_days' => -7,
            'monitoring.retention.provider_api_logs_days' => 'not-a-number',
            'monitoring.retention.application_events_days' => 30,
            'monitoring.retention.health_checks_days' => 14,
            'monitoring.retention.api_events_days' => 30,
            'audit.retention_days' => 180,
        ]);

        $user = User::factory()->create();
        $staleUser = $this->createUserLog($user, now()->subDays(90));

        $provider = $this->makeProvider();
        $staleProvider = $this->createProviderLog($provider, now()->subDays(90));

        (new CleanupMonitoringDataJob)->handle();

        $this->assertDatabaseHas('user_api_logs', ['id' => $staleUser->id]);
        $this->assertDatabaseHas('provider_api_logs', ['id' => $staleProvider->id]);
    }

    public function test_multiple_batches_delete_all_stale_rows(): void
    {
        config([
            'user_api_logging.retention_days' => 30,
            'monitoring.cleanup_batch_size' => 2,
            'monitoring.retention.provider_api_logs_days' => 30,
        ]);

        $user = User::factory()->create();
        $fresh = $this->createUserLog($user, now()->subDays(3));
        $staleIds = [];
        for ($i = 0; $i < 5; $i++) {
            $staleIds[] = $this->createUserLog($user, now()->subDays(40 + $i))->id;
        }

        (new CleanupMonitoringDataJob)->handle();

        $this->assertDatabaseHas('user_api_logs', ['id' => $fresh->id]);
        foreach ($staleIds as $id) {
            $this->assertDatabaseMissing('user_api_logs', ['id' => $id]);
        }
    }

    public function test_table_failure_does_not_block_other_tables(): void
    {
        config([
            'user_api_logging.retention_days' => 30,
            'monitoring.retention.provider_api_logs_days' => 30,
            'monitoring.retention.application_events_days' => 30,
            'monitoring.retention.health_checks_days' => 14,
            'monitoring.retention.api_events_days' => 30,
            'audit.retention_days' => 180,
        ]);

        $user = User::factory()->create();
        $fresh = $this->createUserLog($user, now()->subDays(2));
        $stale = $this->createUserLog($user, now()->subDays(40));

        Schema::drop('application_events');

        try {
            try {
                (new CleanupMonitoringDataJob)->handle();
                $this->fail('Expected RuntimeException after partial cleanup failure.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('application_events', $exception->getMessage());
            }

            $this->assertDatabaseHas('user_api_logs', ['id' => $fresh->id]);
            $this->assertDatabaseMissing('user_api_logs', ['id' => $stale->id]);
        } finally {
            if (! Schema::hasTable('application_events')) {
                Schema::create('application_events', function ($table): void {
                    $table->id();
                    $table->string('category')->nullable();
                    $table->string('severity')->nullable();
                    $table->string('source')->nullable();
                    $table->text('message')->nullable();
                    $table->json('context')->nullable();
                    $table->timestamp('created_at')->nullable();
                });
            }
        }
    }

    public function test_schedule_registers_without_overlapping_cleanup(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())->first(
            fn ($event): bool => ($event->description ?? null) === 'cleanup-monitoring-data'
        );

        $this->assertNotNull($event, 'Scheduled cleanup-monitoring-data event was not registered.');
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame('30 2 * * *', $event->expression);
    }

    public function test_job_registers_without_overlapping_middleware(): void
    {
        $middleware = (new CleanupMonitoringDataJob)->middleware();
        $this->assertNotEmpty($middleware);
        $this->assertSame(
            \Illuminate\Queue\Middleware\WithoutOverlapping::class,
            $middleware[0]::class
        );
    }

    public function test_application_events_respect_positive_retention(): void
    {
        config([
            'monitoring.retention.application_events_days' => 30,
            'user_api_logging.retention_days' => 30,
            'monitoring.retention.provider_api_logs_days' => 30,
        ]);

        $fresh = ApplicationEvent::query()->create([
            'category' => ApplicationEvent::CATEGORY_SYSTEM,
            'severity' => ApplicationEvent::SEVERITY_INFO,
            'source' => 'phpunit',
            'message' => 'fresh',
            'created_at' => now()->subDays(2),
        ]);
        $stale = ApplicationEvent::query()->create([
            'category' => ApplicationEvent::CATEGORY_SYSTEM,
            'severity' => ApplicationEvent::SEVERITY_INFO,
            'source' => 'phpunit',
            'message' => 'stale',
            'created_at' => now()->subDays(45),
        ]);

        (new CleanupMonitoringDataJob)->handle();

        $this->assertDatabaseHas('application_events', ['id' => $fresh->id]);
        $this->assertDatabaseMissing('application_events', ['id' => $stale->id]);
    }

    private function createUserLog(User $user, $occurredAt): UserApiLog
    {
        return UserApiLog::query()->create([
            'user_id' => $user->id,
            'method' => 'GET',
            'path' => '/api/v1/test/'.uniqid(),
            'status_code' => 200,
            'duration_ms' => 5,
            'occurred_at' => $occurredAt,
        ]);
    }

    private function createProviderLog(Provider $provider, $occurredAt): ProviderApiLog
    {
        return ProviderApiLog::query()->create([
            'provider_id' => $provider->id,
            'service' => 'flights',
            'endpoint_key' => 'search',
            'endpoint_label' => 'Search',
            'endpoint_path' => '/search',
            'http_method' => 'POST',
            'status_code' => 200,
            'success' => true,
            'occurred_at' => $occurredAt,
        ]);
    }

    private function makeProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Cleanup Provider',
            'key' => 'cleanup_provider_'.uniqid(),
            'status' => Provider::STATUS_ACTIVE,
        ]);
    }
}
