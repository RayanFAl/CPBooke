<?php

namespace App\Modules\Monitoring\Services;

use App\Models\UserApiLog;
use App\Support\Logging\PayloadRedactor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Schema;

class UserApiTrafficAdminService
{
    public function __construct(
        private readonly PayloadRedactor $redactor,
    ) {
    }

    /**
     * @param  array{user_id?: int|null, method?: string|null, path?: string|null, status_code?: int|null, search?: string|null}  $filters
     * @return array{logs: LengthAwarePaginator, filters: array<string, mixed>}
     */
    public function list(array $filters = [], int $perPage = 40): array
    {
        if (! Schema::hasTable('user_api_logs')) {
            return [
                'logs' => new Paginator([], 0, $perPage, 1, [
                    'path' => Paginator::resolveCurrentPath(),
                    'pageName' => 'page',
                ]),
                'filters' => $filters,
            ];
        }

        $userId = isset($filters['user_id']) && $filters['user_id'] !== '' && $filters['user_id'] !== null
            ? (int) $filters['user_id']
            : null;
        $method = strtoupper(trim((string) ($filters['method'] ?? '')));
        $path = trim((string) ($filters['path'] ?? ''));
        $statusCode = isset($filters['status_code']) && $filters['status_code'] !== '' && $filters['status_code'] !== null
            ? (int) $filters['status_code']
            : null;
        $search = trim((string) ($filters['search'] ?? ''));

        $logs = UserApiLog::query()
            ->with(['user:id,name,full_name,email,phone'])
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('method', $method))
            ->when($path !== '', fn ($query) => $query->where('path', 'like', '%'.$path.'%'))
            ->when($statusCode !== null, fn ($query) => $query->where('status_code', $statusCode))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner
                        ->where('path', 'like', '%'.$search.'%')
                        ->orWhere('route_name', 'like', '%'.$search.'%')
                        ->orWhere('ip_address', 'like', '%'.$search.'%')
                        ->orWhere('correlation_id', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $inner->orWhere('user_id', (int) $search)
                            ->orWhere('id', (int) $search)
                            ->orWhere('status_code', (int) $search);
                    }
                });
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (UserApiLog $log): array => $this->serializeSummary($log));

        return [
            'logs' => $logs,
            'filters' => [
                'user_id' => $userId,
                'method' => $method,
                'path' => $path,
                'status_code' => $statusCode,
                'search' => $search,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeDetail(UserApiLog $log): array
    {
        $log->loadMissing(['user:id,name,full_name,email,phone']);

        $sanitizer = $this->detailSanitizer();

        [$requestBody, $requestTruncated] = $sanitizer->sanitizePayload($log->request_body);
        [$responseBody, $responseTruncated] = $sanitizer->sanitizePayload($log->response_body);
        [$requestQuery] = $sanitizer->sanitizePayload($log->request_query);
        [$requestHeaders] = $sanitizer->sanitizePayload($log->request_headers);

        return [
            ...$this->serializeSummary($log),
            'request_headers' => $requestHeaders,
            'request_query' => $requestQuery,
            'request_body' => $requestBody,
            'response_body' => $responseBody,
            'request_truncated' => (bool) $log->request_truncated || $requestTruncated,
            'response_truncated' => (bool) $log->response_truncated || $responseTruncated,
            'user_agent' => $sanitizer->sanitizeErrorMessage($log->user_agent),
            'correlation_id' => $log->correlation_id,
            'route_name' => $log->route_name,
            'bodies_sanitized' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(UserApiLog $log): array
    {
        return [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'method' => $log->method,
            'path' => $log->path,
            'route_name' => $log->route_name,
            'status_code' => $log->status_code,
            'duration_ms' => $log->duration_ms,
            'ip_address' => $log->ip_address,
            'occurred_at' => optional($log->occurred_at)?->toIso8601String(),
            'user' => $log->user ? [
                'id' => $log->user->id,
                'name' => $log->user->full_name ?: $log->user->name,
                'email' => $log->user->email,
                'phone' => $log->user->phone,
            ] : null,
        ];
    }

    private function detailSanitizer(): PayloadRedactor
    {
        return $this->redactor->withKeys(
            config('user_api_logging.redact_keys', []),
            (int) config('user_api_logging.max_body_chars', 50000),
        );
    }
}
