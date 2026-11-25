<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Exceptions\AdvApiException;
use App\Modules\Settings\Services\SystemSettingsService;
use App\Support\Http\HttpSsl;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * ADV.ly API v2 client (SMS / WhatsApp / OTP).
 *
 * Contract: docs/contracts/adv-api-v2.openapi.yaml
 */
class AdvApiClient
{
    public const DEFAULT_BASE_URL = 'https://adv.ly/api/v2';

    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->systemSettingsService->isAdvApiConfigured();
    }

    /**
     * @return array<string, mixed>
     */
    public function getWallet(): array
    {
        return $this->json($this->request()->get($this->url('/wallet')));
    }

    /**
     * @return array<string, mixed>
     */
    public function sendNotification(
        string $message,
        string $recipient,
        string $channel = 'sms',
        ?string $fallbackChannel = null,
        string $sendMode = 'queue',
    ): array {
        $payload = [
            'message' => $message,
            'recipient' => $recipient,
            'channel' => $channel,
            'send_mode' => $sendMode,
        ];

        if ($fallbackChannel !== null && $fallbackChannel !== '') {
            $payload['fallback_channel'] = $fallbackChannel;
        }

        $response = $this->request()->post($this->url('/send'), $payload);

        return $this->json($response, expected: [201]);
    }

    /**
     * Final provider message is "{message} {otp_code}".
     *
     * @return array<string, mixed>
     */
    public function sendOtp(string $recipient, string $otpCode, string $message): array
    {
        $response = $this->request()->post($this->url('/send-otp'), [
            'recipient' => $recipient,
            'otp_code' => $otpCode,
            'message' => $message,
        ]);

        $payload = $this->json($response, expected: [201]);

        if (($payload['status'] ?? null) === false) {
            throw new AdvApiException(
                (string) ($payload['message'] ?? $payload['result'] ?? 'ADV OTP send failed'),
                201,
                $payload,
                is_string($payload['result'] ?? null) ? (string) $payload['result'] : null,
            );
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatus(int $notificationId, string $type): array
    {
        return $this->json($this->request()->post($this->url('/get-status'), [
            'notification_id' => $notificationId,
            'type' => $type,
        ]));
    }

    public static function normalizeBaseUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $url = rtrim($url, '/');

        foreach (['/send-sms', '/send-otp', '/get-status', '/wallet', '/send'] as $suffix) {
            if (str_ends_with(strtolower($url), $suffix)) {
                $url = substr($url, 0, -strlen($suffix));
                break;
            }
        }

        $url = rtrim($url, '/');

        if (preg_match('#^(https?://(?:www\.)?adv\.ly/api)/v1$#i', $url, $matches) === 1) {
            return $matches[1].'/v2';
        }

        return $url !== '' ? $url : null;
    }

    private function request(): \Illuminate\Http\Client\PendingRequest
    {
        $token = $this->systemSettingsService->advApiToken();

        if ($token === null) {
            throw new AdvApiException('ADV API token is not configured.', 0);
        }

        return Http::withToken($token)
            ->withOptions(['verify' => HttpSsl::verifyOption()])
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function url(string $path): string
    {
        $base = self::normalizeBaseUrl($this->systemSettingsService->advApiBaseUrl())
            ?: self::DEFAULT_BASE_URL;

        return $base.'/'.ltrim($path, '/');
    }

    /**
     * @param  list<int>  $expected
     * @return array<string, mixed>
     */
    private function json(Response $response, array $expected = [200]): array
    {
        $payload = $response->json();
        $payload = is_array($payload) ? $payload : null;

        if (! in_array($response->status(), $expected, true) || $response->failed()) {
            $message = is_array($payload)
                ? (string) ($payload['message'] ?? $payload['error'] ?? $payload['result'] ?? 'ADV API request failed')
                : 'ADV API request failed';

            $providerCode = is_array($payload) && is_string($payload['code'] ?? null)
                ? (string) $payload['code']
                : (is_array($payload) && is_string($payload['result'] ?? null) ? (string) $payload['result'] : null);

            throw new AdvApiException($message, $response->status(), $payload, $providerCode);
        }

        return $payload ?? [];
    }
}
