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
use App\Modules\Notifications\Support\WhatsAppSandboxInbox;
use App\Modules\Settings\Services\SystemSettingsService;
use App\Support\Http\HttpSsl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppNotificationChannel implements NotificationChannel
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly WhatsAppSandboxInbox $sandboxInbox,
        private readonly AdvApiClient $advApiClient,
        private readonly AdvQuotaAlertService $advQuotaAlertService,
    ) {
    }

    public function channel(): string
    {
        return NotificationChannels::WHATSAPP;
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function send(NotificationLog $log, NotificationTemplate $template, User $user, array $variables): array
    {
        if (! $this->systemSettingsService->isChannelEnabled(NotificationChannels::WHATSAPP)) {
            return [
                'provider' => 'whatsapp-gateway',
                'delivered' => false,
                'reason' => 'channel_disabled',
            ];
        }

        if (! is_string($user->phone) || trim($user->phone) === '') {
            return [
                'provider' => 'whatsapp-gateway',
                'delivered' => false,
                'reason' => 'missing_phone',
            ];
        }

        if ($this->advApiClient->isConfigured()) {
            try {
                $response = $this->advApiClient->sendNotification(
                    message: (string) $log->body,
                    recipient: $user->phone,
                    channel: 'whatsapp',
                );

                return [
                    'provider' => 'adv-api',
                    'delivered' => true,
                    'recipient' => $user->phone,
                    'response' => $response,
                ];
            } catch (AdvApiException $exception) {
                Log::warning('ADV WhatsApp send failed', [
                    'status' => $exception->statusCode,
                    'message' => $exception->getMessage(),
                    'payload' => $exception->payload,
                ]);

                if ($exception->isInsufficientBalance()) {
                    $this->advQuotaAlertService->notifyExhausted([
                        'balance' => 0,
                        'trigger' => 'whatsapp_channel_402',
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
            'phone' => $user->phone,
            'to' => $user->phone,
            'message' => $log->body,
            'body' => $log->body,
            'template_code' => $template->code,
            'sender' => $this->systemSettingsService->current()->whatsapp_sender_name,
        ];

        $endpoint = $this->systemSettingsService->whatsappEndpoint();

        if (is_string($endpoint) && trim($endpoint) !== '') {
            $response = Http::withToken((string) ($this->systemSettingsService->whatsappToken() ?? ''))
                ->withOptions(['verify' => HttpSsl::verifyOption()])
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post($endpoint, $payload)
                ->throw();

            return [
                'provider' => 'whatsapp-gateway',
                'delivered' => true,
                'recipient' => $user->phone,
                'response' => $response->json(),
            ];
        }

        if (app()->environment('production')) {
            return [
                'provider' => 'whatsapp-gateway',
                'delivered' => false,
                'reason' => 'channel_not_configured',
                'recipient' => $user->phone,
            ];
        }

        $this->sandboxInbox->record([
            'to' => $user->phone,
            'body' => $log->body,
            'subject' => $log->subject,
            'template_code' => $template->code,
            'sender' => $payload['sender'],
            'user_id' => $user->id,
            'recorded_at' => now()->toIso8601String(),
        ]);

        return [
            'provider' => 'whatsapp-simulated',
            'delivered' => true,
            'recipient' => $user->phone,
            'payload' => $payload,
        ];
    }
}
