<?php

namespace App\Modules\Monitoring\Services;

use App\Models\Provider;
use App\Models\ProviderApiLog;
use App\Support\Logging\PayloadRedactor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Schema;

class ProviderApiTrafficAdminService
{
    private const SUMMARY_COLUMNS = [
        'provider_api_logs.id',
        'provider_api_logs.provider_id',
        'provider_api_logs.correlation_id',
        'provider_api_logs.service',
        'provider_api_logs.endpoint_key',
        'provider_api_logs.endpoint_label',
        'provider_api_logs.endpoint_path',
        'provider_api_logs.http_method',
        'provider_api_logs.status_code',
        'provider_api_logs.success',
        'provider_api_logs.response_time_ms',
        'provider_api_logs.reference_type',
        'provider_api_logs.reference_id',
        'provider_api_logs.error_message',
        'provider_api_logs.occurred_at',
    ];

    public function __construct(
        private readonly PayloadRedactor $redactor,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     logs: LengthAwarePaginator,
     *     filters: array<string, mixed>,
     *     overview: array<string, mixed>,
     *     providers: list<array{id: int, name: string, key: string|null}>,
     *     services: list<string>
     * }
     */
    public function list(array $filters = [], int $perPage = 40): array
    {
        if (! Schema::hasTable('provider_api_logs')) {
            return [
                'logs' => new Paginator([], 0, $perPage, 1, [
                    'path' => Paginator::resolveCurrentPath(),
                    'pageName' => 'page',
                ]),
                'filters' => $this->normalizeFilters($filters),
                'overview' => $this->emptyOverview(),
                'providers' => [],
                'services' => [],
            ];
        }

        $normalized = $this->normalizeFilters($filters);
        $query = $this->filteredQuery($normalized);

        $logs = (clone $query)
            ->with(['provider:id,name,key'])
            ->select(self::SUMMARY_COLUMNS)
            ->latest('provider_api_logs.occurred_at')
            ->latest('provider_api_logs.id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (ProviderApiLog $log): array => $this->serializeSummary($log));

        return [
            'logs' => $logs,
            'filters' => $normalized,
            'overview' => $this->overview($normalized),
            'providers' => $this->providerOptions(),
            'services' => $this->serviceOptions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeDetail(ProviderApiLog $log): array
    {
        $log->loadMissing(['provider:id,name,key']);

        [$requestBody, $requestTruncated] = $this->redactor->sanitizePayload($log->request_body);
        [$responseBody, $responseTruncated] = $this->redactor->sanitizePayload($log->response_body);
        [$context, $contextTruncated] = $this->redactor->sanitizePayload($log->context);

        return [
            ...$this->serializeSummary($log),
            'request_body' => $requestBody,
            'response_body' => $responseBody,
            'context' => $context,
            'request_truncated' => $requestTruncated || $this->payloadAlreadyTruncated($log->request_body),
            'response_truncated' => $responseTruncated || $this->payloadAlreadyTruncated($log->response_body),
            'context_truncated' => $contextTruncated || $this->payloadAlreadyTruncated($log->context),
            'error_message' => $this->redactor->sanitizeErrorMessage($log->error_message),
            'bodies_sanitized' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function overview(array $filters = []): array
    {
        if (! Schema::hasTable('provider_api_logs')) {
            return $this->emptyOverview();
        }

        $normalized = $this->normalizeFilters($filters);
        $row = $this->filteredQuery($normalized)
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successes')
            ->selectRaw('SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failures')
            ->selectRaw('AVG(response_time_ms) as avg_response_time_ms')
            ->first();

        $total = (int) ($row->total ?? 0);
        $successes = (int) ($row->successes ?? 0);
        $failures = (int) ($row->failures ?? 0);
        $avg = $row->avg_response_time_ms !== null ? (int) round((float) $row->avg_response_time_ms) : null;

        return [
            'total' => $total,
            'successes' => $successes,
            'failures' => $failures,
            'success_rate' => $total > 0 ? round(($successes / $total) * 100, 2) : 0.0,
            'avg_response_time_ms' => $avg,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(ProviderApiLog $log): array
    {
        return [
            'id' => $log->id,
            'provider_id' => $log->provider_id,
            'provider' => $log->provider ? [
                'id' => $log->provider->id,
                'name' => $log->provider->name,
                'key' => $log->provider->key,
            ] : null,
            'correlation_id' => $log->correlation_id,
            'service' => $log->service,
            'endpoint_key' => $log->endpoint_key,
            'endpoint_label' => $log->endpoint_label,
            'endpoint_path' => $log->endpoint_path,
            'http_method' => $log->http_method,
            'status_code' => $log->status_code,
            'success' => (bool) $log->success,
            'response_time_ms' => $log->response_time_ms,
            'reference_type' => $log->reference_type,
            'reference_id' => $log->reference_id,
            'error_summary' => $this->redactor->sanitizeErrorMessage($log->error_message),
            'occurred_at' => optional($log->occurred_at)?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        return ProviderApiLog::query()
            ->when($filters['provider_id'] !== null, fn (Builder $query) => $query->where('provider_id', $filters['provider_id']))
            ->when($filters['status_code'] !== null, fn (Builder $query) => $query->where('status_code', $filters['status_code']))
            ->when($filters['success'] !== null, fn (Builder $query) => $query->where('success', $filters['success']))
            ->when($filters['service'] !== '', fn (Builder $query) => $query->where('service', $filters['service']))
            ->when($filters['endpoint'] !== '', function (Builder $query) use ($filters): void {
                $endpoint = $filters['endpoint'];
                $query->where(function (Builder $inner) use ($endpoint): void {
                    $inner->where('endpoint_key', 'like', '%'.$endpoint.'%')
                        ->orWhere('endpoint_label', 'like', '%'.$endpoint.'%')
                        ->orWhere('endpoint_path', 'like', '%'.$endpoint.'%');
                });
            })
            ->when($filters['correlation_id'] !== '', fn (Builder $query) => $query->where('correlation_id', 'like', '%'.$filters['correlation_id'].'%'))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->where('occurred_at', '>=', $filters['date_from'].' 00:00:00'))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->where('occurred_at', '<=', $filters['date_to'].' 23:59:59'));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     provider_id: int|null,
     *     status_code: int|null,
     *     success: bool|null,
     *     service: string,
     *     endpoint: string,
     *     correlation_id: string,
     *     date_from: string,
     *     date_to: string
     * }
     */
    private function normalizeFilters(array $filters): array
    {
        $successRaw = $filters['success'] ?? null;
        $success = null;
        if ($successRaw === true || $successRaw === 1 || $successRaw === '1' || $successRaw === 'success') {
            $success = true;
        } elseif ($successRaw === false || $successRaw === 0 || $successRaw === '0' || $successRaw === 'failed') {
            $success = false;
        }

        $providerId = $filters['provider_id'] ?? null;
        $statusCode = $filters['status_code'] ?? null;

        return [
            'provider_id' => ($providerId !== null && $providerId !== '') ? (int) $providerId : null,
            'status_code' => ($statusCode !== null && $statusCode !== '') ? (int) $statusCode : null,
            'success' => $success,
            'service' => trim((string) ($filters['service'] ?? '')),
            'endpoint' => trim((string) ($filters['endpoint'] ?? '')),
            'correlation_id' => trim((string) ($filters['correlation_id'] ?? '')),
            'date_from' => trim((string) ($filters['date_from'] ?? '')),
            'date_to' => trim((string) ($filters['date_to'] ?? '')),
        ];
    }

    /**
     * @return list<array{id: int, name: string, key: string|null}>
     */
    private function providerOptions(): array
    {
        if (! Schema::hasTable('providers')) {
            return [];
        }

        return Provider::query()
            ->orderBy('name')
            ->get(['id', 'name', 'key'])
            ->map(fn (Provider $provider): array => [
                'id' => $provider->id,
                'name' => (string) $provider->name,
                'key' => $provider->key,
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function serviceOptions(): array
    {
        if (! Schema::hasTable('provider_api_logs')) {
            return [];
        }

        return ProviderApiLog::query()
            ->whereNotNull('service')
            ->distinct()
            ->orderBy('service')
            ->pluck('service')
            ->map(fn ($service): string => (string) $service)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyOverview(): array
    {
        return [
            'total' => 0,
            'successes' => 0,
            'failures' => 0,
            'success_rate' => 0.0,
            'avg_response_time_ms' => null,
        ];
    }

    private function payloadAlreadyTruncated(mixed $payload): bool
    {
        return is_array($payload) && (($payload['_truncated'] ?? false) === true);
    }
}
