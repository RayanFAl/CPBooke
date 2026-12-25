<?php

namespace App\Notifications;

use App\Modules\Notifications\Mail\TemplateNotificationMail;
use App\Modules\Notifications\Support\NotificationLocales;
use Illuminate\Notifications\Notification;

class AccountDeletionCompletedNotification extends Notification
{
    public function __construct(
        public readonly string $displayName,
        public readonly string $mode,
        public readonly ?string $mailLocale = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TemplateNotificationMail
    {
        $locale = NotificationLocales::normalize($this->mailLocale);
        $ar = $locale === NotificationLocales::AR;
        $name = $this->displayName !== '' ? $this->displayName : ($ar ? 'عميلنا' : 'Customer');

        $subject = $ar
            ? 'تم حذف حسابك في Booke'
            : 'Your Booke account has been deleted';

        $detail = $this->mode === 'scheduled'
            ? ($ar
                ? 'انتهت مهلة الحذف، وأُزيلت بيانات الحساب الشخصية التي لا تلزم للسجلات القانونية أو المالية.'
                : 'The scheduled grace period has ended and personal account data that is not required for legal or financial records has been removed.')
            : ($ar
                ? 'أُزيلت بيانات الحساب الشخصية التي لا تلزم للسجلات القانونية أو المالية.'
                : 'Personal account data that is not required for legal or financial records has been removed.');

        $body = $ar
            ? "مرحباً {$name}،\n\nنؤكد أن حسابك في Booke حُذف نهائياً.\n{$detail}\nإذا لم تطلب هذا الحذف، تواصل مع دعم Booke فوراً."
            : "Hello {$name},\n\nThis confirms that your Booke account has been permanently deleted.\n{$detail}\nIf you did not request this, contact Booke support immediately.";

        return new TemplateNotificationMail($subject, $body, $locale);
    }
}
