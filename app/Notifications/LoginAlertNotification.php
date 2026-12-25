<?php

namespace App\Notifications;

use App\Mail\SecurityAlertMail;
use Illuminate\Notifications\Notification;

class LoginAlertNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $deviceName,
        public readonly ?string $ip = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): SecurityAlertMail
    {
        return new SecurityAlertMail(
            SecurityAlertMail::VARIANT_LOGIN,
            (string) ($notifiable->full_name ?? $notifiable->name ?? ''),
            is_string($notifiable->preferred_locale ?? null) ? $notifiable->preferred_locale : null,
            [
                'device_name' => $this->deviceName,
                'ip' => $this->ip,
                'cta_url' => rtrim((string) config('app.url'), '/'),
            ],
        );
    }
}
