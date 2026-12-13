<?php

namespace App\Modules\Api\Flights\Services;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Modules\Providers\Services\ProviderApiConfigFromEnvService;
use App\Modules\Providers\Services\ProviderApiConfigFromSettingsService;
use App\Modules\Providers\Services\ProviderApiHttpClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Thin agency wrapper for flight search / roundtrip search + results polling.
 */
class AgencyFlightGateway
{
    public function __construct(
        private readonly ProviderApiHttpClient $httpClient,
        private readonly ProviderApiConfigFromSettingsService $configFromSettings,
        private readonly ProviderApiConfigFromEnvService $configFromEnv,
    ) {}

    public function resolveApiConfig(): ?ProviderApiConfig
    {
        $fromSettings = $this->configFromSettings->syncHotelProvider();
        if ($fromSettings !== null && filled($fromSettings->base_url)) {
            return $fromSettings;
        }

        $environment = strtolower((string) config(
            'provider_api.environment',
            ProviderApiConfig::ENVIRONMENT_PRODUCTION,
        ));

        $provider = Provider::query()->where('key', Provider::KEY_BOOKNOW)->first()
            ?? Provider::query()->where('key', Provider::KEY_BOOKNOW_HOTELS)->first()
            ?? Provider::query()->where('status', Provider::STATUS_ACTIVE)->orderBy('id')->first();

        if ($provider === null) {
            return null;
        }

        $config = ProviderApiConfig::query()
            ->where('provider_id', $provider->id)
            ->where('environment', $environment)
            ->where('status', ProviderApiConfig::STATUS_ACTIVE)
            ->whereNotNull('base_url')
            ->first();

        if ($config !== null && filled($config->base_url)) {
            return $config;
        }

        return $this->configFromEnv->syncForProvider($provider);
    }

    /**
     * @param  array{
     *   origin: string,
     *   destination: string,
     *   date: string,
     *   return_date: string,
     *   adults: int,
     *   children: int,
     *   infants: int,
     *   cabin_class: string,
     *   is_roundtrip: bool
     * }  $criteria
     * @return array{ok: bool, search_uuid?: string, providers?: list<mixed>, error?: string, code?: string}
     */
    public function createSearchSession(array $criteria): array
    {
        $config = $this->resolveApiConfig();
        if ($config === null) {
            return ['ok' => false, 'error' => 'Flight provider is not configured.', 'code' => 'provider_not_configured'];
        }

        $payload = [
            'origin' => explode(',', $criteria['origin'])[0],
            'destination' => explode(',', $criteria['destination'])[0],
            'date' => $criteria['date'],
            'adults' => $criteria['adults'],
            'children' => $criteria['children'],
            'infants' => $criteria['infants'],
            'cabin_class' => $criteria['cabin_class'] === 'all' ? 'economy' : $criteria['cabin_class'],
        ];

        $isRoundtrip = (bool) $criteria['is_roundtrip'];
        if ($isRoundtrip) {
            $payload['return_date'] = $criteria['return_date'];
            $path = '/flights/roundtrip-search';
        } else {
            $payload['is_return'] = false;
            $path = '/flights/search';
        }

        try {
            $response = $this->httpClient->post($config, $path, $payload);
            $body = $response->json();
            if (! $response->successful() || ! is_array($body)) {
                $agencyMessage = is_array($body)
                    ? (string) ($body['message'] ?? $body['error'] ?? '')
                    : '';

                return [
                    'ok' => false,
                    'error' => trim('Agency search failed (HTTP '.$response->status().')'
                        .($agencyMessage !== '' ? ': '.$agencyMessage : '')),
                    'code' => 'provider_unavailable',
                ];
            }

            $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
            $uuid = (string) ($data['uuid'] ?? $data['search_uuid'] ?? $body['uuid'] ?? '');
            if ($uuid === '') {
                return ['ok' => false, 'error' => 'Agency did not return a search uuid.', 'code' => 'provider_unavailable'];
            }

            $providers = $data['providers'] ?? $body['providers'] ?? [];

            return [
                'ok' => true,
                'search_uuid' => $uuid,
                'providers' => is_array($providers) ? array_values($providers) : [],
            ];
        } catch (Throwable $e) {
            Log::warning('flights.agency.search_failed', ['message' => $e->getMessage()]);

            return [
                'ok' => false,
                'error' => 'Agency search error: '.$e->getMessage(),
                'code' => 'provider_unavailable',
            ];
        }
    }

