<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Mail\SecurityAlertMail;
use App\Modules\Notifications\Mail\TemplateNotificationMail;
use App\Support\Mail\BookeMailTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookeMailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_mail_renders_branded_layout_with_rtl_for_arabic(): void
    {
        $mail = new TemplateNotificationMail('تم الدفع بنجاح', "مرحباً أحمد\nشكراً لاستخدامك Booke.", 'ar');
        $html = $mail->render();

        $this->assertStringContainsString(BookeMailTheme::PRIMARY, $html);
        $this->assertStringContainsString(BookeMailTheme::ACCENT, $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('text-align:right', $html);
        $this->assertStringContainsString('تم الدفع بنجاح', $html);
        $this->assertStringContainsString('مرحباً أحمد', $html);
        $this->assertStringContainsString('support@booke.ly', $html);
        $this->assertStringContainsString('alt="Booke"', $html);
        $this->assertStringContainsString('width="48"', $html);
    }

    public function test_notification_mail_renders_ltr_for_english(): void
    {
        $mail = new TemplateNotificationMail('Payment successful', "Hello Ahmed,\nThank you for using Booke.", 'en');
        $html = $mail->render();

        $this->assertStringContainsString('dir="ltr"', $html);
        $this->assertStringContainsString('text-align:left', $html);
        $this->assertStringContainsString('Payment successful', $html);
        $this->assertStringContainsString('Need help? Contact us at', $html);
    }

    public function test_password_reset_otp_mail_renders_branded_code_block(): void
    {
        $mail = new PasswordResetOtpMail('482913', 10, 'Ahmed', 'en');
        $html = $mail->render();

        $this->assertStringContainsString(BookeMailTheme::PRIMARY, $html);
        $this->assertStringContainsString('482913', $html);
        $this->assertStringContainsString('Password reset code', $html);
        $this->assertStringContainsString('text-align:left', $html);
        $this->assertStringContainsString('dir="ltr"', $html);
    }

    public function test_arabic_password_reset_otp_mail_starts_on_the_right(): void
    {
        $mail = new PasswordResetOtpMail('482913', 10, 'أحمد', 'ar');
        $html = $mail->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('text-align:right', $html);
        $this->assertStringContainsString('مرحباً أحمد،', $html);
        $this->assertStringContainsString('استخدم هذا الرمز لإعادة تعيين كلمة المرور:', $html);
        $this->assertStringContainsString('رمز التحقق', $html);
        $this->assertStringNotContainsString('Use this code to reset your password:', $html);
    }

    public function test_arabic_notification_keeps_amount_and_order_code_in_reading_order(): void
    {
        $mail = new TemplateNotificationMail(
            'تم تأكيد حجزك CP-DEMO-HTL1',
            'تم تأكيد حجز الفندق بمبلغ 420.00 LYD.',
            'ar',
        );
        $html = $mail->render();

        $this->assertStringContainsString('text-align:right', $html);
        $this->assertStringContainsString('<span dir="ltr" style="unicode-bidi:isolate;">420.00 LYD</span>', $html);
        $this->assertStringContainsString('<span dir="ltr" style="unicode-bidi:isolate;">CP-DEMO-HTL1</span>', $html);
    }

    public function test_security_login_mail_renders_clean_layout(): void
    {
        $mail = new SecurityAlertMail(
            SecurityAlertMail::VARIANT_LOGIN,
            'أحمد',
            'ar',
            [
                'device_name' => 'iPhone 15 Pro',
                'ip' => '41.252.88.14',
                'location' => 'طرابلس، ليبيا',
                'occurred_at' => '21 سبتمبر 2026',
                'cta_url' => 'https://booke.ly/profile',
            ],
        );
        $html = $mail->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('تم تسجيل دخول جديد إلى حسابك', $html);
        $this->assertStringContainsString('iPhone 15 Pro', $html);
        $this->assertStringContainsString('41.252.88.14', $html);
        $this->assertStringContainsString('Courier New', $html);
        $this->assertStringContainsString('بتوقيت طرابلس', $html);
        $this->assertStringContainsString('مراجعة نشاط الحساب', $html);
        $this->assertStringContainsString('إذا لم تكن أنت من قام بتسجيل الدخول', $html);
        $this->assertStringContainsString('تواصل مع فريق الدعم عبر', $html);
        $this->assertStringContainsString('https://booke.ly/profile', $html);
        $this->assertStringNotContainsString('#070B14', $html);
    }

    public function test_security_password_changed_mail_renders_english_layout(): void
    {
        $mail = new SecurityAlertMail(
            SecurityAlertMail::VARIANT_PASSWORD_CHANGED,
            'Ahmed',
            'en',
            ['cta_url' => 'https://booke.ly/profile'],
        );
        $html = $mail->render();

        $this->assertStringContainsString('dir="ltr"', $html);
        $this->assertStringContainsString('Your account password was changed', $html);
        $this->assertStringContainsString('Secure my account', $html);
        $this->assertStringContainsString('If you didn&#039;t make this change', $html);
    }
}
