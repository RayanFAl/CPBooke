<?php

namespace App\Modules\Monitoring\Services;

use App\Models\UserApiLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class UserApiLogService
{
    public function enabled(): bool
    {
        return (bool) config('user_api_logging.enabled', true);
    }

    public function shouldSkip(Request $request): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $path = ltrim($request->path(), '/');
        $excluded = config('user_api_logging.exclude_paths', []);

        foreach ($excluded as $prefix) {
            $prefix = ltrim((string) $prefix, '/');
            if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                return true;
            }
        }

        return false;
    }

    public function record(Request $request, Response $response, int $durationMs): ?UserApiLog
    {
        if ($this->shouldSkip($request)) {
            return null;
        }

        try {
            if (! Schema::hasTable('user_api_logs')) {
                return null;
            }

            [$requestBody, $requestTruncated] = $this->normalizePayload(
                $this->extractRequestPayload($request),
            );
            [$responseBody, $responseTruncated] = $this->normalizePayload(
                $this->extractResponsePayload($response),
            );

            return UserApiLog::query()->create([
                'user_id' => $this->resolveUserId($request, $responseBody),
                'method' => strtoupper($request->method()),
                'path' => '/'.ltrim($request->path(), '/'),
                'route_name' => $request->route()?->getName(),
                'status_code' => $response->getStatusCode(),
                'duration_ms' => max(0, $durationMs),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
                'correlation_id' => $this->correlationId($request),
                'request_headers' => $this->safeHeaders($request),
                'request_query' => $this->redact($request->query->all()) ?: null,
                'request_body' => $requestBody,
                'response_body' => $responseBody,
                'request_truncated' => $requestTruncated,
                'response_truncated' => $responseTruncated,
                'occurred_at' => now(),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: bool}
     */
    private function normalizePayload(mixed $payload): array
    {
        if ($payload === null) {
            return [null, false];
        }

        $redacted = $this->redact($payload);
        $encoded = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($encoded === false) {
            return [['_error' => 'unserializable_payload'], true];
        }

        $max = (int) config('user_api_logging.max_body_chars', 50000);
        if (strlen($encoded) <= $max) {
            return [is_array($redacted) ? $redacted : ['_value' => $redacted], false];
        }

        return [[
            '_truncated' => true,
            '_preview' => mb_substr($encoded, 0, min(4000, $max)),
            '_original_bytes' => strlen($encoded),
        ], true];
    }

    /**
     * @return array<string, mixed>|list<mixed>|string|null
     */
    private function extractRequestPayload(Request $request): mixed
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return null;
        }

        if ($request->files->count() > 0) {
            $files = [];
            foreach ($request->allFiles() as $key => $file) {
                $items = is_array($file) ? $file : [$file];
                $files[$key] = array_map(static function ($item): array {
                    return [
                        'client_original_name' => method_exists($item, 'getClientOriginalName')
                            ? $item->getClientOriginalName()
                            : null,
                        'mime' => method_exists($item, 'getClientMimeType')
                            ? $item->getClientMimeType()
                            : null,
                        'size' => method_exists($item, 'getSize') ? $item->getSize() : null,
                    ];
                }, $items);
            }

            return [
                'input' => $request->except(array_keys($request->allFiles())),
                'files' => $files,
            ];
        }

        $json = $request->json()?->all();
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $all = $request->request->all();
        if ($all !== []) {
            return $all;
        }

        $raw = $request->getContent();
        if ($raw === '' || $raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return ['_raw' => mb_substr((string) $raw, 0, 2000)];
    }

    /**
     * @return array<string, mixed>|list<mixed>|string|null
     */
    private function extractResponsePayload(Response $response): mixed
    {
        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && ! str_contains(strtolower($contentType), 'json') && ! str_contains(strtolower($contentType), 'text/')) {
            return [
                '_skipped' => true,
                '_content_type' => $contentType,
                '_bytes' => strlen((string) $response->getContent()),
            ];
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return null;
        }

        $decoded = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return ['_raw' => mb_substr($content, 0, 2000)];
    }

    /**
     * @return array<string, mixed>
     */
    private function safeHeaders(Request $request): array
    {
        $headers = [];
        foreach (['accept', 'accept-language', 'content-type', 'x-request-id', 'x-correlation-id', 'x-app-version', 'x-platform'] as $key) {
            $value = $request->headers->get($key);
            if ($value !== null && $value !== '') {
                $headers[$key] = $value;
            }
        }

        if ($request->bearerToken()) {
            $headers['authorization'] = 'Bearer [REDACTED]';
        }

        return $headers;
    }

    private function correlationId(Request $request): ?string
    {
        $value = $request->headers->get('X-Request-Id')
            ?? $request->headers->get('X-Correlation-Id');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, 64);
    }

    /**
     * Prefer the authenticated request user; fall back to user id embedded in auth responses.
     *
     * @param  array<string, mixed>|null  $responseBody
     */
    private function resolveUserId(Request $request, ?array $responseBody): ?int
    {
        $authId = $request->user()?->getAuthIdentifier();
        if ($authId !== null && $authId !== '') {
            return (int) $authId;
        }

        if (! is_array($responseBody)) {
            return null;
        }

        $candidates = [
            data_get($responseBody, 'data.user.id'),
            data_get($responseBody, 'data.id'),
            data_get($responseBody, 'user.id'),
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return null;
    }

    private function redact(mixed $value): mixed
    {
        $keys = array_map('strtolower', config('user_api_logging.redact_keys', []));

        return $this->redactRecursive($value, $keys);
    }

    /**
     * @param  list<string>  $keys
     */
    private function redactRecursive(mixed $value, array $keys): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), $keys, true)) {
                $out[$key] = '[REDACTED]';
                continue;
            }

            $out[$key] = $this->redactRecursive($item, $keys);
        }

        return $out;
    }
}
