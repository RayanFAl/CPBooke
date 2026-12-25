<?php

namespace App\Notifications;

use App\Mail\PasswordResetOtpMail;
use App\Modules\Api\User\Services\ProfileOtpService;
use Illuminate\Notifications\Notification;

class ProfileOtpNotification extends Notification
{
    public function __construct(
        public readonly string $otp,
        public readonly string $purpose,
        public readonly int $expiresInMinutes,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): PasswordResetOtpMail
    {
        $variant = $this->purpose === ProfileOtpService::PURPOSE_EMAIL_CHANGE
            ? PasswordResetOtpMail::VARIANT_EMAIL_CHANGE
            : PasswordResetOtpMail::VARIANT_EMAIL_VERIFY;

        return new PasswordResetOtpMail(
            otp: $this->otp,
            expiresInMinutes: $this->expiresInMinutes,
            recipientName: (string) ($notifiable->full_name ?? $notifiable->name ?? ''),
            mailLocale: is_string($notifiable->preferred_locale ?? null) ? $notifiable->preferred_locale : null,
            variant: $variant,
        );
    }
}
