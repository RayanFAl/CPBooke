<?php

namespace App\Support\Logging;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Shared request correlation resolver.
 *
 * Max length is 64 everywhere so user_api_logs and provider_api_logs store identical values
 * without a schema migration. Invalid inbound headers are rejected (not truncated).
 */
class RequestCorrelation
{
    public const ATTRIBUTE_KEY = 'correlation_id';

    public const MAX_LENGTH = 64;

    public const RESPONSE_HEADER = 'X-Correlation-Id';

    /** Allowed characters after trim: A-Z a-z 0-9 and - _ . : */
    private const SAFE_PATTERN = '/^[A-Za-z0-9\-_.:]{1,64}$/';

    public function resolve(Request $request): string
    {
        $existing = $request->attributes->get(self::ATTRIBUTE_KEY);
        if (is_string($existing) && $this->isValid($existing)) {
            return $existing;
        }

        $resolved = $this->fromHeaders($request) ?? $this->generate();
        $request->attributes->set(self::ATTRIBUTE_KEY, $resolved);

        return $resolved;
    }

    /**
     * Read the resolved ID from request attributes, or a valid inbound header if present.
     * Does not generate a new ID (middleware owns generation). Returns null for CLI/queue
     * or when no valid attribute/header exists so callers can apply their own fallback.
     */
    public function current(?Request $request = null): ?string
    {
        $request ??= request();
        if (! $request instanceof Request) {
            return null;
        }

        $existing = $request->attributes->get(self::ATTRIBUTE_KEY);
        if (is_string($existing) && $this->isValid($existing)) {
            return $existing;
        }

        return $this->fromHeaders($request);
    }

    /**
     * Background / non-HTTP unique fallback (never implies a link to another request).
     */
    public function generate(): string
    {
        return (string) Str::uuid();
    }

    public function isValid(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_LENGTH) {
            return false;
        }

        return preg_match(self::SAFE_PATTERN, $trimmed) === 1;
    }

    private function fromHeaders(Request $request): ?string
    {
        foreach (['X-Request-Id', 'X-Correlation-Id'] as $header) {
            $raw = $request->headers->get($header);
            if (! is_string($raw)) {
                continue;
            }

            $candidate = trim($raw);
            if ($this->isValid($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