    /**
     * Poll per-provider results until offers appear or timeout.
     *
     * Agency requires provider_id on /flights/results/{uuid} (422 without it).
     *
     * @param  list<int|array<string,mixed>>|null  $providers  Provider ids or raw provider rows from search
     * @return array{ok: bool, offers: list<array<string, mixed>>, status?: string, error?: string, code?: string}
     */
    public function collectOffers(
        string $searchUuid,
        bool $isRoundtrip,
        ?int $preferredProviderId = null,
        ?int $timeoutSeconds = null,
        ?array $providers = null,
    ): array {
        $config = $this->resolveApiConfig();
        if ($config === null) {
            return [
                'ok' => false,
                'offers' => [],
                'error' => 'Flight provider is not configured.',
                'code' => 'provider_not_configured',
            ];
        }

        $providerIds = $this->normalizeProviderIds($providers, $preferredProviderId);
        if ($providerIds === []) {
            return [
                'ok' => false,
                'offers' => [],
                'error' => 'No agency providers available for results.',
                'code' => 'provider_unavailable',
            ];
        }

        $timeout = $timeoutSeconds ?? (int) config('flights.agency_fill_timeout_seconds', 45);
        $polls = max(1, (int) config('flights.agency_result_polls', 3));
        $sleepMs = max(0, (int) config('flights.agency_result_poll_sleep_ms', 400));
        $deadline = microtime(true) + max(1, $timeout);

        $path = $isRoundtrip
            ? '/flights/roundtrip-results/'.$searchUuid
            : '/flights/results/'.$searchUuid;

        $merged = [];
        $lastStatus = 'pending';

        for ($attempt = 0; $attempt < $polls && microtime(true) < $deadline; $attempt++) {
            foreach ($providerIds as $providerId) {
                if (microtime(true) >= $deadline) {
                    break 2;
                }

                try {
                    $response = $this->httpClient->get($config, $path, [
                        'provider_id' => $providerId,
                    ]);
                    $body = $response->json();
                    if (! $response->successful() || ! is_array($body)) {
                        continue;
                    }

                    $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
                    $lastStatus = strtolower((string) ($data['status'] ?? $body['status'] ?? 'ready'));
                    $rawOffers = $data['offers'] ?? $body['offers'] ?? [];
                    if (! is_array($rawOffers) || $rawOffers === []) {
                        continue;
                    }

                    foreach ($rawOffers as $rawOffer) {
                        if (! is_array($rawOffer)) {
                            continue;
                        }
                        if (! isset($rawOffer['provider_id'])) {
                            $rawOffer['provider_id'] = $providerId;
                        }
                        if (! isset($rawOffer['airline_code']) && isset($data['airline_code'])) {
                            $rawOffer['airline_code'] = $data['airline_code'];
                        }
                        if (! isset($rawOffer['airline_name']) && isset($data['airline_name'])) {
                            $rawOffer['airline_name'] = $data['airline_name'];
                        }
                        $merged[] = $rawOffer;
                    }
                } catch (Throwable $e) {
                    Log::warning('flights.agency.results_failed', [
                        'uuid' => $searchUuid,
                        'provider_id' => $providerId,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            if ($merged !== []) {
                break;
            }

            if ($sleepMs > 0 && $attempt < $polls - 1) {
                usleep($sleepMs * 1000);
            }
        }

        if ($merged === []) {
            return [
                'ok' => false,
                'offers' => [],
                'status' => $lastStatus,
                'error' => 'No flight offers available yet.',
                'code' => 'provider_timeout',
            ];
        }

        return [
            'ok' => true,
            'offers' => $merged,
            'status' => $lastStatus,
        ];
    }

    /**
     * @param  list<int|array<string,mixed>>|null  $providers
     * @return list<int>
     */
    private function normalizeProviderIds(?array $providers, ?int $preferredProviderId): array
    {
        $ids = [];
        foreach ($providers ?? [] as $provider) {
            if (is_int($provider) || (is_string($provider) && ctype_digit($provider))) {
                $id = (int) $provider;
            } elseif (is_array($provider)) {
                $id = (int) ($provider['id'] ?? $provider['provider_id'] ?? 0);
            } else {
                $id = 0;
            }
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        $ids = array_values(array_unique($ids));

        if ($preferredProviderId !== null && $preferredProviderId > 0) {
            $ids = array_values(array_unique(array_merge([$preferredProviderId], $ids)));
        }

        return $ids;
    }
}
