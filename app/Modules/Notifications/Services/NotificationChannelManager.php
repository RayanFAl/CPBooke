<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Channels\EmailNotificationChannel;
use App\Modules\Notifications\Channels\InAppNotificationChannel;
use App\Modules\Notifications\Channels\PushNotificationChannel;
use App\Modules\Notifications\Channels\SmsNotificationChannel;
use App\Modules\Notifications\Channels\WhatsAppNotificationChannel;
use App\Modules\Notifications\Contracts\NotificationChannel;
use App\Modules\Notifications\Support\NotificationChannels;
use App\Modules\Settings\Services\SystemSettingsService;
use InvalidArgumentException;

class NotificationChannelManager
{
    public function __construct(
        private readonly FcmHttpV1Client $fcmHttpV1Client,
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    /**
     * Resolve the channel driver implementation.
     */
    public function driver(string $channel): NotificationChannel
    {
        return match ($channel) {
            NotificationChannels::IN_APP => app(InAppNotificationChannel::class),
            NotificationChannels::EMAIL => app(EmailNotificationChannel::class),
            NotificationChannels::PUSH => app(PushNotificationChannel::class),
            NotificationChannels::SMS => app(SmsNotificationChannel::class),
            NotificationChannels::WHATSAPP => app(WhatsAppNotificationChannel::class),
            default => throw new InvalidArgumentException('Unsupported notification channel ['.$channel.'].'),
        };
    }

    /**
     * Build a lightweight status overview for admin monitoring.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statuses(): array
    {
        $pushConfigured = $this->fcmHttpV1Client->isConfigured();
        $smsConfigured = $this->systemSettingsService->isSmsGatewayConfigured();
        $whatsappEndpointConfigured = $this->systemSettingsService->isWhatsAppGatewayConfigured();
        $whatsappConfigured = $whatsappEndpointConfigured || ! app()->environment('production');

        return [
            [
                'channel' => NotificationChannels::IN_APP,
                'healthy' => true,
                'provider' => 'database',
                'configured' => true,
                'enabled' => true,
            ],
            [
                'channel' => NotificationChannels::EMAIL,
                'healthy' => true,
                'provider' => $this->systemSettingsService->resolvedMailMailer(),
                'configured' => $this->systemSettingsService->isMailDeliveryConfigured(),
                'enabled' => $this->systemSettingsService->isChannelEnabled(NotificationChannels::EMAIL),
            ],
            [
                'channel' => NotificationChannels::PUSH,
                'healthy' => $pushConfigured,
                'provider' => 'fcm-http-v1',
                'configured' => $pushConfigured,
                'enabled' => $this->systemSettingsService->isChannelEnabled(NotificationChannels::PUSH),
            ],
            [
                'channel' => NotificationChannels::SMS,
                'healthy' => $smsConfigured,
                'provider' => $this->systemSettingsService->isAdvApiConfigured() ? 'adv-api' : 'sms-gateway',
                'configured' => $smsConfigured,
                'enabled' => $this->systemSettingsService->isChannelEnabled(NotificationChannels::SMS),
            ],
            [
                'channel' => NotificationChannels::WHATSAPP,
                'healthy' => $whatsappConfigured,
                'provider' => $this->systemSettingsService->isAdvApiConfigured()
                    ? 'adv-api'
                    : ($whatsappConfigured && ! $whatsappEndpointConfigured
                        ? 'whatsapp-simulated'
                        : 'whatsapp-gateway'),
                'configured' => $whatsappConfigured,
                'enabled' => $this->systemSettingsService->isChannelEnabled(NotificationChannels::WHATSAPP),
            ],
        ];
    }
}
