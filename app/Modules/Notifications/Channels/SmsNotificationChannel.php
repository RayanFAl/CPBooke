<?php

namespace App\Modules\Notifications\Channels;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Modules\Notifications\Contracts\NotificationChannel;
use App\Modules\Notifications\Exceptions\AdvApiException;
use App\Modules\Notifications\Services\AdvApiClient;
use App\Modules\Notifications\Services\AdvQuotaAlertService;
use App\Modules\Notifications\Support\NotificationChannels;
use App\Modules\Settings\Services\SystemSettingsService;
use App\Support\Http\HttpSsl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsNotificationChannel implements NotificationChannel
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly AdvApiClient $advApiClient,
        private readonly AdvQuotaAlertService $advQuotaAlertService,
    ) {
    }

    public function channel(): string
    {
        return NotificationChannels::SMS;
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function send(NotificationLog $log, NotificationTemplate $template, User $user, array $variables): array
    {
        if (! $this->systemSettingsService->isChannelEnabled(NotificationChannels::SMS)) {
            return [
                'provider' => 'sms-gateway',
                'delivered' => false,
                'reason' => 'channel_disabled',
            ];
        }

        if (! is_string($user->phone) || trim($user->phone) === '') {
            return [
                'provider' => 'sms-gateway',
                'delivered' => false,
                'reason' => 'missing_phone',
            ];
        }

        if ($this->advApiClient->isConfigured()) {
            try {
                $response = $this->advApiClient->sendNotification(
                    message: (string) $log->body,
                    recipient: $user->phone,
                    channel: 'sms',
                );

                return [
                    'provider' => 'adv-api',
                    'delivered' => true,
                    'recipient' => $user->phone,
                    'response' => $response,
                ];
            } catch (AdvApiException $exception) {
                Log::warning('ADV SMS send failed', [
                    'status' => $exception->statusCode,
                    'message' => $exception->getMessage(),
                    'payload' => $exception->payload,
                ]);

                if ($exception->isInsufficientBalance()) {
                    $this->advQuotaAlertService->notifyExhausted([
                        'balance' => 0,
                        'trigger' => 'sms_channel_402',
                    ]);
                }

                return [
                    'provider' => 'adv-api',
                    'delivered' => false,
                    'recipient' => $user->phone,
                    'reason' => $exception->providerCode ?? 'adv_api_error',
                    'error' => $exception->getMessage(),
                ];
            }
        }

        $payload = [
            'recipient' => $user->phone,
            'message' => $log->body,
            'template_code' => $template->code,
            'sender' => $this->systemSettingsService->current()->sms_sender_name,
        ];

        $endpoint = $this->systemSettingsService->smsEndpoint();

        if (is_string($endpoint) && trim($endpoint) !== '') {
            $response = Http::withToken((string) ($this->systemSettingsService->smsToken() ?? ''))
                ->withOptions(['verify' => HttpSsl::verifyOption()])
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post($endpoint, $payload)
                ->throw();

            return [
                'provider' => 'sms-gateway',
                'delivered' => true,
                'recipient' => $user->phone,
                'response' => $response->json(),
            ];
        }

        if (app()->environment('production')) {
            return [
                'provider' => 'sms-gateway',
                'delivered' => false,
                'reason' => 'channel_not_configured',
                'recipient' => $user->phone,
            ];
        }

        return [
            'provider' => 'sms-simulated',
            'delivered' => true,
            'recipient' => $user->phone,
            'payload' => $payload,
        ];
    }
}
