<?php

namespace App\Modules\Providers\Services;

use App\Models\ProviderApiConfig;
use App\Support\Logging\RequestCorrelation;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class ProviderApiHttpClient
{
    public function __construct(
        private readonly ProviderApiOutboundMetaLogger $outboundMetaLogger,
        private readonly RequestCorrelation $correlation,
    ) {
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(ProviderApiConfig $config, string $path, array $query = [], ?int $timeout = null): Response
    {
        $started = microtime(true);

        try {
            $pending = $this->pending($config, $timeout);
            $response = $query === []
                ? $pending->get($this->url($config, $path))
                : $pending->get($this->url($config, $path), $query);
        } catch (Throwable $exception) {
            $this->safeLogFlightCall(
                config: $config,
                method: 'GET',
                path: $path,
                query: $query,
                response: null,
                durationMs: (int) max(0, round((microtime(true) - $started) * 1000)),
                exception: $exception,
            );

            throw $exception;
        }

        $this->safeLogFlightCall(
            config: $config,
            method: 'GET',
            path: $path,
            query: $query,
            response: $response,
            durationMs: (int) max(0, round((microtime(true) - $started) * 1000)),
        );

        return $response;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(ProviderApiConfig $config, string $path, array $data = [], ?int $timeout = null): Response
    {
        $started = microtime(true);

        try {
            $response = $this->pending($config, $timeout)->post($this->url($config, $path), $data);
        } catch (Throwable $exception) {
            $this->safeLogFlightCall(
                config: $config,
                method: 'POST',
                path: $path,
                query: [],
                response: null,
                durationMs: (int) max(0, round((microtime(true) - $started) * 1000)),
                exception: $exception,
            );

            throw $exception;
        }

        $this->safeLogFlightCall(
            config: $config,
            method: 'POST',
            path: $path,
            query: [],
            response: $response,
            durationMs: (int) max(0, round((microtime(true) - $started) * 1000)),
        );

        return $response;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function safeLogFlightCall(
        ProviderApiConfig $config,
        string $method,
        string $path,
        array $query,
        ?Response $response,
        int $durationMs,
        ?Throwable $exception = null,
    ): void {
        try {
            $this->outboundMetaLogger->logFlightCall(
                config: $config,
                method: $method,
                path: $path,
                query: $query,
                response: $response,
                durationMs: $durationMs,
                exception: $exception,
            );
        } catch (Throwable) {
            // Metadata logging must never break provider HTTP calls.
        }
    }

    private function pending(ProviderApiConfig $config, ?int $timeoutOverride = null): \Illuminate\Http\Client\PendingRequest
    {
        $timeout = max(1, (int) ($timeoutOverride ?? $config->timeout ?? config('provider_api.default_timeout', 30)));
        // Same ceiling as request timeout so the admin UI value also covers cURL connect (error 28).
        $connectTimeout = $timeout;

        $options = [
            'verify' => $this->sslVerifyOption(),
            'connect_timeout' => $connectTimeout,
        ];

        $forceIp = strtolower(trim((string) config('provider_api.force_ip_resolve', 'v4')));
        if (in_array($forceIp, ['v4', 'v6'], true)) {
            // Avoid ~10s cURL 28 hangs when the host has broken IPv6 (common on Windows/WAMP).
            $options['force_ip_resolve'] = $forceIp;
        }

        $pending = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->withOptions($options)
            ->withHeaders($this->buildHeaders($config));

        return $this->applyAuthentication($pending, $config);
    }

    private function url(ProviderApiConfig $config, string $path): string
    {
        return rtrim((string) $config->base_url, '/').'/'.ltrim($path, '/');
    }

    /**
     * Build outbound headers from provider custom headers, then attach X-Correlation-Id
     * from the shared request resolver when a valid custom correlation header is not already set.
     * Valid configured custom X-Correlation-Id / X-Request-Id values take precedence.
     *
     * @return array<string, string>
     */
    private function buildHeaders(ProviderApiConfig $config): array
    {
        $headers = [];

        foreach ($config->custom_headers ?? [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $headers[$key] = (string) $value;
            }
        }

        if ($this->hasValidConfiguredCorrelationHeader($headers)) {
            return $headers;
        }

        $correlationId = $this->correlation->current();
        if ($correlationId !== null) {
            $headers[RequestCorrelation::RESPONSE_HEADER] = $correlationId;
        }

        return $headers;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function hasValidConfiguredCorrelationHeader(array $headers): bool
    {
        foreach ($headers as $key => $value) {
            $normalized = strtolower(str_replace('_', '-', $key));
            if (! in_array($normalized, ['x-correlation-id', 'x-request-id'], true)) {
                continue;
            }

            if ($this->correlation->isValid($value)) {
                return true;
            }
        }

        return false;
    }

    private function applyAuthentication(\Illuminate\Http\Client\PendingRequest $pending, ProviderApiConfig $config): \Illuminate\Http\Client\PendingRequest
    {
        return match ($config->auth_type) {
            ProviderApiConfig::AUTH_BEARER_TOKEN => filled($config->access_token)
                ? $pending->withToken((string) $config->access_token)
                : $pending,
            ProviderApiConfig::AUTH_API_KEY => filled($config->api_key)
                ? $pending->withHeaders([
                    (string) config('provider_api.api_key_header', 'X-API-Key') => (string) $config->api_key,
                ])
                : $pending,
            ProviderApiConfig::AUTH_API_KEY_SECRET => $pending->withHeaders(array_filter([
                (string) config('provider_api.api_key_header', 'X-API-Key') => $config->api_key,
                'X-API-Secret' => $config->api_secret,
            ])),
            ProviderApiConfig::AUTH_OAUTH2 => filled($config->access_token)
                ? $pending->withToken((string) $config->access_token)
                : $pending,
            default => $pending,
        };
    }

    private function sslVerifyOption(): bool|string
    {
        // Admin Settings can temporarily disable verify when agency TLS hostname mismatches.
        if (! $this->settingsAllowSslVerify()) {
            return false;
        }

        $configured = config('provider_api.ssl_verify');

        // Explicit env false must win in all environments (broken agency cert workaround).
        if ($configured === false || $configured === 'false' || $configured === '0') {
            return false;
        }

        if ($configured === true || $configured === 'true' || $configured === '1') {
            return true;
        }

        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        if (app()->environment('local') && ($configured === null || $configured === '')) {
            return false;
        }

        $bundle = config('provider_api.ca_bundle');
        if (is_string($bundle) && $bundle !== '' && is_file($bundle)) {
            return $bundle;
        }

        return true;
    }

    private function settingsAllowSslVerify(): bool
    {
        try {
            return app(\App\Modules\Settings\Services\SystemSettingsService::class)->providerApiSslVerify();
        } catch (\Throwable) {
            return true;
        }
    }
}
