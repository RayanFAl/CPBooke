<?php

namespace App\Jobs;

use App\Models\ApplicationEvent;
use App\Models\AuditLog;
use App\Models\ProviderApiEvent;
use App\Models\ProviderApiLog;
use App\Models\SystemHealthCheck;
use App\Models\UserApiLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class CleanupMonitoringDataJob implements ShouldQueue
{
    use Queueable;

    public const DEFAULT_BATCH_SIZE = 1000;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('cleanup-monitoring-data'))
                ->expireAfter(60 * 180)
                ->dontRelease(),
        ];
    }

    public function handle(): void
    {
        $batchSize = $this->resolvedBatchSize();
        $failures = [];

        $targets = [
            [
                'table' => 'application_events',
                'model' => ApplicationEvent::class,
                'time_column' => 'created_at',
                'retention_days' => $this->resolveRetentionDays(
                    'monitoring.retention.application_events_days',
                    30,
                    'application_events',
                ),
                'requires_schema' => false,
            ],
            [
                'table' => 'system_health_checks',
                'model' => SystemHealthCheck::class,
                'time_column' => 'created_at',
                'retention_days' => $this->resolveRetentionDays(
                    'monitoring.retention.health_checks_days',
                    14,
                    'system_health_checks',
                ),
                'requires_schema' => false,
            ],
            [
                'table' => 'provider_api_events',
                'model' => ProviderApiEvent::class,
                'time_column' => 'created_at',
                'retention_days' => $this->resolveRetentionDays(
                    'monitoring.retention.api_events_days',
                    30,
                    'provider_api_events',
                ),
                'requires_schema' => false,
            ],
            [
                'table' => 'audit_logs',
                'model' => AuditLog::class,
                'time_column' => 'created_at',
                'retention_days' => $this->resolveRetentionDays(
                    'audit.retention_days',
                    180,
                    'audit_logs',
                ),
                'requires_schema' => true,
            ],
            [
                'table' => 'user_api_logs',
                'model' => UserApiLog::class,
                'time_column' => 'occurred_at',
                'retention_days' => $this->resolveRetentionDays(
                    'user_api_logging.retention_days',
                    30,
                    'user_api_logs',
                ),
                'requires_schema' => true,
            ],
            [
                'table' => 'provider_api_logs',
                'model' => ProviderApiLog::class,
                'time_column' => 'occurred_at',
                'retention_days' => $this->resolveRetentionDays(
                    'monitoring.retention.provider_api_logs_days',
                    30,
                    'provider_api_logs',
                ),
                'requires_schema' => true,
            ],
        ];

        foreach ($targets as $target) {
            try {
                $this->cleanupTable(
                    table: $target['table'],
                    modelClass: $target['model'],
                    timeColumn: $target['time_column'],
                    retentionDays: $target['retention_days'],
                    requiresSchema: $target['requires_schema'],
                    batchSize: $batchSize,
                );
            } catch (Throwable $exception) {
                $failures[] = $target['table'];
                Log::error('monitoring.cleanup_table_failed', [
                    'table' => $target['table'],
                    'message' => $exception->getMessage(),
                    'exception' => $exception::class,
                ]);
            }
        }

        if ($failures !== []) {
            throw new RuntimeException(
                'CleanupMonitoringDataJob failed for tables: '.implode(', ', $failures)
            );
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function cleanupTable(
        string $table,
        string $modelClass,
        string $timeColumn,
        ?int $retentionDays,
        bool $requiresSchema,
        int $batchSize,
    ): void {
        if ($requiresSchema && ! Schema::hasTable($table)) {
            Log::info('monitoring.cleanup_table_skipped', [
                'table' => $table,
                'reason' => 'missing_table',
            ]);

            return;
        }

        if ($retentionDays === null || $retentionDays <= 0) {
            // resolveRetentionDays already warned for invalid/non-positive values.
            return;
        }

        $cutoff = now()->subDays($retentionDays);
        $deleted = $this->deleteOlderThanInBatches($modelClass, $timeColumn, $cutoff, $batchSize);

        Log::info('monitoring.cleanup_table_completed', [
            'table' => $table,
            'deleted' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
            'retention_days' => $retentionDays,
            'batch_size' => $batchSize,
        ]);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function deleteOlderThanInBatches(
        string $modelClass,
        string $timeColumn,
        \DateTimeInterface $cutoff,
        int $batchSize,
    ): int {
        $deletedTotal = 0;

        do {
            /** @var Builder $query */
            $query = $modelClass::query()
                ->where($timeColumn, '<', $cutoff)
                ->orderBy('id')
                ->limit($batchSize);

            $ids = $query->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }

            $deleted = $modelClass::query()->whereIn('id', $ids)->delete();
            $deletedTotal += (int) $deleted;
        } while ($deleted > 0);

        return $deletedTotal;
    }

    private function resolveRetentionDays(string $configKey, int $default, string $table): ?int
    {
        $raw = config($configKey, $default);

        if (! is_numeric($raw)) {
            Log::warning('monitoring.cleanup_invalid_retention', [
                'table' => $table,
                'config_key' => $configKey,
                'reason' => 'non_numeric',
            ]);

            return null;
        }

        $days = (int) $raw;
        if ($days <= 0) {
            Log::warning('monitoring.cleanup_invalid_retention', [
                'table' => $table,
                'config_key' => $configKey,
                'reason' => 'non_positive',
                'retention_days' => $days,
            ]);

            return null;
        }

        return $days;
    }

    private function resolvedBatchSize(): int
    {
        $configured = (int) config('monitoring.cleanup_batch_size', self::DEFAULT_BATCH_SIZE);

        return max(1, min(5000, $configured > 0 ? $configured : self::DEFAULT_BATCH_SIZE));
    }
}
