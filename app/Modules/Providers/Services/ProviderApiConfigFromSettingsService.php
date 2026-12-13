<?php

namespace App\Modules\Providers\Services;

use App\Models\Provider;
use App\Models\ProviderApiConfig;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Support\Facades\Schema;

/**
 * Syncs hotel Agency API credentials from Admin → Settings into provider_api_configs.
 */
class ProviderApiConfigFromSettingsService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    public function syncHotelProvider(): ?ProviderApiConfig
    {
        if (! Schema::hasTable('provider_api_configs') || ! Schema::hasTable('providers')) {
            return null;
        }

        $baseUrl = $this->systemSettingsService->hotelProviderBaseUrl();
        $token = $this->systemSettingsService->hotelProviderToken();
        $provider = $this->resolveBookNowProvider(createIfMissing: $baseUrl !== null && $token !== null);

        if ($provider === null) {
            return null;
        }

        $environment = $this->environment();

        if ($baseUrl === null || $token === null) {
            // Settings cleared — disable synced config so stale credentials are not reused.
            ProviderApiConfig::query()
                ->where('provider_id', $provider->id)
                ->where('environment', $environment)
                ->update([
                    'status' => ProviderApiConfig::STATUS_DISABLED,
                    'access_token' => null,
                    'api_key' => null,
                ]);

            return null;
        }

        return ProviderApiConfig::query()->updateOrCreate(
            [
                'provider_id' => $provider->id,
                'environment' => $environment,
            ],
            [
                'base_url' => $baseUrl,
                'auth_type' => ProviderApiConfig::AUTH_BEARER_TOKEN,
                'access_token' => $token,
                'api_key' => null,
                'status' => ProviderApiConfig::STATUS_ACTIVE,
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
            ],
        );
    }

    private function resolveBookNowProvider(bool $createIfMissing = false): ?Provider
    {
        $provider = Provider::query()->where('key', Provider::KEY_BOOKNOW)->first()
            ?? Provider::query()->where('key', Provider::KEY_BOOKNOW_HOTELS)->first()
            ?? Provider::query()->where('status', Provider::STATUS_ACTIVE)->orderBy('id')->first();

        if ($provider !== null || ! $createIfMissing) {
            return $provider;
        }

        return Provider::query()->create([
            'key' => Provider::KEY_BOOKNOW,
            'name' => 'BookNow',
            'legal_name' => 'BookNow Travel Services',
            'status' => Provider::STATUS_ACTIVE,
            'commission_rate' => '10.00',
            'settlement_cycle' => Provider::SETTLEMENT_MONTHLY,
            'default_currency' => 'LYD',
            'integration_status' => Provider::INTEGRATION_LIVE,
            'notes' => 'Created from Admin Settings hotel provider credentials.',
        ]);
    }

    private function environment(): string
    {
        $environment = strtolower((string) config('provider_api.environment', ProviderApiConfig::ENVIRONMENT_PRODUCTION));

        return in_array($environment, ProviderApiConfig::environments(), true)
            ? $environment
            : ProviderApiConfig::ENVIRONMENT_PRODUCTION;
    }
}
