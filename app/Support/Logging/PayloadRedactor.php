<?php

namespace App\Support\Logging;

/**
 * Centralized recursive payload redaction + safe body-size truncation.
 */
class PayloadRedactor
{
    /**
     * @param  list<string>|null  $keys
     */
    public function __construct(
        private readonly ?array $keys = null,
        private readonly ?int $maxBodyChars = null,
    ) {
    }

    /**
     * @param  list<string>  $keys
     */
    public function withKeys(array $keys, ?int $maxBodyChars = null): self
    {
        return new self($keys, $maxBodyChars ?? $this->maxBodyChars);
    }

    /**
     * @return array{0: array<string, mixed>|list<mixed>|null, 1: bool} [payload, truncated]
     */
    public function sanitizePayload(mixed $payload): array
    {
        if ($payload === null) {
            return [null, false];
        }

        $redacted = $this->redact($payload);
        if (! is_array($redacted)) {
            $redacted = ['_value' => $redacted];
        }

        $encoded = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false) {
            return [['_error' => 'unserializable_payload'], true];
        }

        $max = $this->maxChars();
        if (strlen($encoded) <= $max) {
            return [$redacted, false];
        }

        return [[
            '_truncated' => true,
            '_preview' => mb_substr($encoded, 0, min(4000, $max)),
            '_original_bytes' => strlen($encoded),
            '_note' => 'Payload redacted then truncated to protect storage and privacy.',
        ], true];
    }

    public function sanitizeErrorMessage(?string $message): ?string
    {
        if ($message === null || $message === '') {
            return null;
        }

        return mb_substr($this->sanitizeFreeText($message), 0, 500);
    }

    public function sanitizeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $this->sanitizeFreeText($url);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            $parts['user'] = 'REDACTED';
            $parts['pass'] = 'REDACTED';
        }

        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            $parts['query'] = http_build_query($this->redactUrlQuery($query));
        }

        if (isset($parts['fragment']) && is_string($parts['fragment'])) {
            $parts['fragment'] = $this->sanitizeFreeText($parts['fragment']);
        }

        return $this->buildUrl($parts);
    }

    public function redact(mixed $value): mixed
    {
        return $this->redactRecursive($value, $this->normalizedKeys());
    }

    /**
     * @param  list<string>  $keys
     */
    private function redactRecursive(mixed $value, array $keys): mixed
    {
        if (is_string($value)) {
            return $this->sanitizeStringValue($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && $this->keyShouldRedact($key, $keys)) {
                $out[$key] = '[REDACTED]';
                continue;
            }

            // Known URL field names: always run URL sanitizer on string values.
            if (is_string($key) && is_string($item) && $this->keyLooksLikeUrlField($key)) {
                $out[$key] = $this->sanitizeUrl($item);
                continue;
            }

            $out[$key] = $this->redactRecursive($item, $keys);
        }

        return $out;
    }

    private function sanitizeStringValue(string $value): string
    {
        if ($this->looksLikeUrl($value)) {
            return (string) $this->sanitizeUrl($value);
        }

        return $this->sanitizeFreeText($value);
    }

    private function looksLikeUrl(string $value): bool
    {
        $trimmed = ltrim($value);

        return (bool) preg_match('#^(https?|wss?)://#i', $trimmed);
    }

    private function keyLooksLikeUrlField(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', ' '], '_', $key));

        return in_array($normalized, [
            'url',
            'uri',
            'href',
            'link',
            'callback_url',
            'webhook_url',
            'redirect_url',
            'request_url',
            'endpoint_url',
            'base_url',
        ], true);
    }

    /**
     * @param  list<string>  $keys
     */
    private function keyShouldRedact(string $key, array $keys): bool
    {
        $normalized = strtolower(str_replace(['-', ' '], '_', $key));

        if (in_array($normalized, $keys, true)) {
            return true;
        }

        $contains = array_map(
            static fn ($item): string => strtolower(str_replace(['-', ' '], '_', (string) $item)),
            $this->keyContainsFragments(),
        );

        foreach ($contains as $fragment) {
            if ($fragment !== '' && str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public function sanitizeFreeText(string $text): string
    {
        $trimmed = $text;
        $trimmed = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $trimmed) ?? $trimmed;
        // International / local phones (conservative).
        $trimmed = preg_replace('/(?<!\w)(?:\+?\d[\d\-\s().]{7,}\d)/', '[REDACTED_PHONE]', $trimmed) ?? $trimmed;
        // Passport-like tokens: letter(s) + 6–9 digits, or long digit runs.
        $trimmed = preg_replace('/\b[A-Z]{1,3}\d{6,9}\b/i', '[REDACTED_ID]', $trimmed) ?? $trimmed;
        $trimmed = preg_replace('/\b\d{8,}\b/', '[REDACTED_NUMBER]', $trimmed) ?? $trimmed;
        // Bearer / basic credentials in free text.
        $trimmed = preg_replace('/(?i)\b(bearer|basic)\s+[A-Za-z0-9\-._~+\/=]+/', '$1 [REDACTED]', $trimmed) ?? $trimmed;

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function redactUrlQuery(array $query): array
    {
        $params = array_map(
            static fn ($key): string => strtolower((string) $key),
            config('provider_api_logging.url_redact_params', []),
        );

        $out = [];
        foreach ($query as $key => $value) {
            $normalized = strtolower(str_replace(['-', ' '], '_', (string) $key));
            if (in_array($normalized, $params, true) || $this->keyShouldRedact((string) $key, $this->normalizedKeys())) {
                $out[$key] = '[REDACTED]';
                continue;
            }

            $out[$key] = is_array($value)
                ? $this->redactUrlQuery($value)
                : (is_string($value) ? $this->sanitizeFreeText($value) : $value);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function buildUrl(array $parts): string
    {
        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $user = $parts['user'] ?? '';
        $pass = isset($parts['pass']) ? ':'.$parts['pass'] : '';
        $auth = ($user !== '' || $pass !== '') ? $user.$pass.'@' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#'.$parts['fragment'] : '';

        return $scheme.$auth.$host.$port.$path.$query.$fragment;
    }

    /**
     * @return list<string>
     */
    private function normalizedKeys(): array
    {
        $keys = $this->keys ?? config('provider_api_logging.redact_keys', []);

        return array_values(array_unique(array_map(
            static fn ($key): string => strtolower(str_replace(['-', ' '], '_', (string) $key)),
            is_array($keys) ? $keys : [],
        )));
    }

    private function maxChars(): int
    {
        $configured = $this->maxBodyChars ?? (int) config('provider_api_logging.max_body_chars', 50000);

        return max(100, $configured);
    }

    /**
     * Prefer explicit user_api_logging.redact_key_contains when non-empty;
     * otherwise fall back to provider_api_logging (preserves prior shared behavior).
     *
     * @return list<mixed>
     */
    private function keyContainsFragments(): array
    {
        $user = config('user_api_logging.redact_key_contains');
        if (is_array($user) && $user !== []) {
            return $user;
        }

        $provider = config('provider_api_logging.redact_key_contains', []);

        return is_array($provider) ? $provider : [];
    }
}
