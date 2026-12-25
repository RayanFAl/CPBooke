<?php

namespace App\Mail;

use App\Modules\Notifications\Support\NotificationLocales;
use App\Support\Mail\BookeMailTheme;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

class PasswordResetOtpMail extends Mailable
{
    use Queueable;

    public const VARIANT_RESET = 'reset';

    public const VARIANT_CHANGE = 'change';

    public const VARIANT_EMAIL_VERIFY = 'email_verify';

    public const VARIANT_EMAIL_CHANGE = 'email_change';

    public function __construct(
        private readonly string $otp,
        private readonly int $expiresInMinutes,
        private readonly string $recipientName,
        private readonly ?string $mailLocale = null,
        private readonly string $variant = self::VARIANT_RESET,
    ) {}

    public function build(): self
    {
        $locale = NotificationLocales::normalize($this->mailLocale);
        $copy = $this->copy($locale);

        $mail = $this
            ->from((string) config('mail.from.address'), (string) config('mail.from.name'))
            ->subject($copy['subject'])
            ->view('emails.password-reset-otp', array_merge(BookeMailTheme::viewData($locale), [
                'subject' => $copy['subject'],
                'greeting' => $copy['greeting'],
                'instruction' => $copy['instruction'],
                'otp' => $this->otp,
                'otpLabel' => $copy['otpLabel'],
                'expiresLine' => $copy['expires'],
                'ignoreLine' => $copy['ignore'],
            ]));

        $support = trim((string) config('mail.addresses.support', ''));
        if ($support !== '') {
            $mail->replyTo($support, (string) config('mail.names.support', 'Booke Support'));
        }

        return $mail;
    }

    /**
     * @return array{subject: string, greeting: string, instruction: string, otpLabel: string, expires: string, ignore: string}
     */
    private function copy(string $locale): array
    {
        $ar = $locale === NotificationLocales::AR;
        $name = trim($this->recipientName);
        $greeting = $name === ''
            ? ($ar ? 'مرحباً،' : 'Hello,')
            : ($ar ? "مرحباً {$name}،" : "Hello {$name},");
        $expires = $ar
            ? "ينتهي هذا الرمز خلال {$this->expiresInMinutes} دقائق."
            : "This code expires in {$this->expiresInMinutes} minutes.";
        $otpLabel = $ar ? 'رمز التحقق' : 'Verification code';

        $copy = match ($this->variant) {
            self::VARIANT_CHANGE => $ar ? [
                'subject' => 'رمز تغيير كلمة المرور',
                'instruction' => 'استخدم هذا الرمز لتأكيد تغيير كلمة المرور:',
                'ignore' => 'إذا لم تطلب تغيير كلمة المرور، يمكنك تجاهل هذه الرسالة.',
            ] : [
                'subject' => 'Password change code',
                'instruction' => 'Use this code to confirm changing your password:',
                'ignore' => 'If you did not request a password change, you can ignore this email.',
            ],
            self::VARIANT_EMAIL_VERIFY => $ar ? [
                'subject' => 'رمز تأكيد البريد',
                'instruction' => 'استخدم هذا الرمز لتأكيد بريدك الإلكتروني:',
                'ignore' => 'إذا لم تطلب هذا الرمز، يمكنك تجاهل هذه الرسالة.',
            ] : [
                'subject' => 'Verify your email',
                'instruction' => 'Use this code to verify your email:',
                'ignore' => 'If you did not request this, you can ignore this email.',
            ],
            self::VARIANT_EMAIL_CHANGE => $ar ? [
                'subject' => 'رمز تأكيد البريد الجديد',
                'instruction' => 'استخدم هذا الرمز لتأكيد بريدك الإلكتروني الجديد:',
                'ignore' => 'إذا لم تطلب تغيير البريد، يمكنك تجاهل هذه الرسالة.',
            ] : [
                'subject' => 'Confirm your new email',
                'instruction' => 'Use this code to confirm your new email:',
                'ignore' => 'If you did not request this, you can ignore this email.',
            ],
            default => $ar ? [
                'subject' => 'رمز إعادة تعيين كلمة المرور',
                'instruction' => 'استخدم هذا الرمز لإعادة تعيين كلمة المرور:',
                'ignore' => 'إذا لم تطلب إعادة تعيين كلمة المرور، يمكنك تجاهل هذه الرسالة.',
            ] : [
                'subject' => 'Password reset code',
                'instruction' => 'Use this code to reset your password:',
                'ignore' => 'If you did not request a password reset, you can ignore this email.',
            ],
        };

        return [
            'subject' => $copy['subject'],
            'greeting' => $greeting,
            'instruction' => $copy['instruction'],
            'otpLabel' => $otpLabel,
            'expires' => $expires,
            'ignore' => $copy['ignore'],
        ];
    }
}
