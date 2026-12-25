<?php

namespace App\Mail;

use App\Modules\Notifications\Support\NotificationLocales;
use App\Support\Mail\BookeMailTheme;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

class StaffPasswordResetMail extends Mailable
{
    use Queueable;

    public function __construct(
        private readonly string $resetUrl,
        private readonly int $expiresInMinutes,
        private readonly string $recipientName,
        private readonly ?string $mailLocale = null,
    ) {}

    public function build(): self
    {
        $locale = $this->mailLocale === null || trim($this->mailLocale) === ''
            ? NotificationLocales::EN
            : NotificationLocales::normalize($this->mailLocale);
        $ar = $locale === NotificationLocales::AR;
        $name = trim($this->recipientName);
        $subject = $ar ? 'إعادة تعيين كلمة المرور' : 'Reset your password';

        $mail = $this
            ->from((string) config('mail.from.address'), (string) config('mail.from.name'))
            ->subject($subject)
            ->view('emails.action', array_merge(BookeMailTheme::viewData($locale), [
                'subject' => $subject,
                'greeting' => $name === ''
                    ? ($ar ? 'مرحباً،' : 'Hello,')
                    : ($ar ? "مرحباً {$name}،" : "Hello {$name},"),
                'lines' => [
                    $ar
                        ? 'وصلنا طلب لإعادة تعيين كلمة مرور حسابك في لوحة تحكم Booke.'
                        : 'You are receiving this email because we received a password reset request for your account.',
                ],
                'actionLabel' => $ar ? 'إعادة تعيين كلمة المرور' : 'Reset password',
                'actionUrl' => $this->resetUrl,
                'expiresLine' => $ar
                    ? "ينتهي رابط إعادة التعيين خلال {$this->expiresInMinutes} دقيقة."
                    : "This password reset link will expire in {$this->expiresInMinutes} minutes.",
                'ignoreLine' => $ar
                    ? 'إذا لم تطلب إعادة التعيين، يمكنك تجاهل هذه الرسالة.'
                    : 'If you did not request a password reset, no further action is required.',
                'fallbackLine' => $ar
                    ? 'إذا لم يعمل الزر، انسخ الرابط التالي والصقه في المتصفح:'
                    : 'If the button does not work, copy this link into your browser:',
            ]));

        $support = trim((string) config('mail.addresses.support', ''));
        if ($support !== '') {
            $mail->replyTo($support, (string) config('mail.names.support', 'Booke Support'));
        }

        return $mail;
    }
}
