<?php

namespace App\Notifications;

use App\Modules\Notifications\Mail\TemplateNotificationMail;
use App\Modules\Notifications\Support\NotificationLocales;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class AccountDeletionScheduledNotification extends Notification
{
    public function __construct(
        public readonly Carbon $deletionDueAt,
        public readonly int $gracePeriodDays,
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
        $locale = NotificationLocales::normalize(
            is_string($notifiable->preferred_locale ?? null) ? $notifiable->preferred_locale : null,
        );
        $ar = $locale === NotificationLocales::AR;
        $name = (string) ($notifiable->full_name ?? $notifiable->name ?? ($ar ? 'عميلنا' : 'Customer'));
        $dueDate = $this->deletionDueAt->locale($locale)->translatedFormat('j F Y');

        $subject = $ar
            ? 'حسابك في Booke مجدول للحذف'
            : 'Your Booke account is scheduled for deletion';

        $body = $ar
            ? "مرحباً {$name}،\n\nتم قفل حسابك في Booke، وسيُحذف نهائياً خلال {$this->gracePeriodDays} يوماً.\nتاريخ الحذف: {$dueDate}.\nحتى ذلك التاريخ لا يمكنك تسجيل الدخول أو استخدام التطبيق بهذا الحساب.\nيمكنك إلغاء طلب الحذف قبل ذلك التاريخ من شاشة تسجيل الدخول في تطبيق Booke."
            : "Hello {$name},\n\nYour Booke account has been locked and is scheduled for permanent deletion in {$this->gracePeriodDays} days.\nDeletion date: {$dueDate}.\nUntil then you cannot sign in or use the app with this account.\nYou can cancel the deletion request before that date from the Booke app sign-in screen.";

        return new TemplateNotificationMail($subject, $body, $locale);
    }
}
