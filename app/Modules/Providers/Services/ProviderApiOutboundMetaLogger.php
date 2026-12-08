<?php

namespace App\Modules\Providers\Services;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Support\Logging\RequestCorrelation;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metadata-only logger for approved flight search/results outbound calls.
 * Never persists request/response bodies or auth material.
 */
class ProviderApiOutboundMetaLogger
{
    public function __construct(
        private readonly ProviderApiLogService $providerApiLogService,
        private readonly RequestCorrelation $correlation,
    ) {
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function logFlightCall(
        ProviderApiConfig $config,
        string $method,
        string $path,
        array $query,
        ?Response $response,
        int $durationMs,
        ?Throwable $exception = null,
    ): void {
        if (! (bool) config('provider_api_logging.flight_meta_logging_enabled', true)) {
            return;
        }

        $endpointKey = $this->endpointKeyForPath($path);
        if ($endpointKey === null) {
            return;
        }

        try {
            $provider = $config->relationLoaded('provider')
                ? $config->provider
                : Provider::query()->find($config->provider_id);

            if ($provider === null) {
                return;
            }

            $statusCode = $response?->status();
            $success = $exception === null && $response !== null && $response->successful();
            $searchUuid = $this->extractSearchUuid($path, $response);
            $agencyProviderId = isset($query['provider_id']) ? (int) $query['provider_id'] : null;

            if (str_starts_with($endpointKey, 'flight.') && str_contains($endpointKey, 'results')) {
                if (! $this->shouldLogResults($searchUuid, $agencyProviderId, $success)) {
                    return;
                }
            }

            $this->providerApiLogService->record(
                provider: $provider,
                endpointKey: $endpointKey,
                statusCode: $statusCode,
                success: $success,
                responseTimeMs: max(0, $durationMs),
                requestBody: null,
                responseBody: null,
                errorMessage: $exception?->getMessage()
                    ?? ($success ? null : ('HTTP '.($statusCode ?? 'error'))),
                correlationId: $this->correlation->current(),
                referenceType: $searchUuid !== null ? 'search_uuid' : null,
                referenceId: $searchUuid,
                context: [
                    'meta_only' => true,
                    'path' => $this->sanitizePath($path),
                    'agency_provider_id' => $agencyProviderId,
                    'search_uuid' => $searchUuid,
                    'http_method' => strtoupper($method),
                    'offers_count' => $this->offersCount($response),
                    'result_status' => $this->resultStatus($response),
                ],
            );
        } catch (Throwable $e) {
            Log::warning('provider_api.flight_meta_log_failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function endpointKeyForPath(string $path): ?string
    {
        $normalized = '/'.ltrim($path, '/');

        return match (true) {
            $normalized === '/flights/search' || str_starts_with($normalized, '/flights/search?') => 'flight.search',
            $normalized === '/flights/roundtrip-search' || str_starts_with($normalized, '/flights/roundtrip-search?') => 'flight.roundtrip_search',
            (bool) preg_match('#^/flights/results/[^/]+#', $normalized) => 'flight.results',
            (bool) preg_match('#^/flights/roundtrip-results/[^/]+#', $normalized) => 'flight.roundtrip_results',
            default => null,
        };
    }

    private function shouldLogResults(?string $searchUuid, ?int $agencyProviderId, bool $success): bool
    {
        $mode = $this->resolvedResultsLogMode();

        if (! $success) {
            return true;
        }

        if ($mode === 'failures_only') {
            return false;
        }

        // Deduplicate successful polls: one success log per search_uuid + agency provider.
        $key = 'provider_api_log:flight_results:'.($searchUuid ?: 'unknown').':'.($agencyProviderId ?? 'none');

        return Cache::add($key, true, now()->addMinutes($this->resolvedResultsDedupeTtlMinutes()));
    }

    private function resolvedResultsLogMode(): string
    {
        $configured = strtolower(trim((string) config(
            'provider_api_logging.flight_results_log_mode',
            'failures_and_first_success',
        )));

        if (in_array($configured, ['failures_and_first_success', 'failures_only'], true)) {
            return $configured;
        }

        Log::warning('provider_api.flight_results_log_mode_invalid', [
            'configured' => mb_substr($configured, 0, 80),
            'fallback' => 'failures_and_first_success',
        ]);

        return 'failures_and_first_success';
    }

    private function resolvedResultsDedupeTtlMinutes(): int
    {
        $configured = (int) config('provider_api_logging.flight_results_dedupe_ttl_minutes', 10);

        return max(1, min(60, $configured > 0 ? $configured : 10));
    }

    private function extractSearchUuid(string $path, ?Response $response): ?string
    {
        if (preg_match('#/(?:roundtrip-)?results/([^/?]+)#', $path, $matches) === 1) {
            return $matches[1];
        }

        if ($response === null) {
            return null;
        }

        try {
            $body = $response->json();
        } catch (Throwable) {
            return null;
        }

        if (! is_array($body)) {
            return null;
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $uuid = (string) ($data['uuid'] ?? $data['search_uuid'] ?? $body['uuid'] ?? '');

        return $uuid !== '' ? $uuid : null;
    }

    private function offersCount(?Response $response): ?int
    {
        if ($response === null) {
            return null;
        }

        try {
            $body = $response->json();
        } catch (Throwable) {
            return null;
        }

        if (! is_array($body)) {
            return null;
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $offers = $data['offers'] ?? $body['offers'] ?? null;

        return is_array($offers) ? count($offers) : null;
    }

    private function resultStatus(?Response $response): ?string
    {
        if ($response === null) {
            return null;
        }

        try {
            $body = $response->json();
        } catch (Throwable) {
            return null;
        }

        if (! is_array($body)) {
            return null;
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $status = $data['status'] ?? $body['status'] ?? null;

        return is_string($status) ? $status : null;
    }

    private function sanitizePath(string $path): string
    {
        return '/'.ltrim(explode('?', $path, 2)[0], '/');
    }
}
