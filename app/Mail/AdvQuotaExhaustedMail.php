<?php

namespace App\Mail;

use App\Modules\Notifications\Support\NotificationLocales;
use App\Support\Mail\BookeMailTheme;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AdvQuotaExhaustedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{balance?: float|int|null, wallet_name?: string|null, trigger?: string|null}  $meta
     */
    public function __construct(
        private readonly ?string $mailLocale = null,
        private readonly array $meta = [],
    ) {
    }

    public function build(): self
    {
        $locale = NotificationLocales::normalize($this->mailLocale);
        $rtl = BookeMailTheme::isRtl($locale);
        $ar = $locale === NotificationLocales::AR;

        $balance = $this->meta['balance'] ?? null;
        $walletName = trim((string) ($this->meta['wallet_name'] ?? '')) ?: 'SMS Wallet';
        $settingsUrl = rtrim((string) config('app.url'), '/').'/admin/settings';

        $subject = $ar
            ? 'نفاد رصيد ADV.ly (SMS/OTP)'
            : 'ADV.ly SMS/OTP quota exhausted';

        $headline = $ar
            ? 'رصيد رسائل ADV.ly نفد'
            : 'ADV.ly messaging quota is exhausted';

        $intro = $ar
            ? 'تعذّر إرسال رسائل SMS/OTP لأن رصيد محفظة ADV.ly غير كافٍ. يرجى شحن الرصيد لاستمرار التحقق عبر الهاتف.'
            : 'SMS/OTP delivery failed because the ADV.ly wallet balance is insufficient. Top up the wallet so phone verification can continue.';

        $balanceLabel = $ar ? 'الرصيد الحالي' : 'Current balance';
        $balanceValue = $balance === null ? ($ar ? 'غير متاح / 0' : 'Unavailable / 0') : (string) $balance;
        $walletLabel = $ar ? 'المحفظة' : 'Wallet';

        $bodyHtml = '<p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#334155;">'
            .e($intro)
            .'</p>'
            .'<p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#64748b;"><strong>'
            .e($walletLabel).':</strong> '.e($walletName).'</p>'
            .'<p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#64748b;"><strong>'
            .e($balanceLabel).':</strong> '.e($balanceValue).'</p>'
            .'<p style="margin:0;"><a href="'.e($settingsUrl).'" style="display:inline-block;padding:10px 16px;border-radius:999px;background:#2f6db8;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;">'
            .e($ar ? 'فتح إعدادات القنوات' : 'Open channel settings')
            .'</a></p>';

        $mail = $this
            ->from((string) config('mail.from.address'), (string) config('mail.from.name'))
            ->subject($subject)
            ->view('emails.notification', array_merge(BookeMailTheme::viewData($locale), [
                'subject' => $subject,
                'headline' => $headline,
                'bodyHtml' => $bodyHtml,
                'rtl' => $rtl,
            ]));

        $support = trim((string) config('mail.addresses.support', ''));
        if ($support !== '') {
            $mail->replyTo($support, (string) config('mail.names.support', 'Booke Support'));
        }

        return $mail;
    }
}
