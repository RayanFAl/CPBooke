<?php

namespace App\Modules\Settings\Services;

use App\Models\SystemSetting;
use App\Modules\Notifications\Services\AdvApiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSettingsService
{
    public const CACHE_KEY = 'system_settings.current';

    public const CACHE_TTL_SECONDS = 60;

    public function current(): SystemSetting
    {
        if (! Schema::hasTable('system_settings')) {
            return SystemSetting::current();
        }

        // Cache attribute arrays only — never Eloquent models (file/redis
        // serialization can revive them as __PHP_Incomplete_Class).
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $this->hydrateFromAttributes($cached);
        }

        if ($cached !== null) {
            Cache::forget(self::CACHE_KEY);
        }

        $settings = SystemSetting::current();

        Cache::put(
            self::CACHE_KEY,
            [
                'attributes' => $settings->getAttributes(),
                'exists' => $settings->exists,
            ],
            self::CACHE_TTL_SECONDS,
        );

        return $settings;
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @param  array{attributes?: array<string, mixed>, exists?: bool}|array<string, mixed>  $cached
     */
    private function hydrateFromAttributes(array $cached): SystemSetting
    {
        $attributes = is_array($cached['attributes'] ?? null)
            ? $cached['attributes']
            : $cached;

        $settings = new SystemSetting;
        $settings->setRawAttributes($attributes, true);
        $settings->exists = (bool) ($cached['exists'] ?? isset($attributes['id']));
        $settings->syncOriginal();

        return $settings;
    }

    public function defaultCurrency(): string
    {
        $currency = strtoupper(trim((string) ($this->current()->default_currency ?: 'LYD')));

        return $currency !== '' ? $currency : 'LYD';
    }

    public function companyName(): string
    {
        $name = trim((string) ($this->current()->company_name ?: ''));

        if ($name === '' || in_array($name, ['BookNow', 'Booke', 'بوكي', 'CPBooke', 'Laravel'], true)) {
            return 'Booke';
        }

        return $name;
    }

    public function mailFromName(): string
    {
        $from = trim((string) ($this->current()->email_from_name ?: ''));

        return $from !== '' ? $from : $this->companyName();
    }

    public function supportEmail(): string
    {
        return $this->resolvedEmail(
            $this->current()->support_email,
            (string) config('mail.addresses.support'),
        );
    }

    public function noreplyEmail(): string
    {
        return $this->canonicalNoreplyEmail($this->resolvedEmail(
            $this->current()->noreply_email,
            (string) config('mail.addresses.noreply', config('mail.from.address')),
        ));
    }

    public function canonicalNoreplyEmail(string $email): string
    {
        $normalized = strtolower(trim($email));

        // Legacy mailbox name; production SMTP sender-verify expects no-reply@.
        if ($normalized === 'noreply@booke.ly') {
            return 'no-reply@booke.ly';
        }

        return trim($email);
    }

    public function infoEmail(): string
    {
        return $this->resolvedEmail(
            $this->current()->info_email,
            (string) config('mail.addresses.info'),
        );
    }

    public function feedbackEmail(): string
    {
        return $this->resolvedEmail(
            $this->current()->feedback_email,
            (string) config('mail.addresses.feedback'),
        );
    }

    public function supportPhone(): ?string
    {
        $phone = trim((string) ($this->current()->support_phone ?: ''));

        return $phone !== '' ? $phone : null;
    }

    public function smsEndpoint(): ?string
    {
        return $this->resolvedCredential(
            $this->current()->sms_endpoint ?? null,
            (string) config('services.notifications.sms_endpoint', ''),
        );
    }

    public function smsToken(): ?string
    {
        return $this->resolvedCredential(
            $this->current()->sms_token ?? null,
            (string) config('services.notifications.sms_token', ''),
        );
    }

    public function whatsappEndpoint(): ?string
    {
        return $this->resolvedCredential(
            $this->current()->whatsapp_endpoint ?? null,
            (string) config('services.notifications.whatsapp_endpoint', ''),
        );
    }

    public function whatsappToken(): ?string
    {
        return $this->resolvedCredential(
            $this->current()->whatsapp_token ?? null,
            (string) config('services.notifications.whatsapp_token', ''),
        );
    }

    /**
     * ADV.ly API v2 base URL (e.g. https://adv.ly/api/v2).
     */
    public function advApiBaseUrl(): string
    {
        $configured = $this->resolvedCredential(
            null,
            (string) config('services.notifications.adv_api_url', ''),
        );

        if ($configured !== null) {
            return AdvApiClient::normalizeBaseUrl($configured) ?: AdvApiClient::DEFAULT_BASE_URL;
        }

        foreach ([$this->smsEndpoint(), $this->whatsappEndpoint()] as $endpoint) {
            if ($this->endpointLooksLikeAdv($endpoint)) {
                return AdvApiClient::normalizeBaseUrl($endpoint) ?: AdvApiClient::DEFAULT_BASE_URL;
            }
        }

        return AdvApiClient::DEFAULT_BASE_URL;
    }

    public function advApiToken(): ?string
    {
        return $this->resolvedCredential(
            null,
            (string) config('services.notifications.adv_api_token', ''),
        )
            ?? $this->smsToken()
            ?? $this->whatsappToken();
    }

    public function isAdvApiConfigured(): bool
    {
        $dedicatedToken = $this->resolvedCredential(
            null,
            (string) config('services.notifications.adv_api_token', ''),
        );

        if ($dedicatedToken !== null) {
            return true;
        }

        if ($this->smsToken() === null && $this->whatsappToken() === null) {
            return false;
        }

        $smsEndpoint = $this->smsEndpoint();
        $whatsappEndpoint = $this->whatsappEndpoint();

        if ($smsEndpoint === null && $whatsappEndpoint === null) {
            return true;
        }

        return $this->endpointLooksLikeAdv($smsEndpoint) || $this->endpointLooksLikeAdv($whatsappEndpoint);
    }

    private function endpointLooksLikeAdv(?string $endpoint): bool
    {
        return is_string($endpoint) && str_contains(strtolower($endpoint), 'adv.ly');
    }

    public function isSmsGatewayConfigured(): bool
    {
        return $this->isAdvApiConfigured() || $this->smsEndpoint() !== null;
    }

    public function isWhatsAppGatewayConfigured(): bool
    {
        return $this->isAdvApiConfigured() || $this->whatsappEndpoint() !== null;
    }

    public function hotelProviderBaseUrl(): ?string
    {
        $url = $this->resolvedCredential(
            $this->current()->hotel_provider_base_url ?? null,
            '',
        );

        return $url !== null ? rtrim($url, '/') : null;
    }

    public function hotelProviderToken(): ?string
    {
        return $this->resolvedCredential(
            $this->current()->hotel_provider_token ?? null,
            '',
        );
    }

    public function isHotelProviderConfigured(): bool
    {
        return $this->hotelProviderBaseUrl() !== null && $this->hotelProviderToken() !== null;
    }

    /**
     * When false, ProviderApiHttpClient skips TLS certificate verification.
     * Temporary workaround for agency cert hostname mismatch (e.g. atom.ly vs agency.atom.ly).
     */
    public function providerApiSslVerify(): bool
    {
        $metadata = $this->current()->metadata;
        if (! is_array($metadata) || ! array_key_exists('provider_api_ssl_verify', $metadata)) {
            // Local/dev: agency.atom.ly often fails hostname verification on Windows PHP.
            // Production stays strict until an admin explicitly saves the setting.
            return ! app()->environment('local');
        }

        return filter_var($metadata['provider_api_ssl_verify'], FILTER_VALIDATE_BOOL);
    }

    /**
     * Agency HTTP timeout in seconds (request + connect capped by this value).
     */
    public function providerApiTimeout(): int
    {
        $default = max(1, (int) config('provider_api.default_timeout', 60));
        $metadata = $this->current()->metadata;
        if (! is_array($metadata) || ! array_key_exists('provider_api_timeout', $metadata)) {
            return $default;
        }

        $timeout = (int) $metadata['provider_api_timeout'];

        return max(5, min(180, $timeout > 0 ? $timeout : $default));
    }

    public function isMailDeliveryConfigured(): bool
    {
        return app(MailSettingsConfigurator::class)->isDeliveryConfigured($this->current());
    }

    public function applyMailConfiguration(): void
    {
        app(MailSettingsConfigurator::class)->apply($this->current());
    }

    public function resolvedMailMailer(): string
    {
        return app(MailSettingsConfigurator::class)->resolvedMailer($this->current());
    }

    public function mailPasswordIsSet(): bool
    {
        $password = $this->current()->mail_password;

        return is_string($password) && $password !== '';
    }

    private function resolvedCredential(mixed $value, string $fallback): ?string
    {
        $resolved = trim((string) ($value ?: ''));
        if ($resolved === '') {
            $resolved = trim($fallback);
        }

        return $resolved !== '' ? $resolved : null;
    }

    private function resolvedEmail(mixed $value, string $fallback): string
    {
        $email = trim((string) ($value ?: ''));

        return $email !== '' ? $email : trim($fallback);
    }

    public function defaultCommissionPercent(): ?float
    {
        $value = $this->current()->default_commission_percent;

        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }

    public function isChannelEnabled(string $channel): bool
    {
        return match ($channel) {
            'email' => (bool) $this->current()->channel_email_enabled,
            'sms' => (bool) $this->current()->channel_sms_enabled,
            'whatsapp' => (bool) $this->current()->channel_whatsapp_enabled,
            'push' => (bool) $this->current()->channel_push_enabled,
            'in_app' => true,
            default => true,
        };
    }

    public function feature(string $flag): bool
    {
        return match ($flag) {
            'maintenance' => (bool) $this->current()->feature_maintenance_mode,
            'chat' => (bool) $this->current()->feature_chat_enabled,
            'legacy_order_create' => (bool) $this->current()->feature_legacy_order_create,
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function platformPayload(): array
    {
        $settings = $this->current();

        return [
            'company_name' => $this->companyName(),
            'company_address' => $settings->company_address,
            'support_email' => $this->supportEmail(),
            'noreply_email' => $this->noreplyEmail(),
            'info_email' => $this->infoEmail(),
            'feedback_email' => $this->feedbackEmail(),
            'support_phone' => $this->supportPhone(),
            'tax_id' => $settings->tax_id,
            'default_currency' => $this->defaultCurrency(),
            'timezone' => $settings->timezone ?: config('app.timezone'),
            'locale' => $settings->locale ?: config('app.locale'),
            'feature_maintenance_mode' => (bool) $settings->feature_maintenance_mode,
            'feature_chat_enabled' => (bool) $settings->feature_chat_enabled,
            'settings_version' => (int) ($settings->settings_version ?? 1),
        ];
    }
}
