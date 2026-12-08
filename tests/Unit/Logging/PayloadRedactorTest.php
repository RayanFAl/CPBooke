<?php

namespace Tests\Unit\Logging;

use App\Support\Logging\PayloadRedactor;
use Tests\TestCase;

class PayloadRedactorTest extends TestCase
{
    public function test_redacts_nested_sensitive_keys(): void
    {
        $redactor = new PayloadRedactor;

        $result = $redactor->redact([
            'booking_id' => 'BK-1',
            'contact' => [
                'email' => 'a@example.com',
                'phone' => '0912345678',
            ],
            'passengers' => [
                [
                    'first_name' => 'Ali',
                    'passenger_name' => 'Ali Saleh',
                    'passport_number' => 'P1234567',
                    'seat' => '12A',
                ],
            ],
            'esim' => [
                'iccid' => '89014103211118510720',
                'activation_code' => 'LPA:1$example$CODE',
                'qr_code' => 'data:image/png;base64,AAA',
            ],
            'payment' => [
                'card_number' => '4111111111111111',
                'amount' => 100,
            ],
            'authorization' => 'Bearer secret',
        ]);

        $this->assertSame('BK-1', $result['booking_id']);
        $this->assertSame('[REDACTED]', $result['contact']['email']);
        $this->assertSame('[REDACTED]', $result['contact']['phone']);
        $this->assertSame('[REDACTED]', $result['passengers'][0]['first_name']);
        $this->assertSame('[REDACTED]', $result['passengers'][0]['passenger_name']);
        $this->assertSame('[REDACTED]', $result['passengers'][0]['passport_number']);
        $this->assertSame('12A', $result['passengers'][0]['seat']);
        $this->assertSame('[REDACTED]', $result['esim']['iccid']);
        $this->assertSame('[REDACTED]', $result['esim']['activation_code']);
        $this->assertSame('[REDACTED]', $result['esim']['qr_code']);
        $this->assertSame('[REDACTED]', $result['payment']['card_number']);
        $this->assertSame(100, $result['payment']['amount']);
        $this->assertSame('[REDACTED]', $result['authorization']);
    }

    public function test_redacts_inconsistent_key_naming(): void
    {
        $redactor = new PayloadRedactor;

        $result = $redactor->redact([
            'passportNo' => 'X1234567',
            'qrCode' => 'secret-qr',
            'route' => 'MJI-TUN',
        ]);

        $this->assertSame('[REDACTED]', $result['passportNo']);
        $this->assertSame('[REDACTED]', $result['qrCode']);
        $this->assertSame('MJI-TUN', $result['route']);
    }

    public function test_sanitize_payload_truncates_oversized_bodies_after_redaction(): void
    {
        $redactor = new PayloadRedactor(maxBodyChars: 200);

        [$payload, $truncated] = $redactor->sanitizePayload([
            'token' => 'should-be-gone',
            'blob' => str_repeat('x', 500),
        ]);

        $this->assertTrue($truncated);
        $this->assertTrue($payload['_truncated'] ?? false);
        $this->assertArrayHasKey('_preview', $payload);
        $this->assertStringNotContainsString('should-be-gone', json_encode($payload));
    }

    public function test_sanitize_error_message_masks_email_phone_and_passport_like_ids(): void
    {
        $redactor = new PayloadRedactor;

        $message = $redactor->sanitizeErrorMessage(
            'Failed for user@example.com phone +218-91-234-5678 passport AB1234567 Bearer tok_abc'
        );

        $this->assertStringContainsString('[REDACTED_EMAIL]', (string) $message);
        $this->assertStringContainsString('[REDACTED_PHONE]', (string) $message);
        $this->assertStringContainsString('[REDACTED_ID]', (string) $message);
        $this->assertStringContainsString('[REDACTED]', (string) $message);
        $this->assertStringNotContainsString('user@example.com', (string) $message);
        $this->assertStringNotContainsString('AB1234567', (string) $message);
        $this->assertStringNotContainsString('tok_abc', (string) $message);
    }

    public function test_sanitize_url_redacts_credentials_and_sensitive_query_params(): void
    {
        $redactor = new PayloadRedactor;

        $safe = $redactor->sanitizeUrl(
            'https://user:secret@agency.example/v1/search?api_key=abc&origin=MJI&token=xyz'
        );

        $this->assertIsString($safe);
        $this->assertStringContainsString('REDACTED:REDACTED@', $safe);
        $this->assertStringContainsString('api_key=%5BREDACTED%5D', $safe);
        $this->assertStringContainsString('token=%5BREDACTED%5D', $safe);
        $this->assertStringContainsString('origin=MJI', $safe);
        $this->assertStringNotContainsString('secret', $safe);
        $this->assertStringNotContainsString('abc', $safe);
        $this->assertStringNotContainsString('xyz', $safe);
    }

    public function test_redact_integrates_url_sanitization_for_url_fields_and_url_strings(): void
    {
        $redactor = new PayloadRedactor;

        $result = $redactor->redact([
            'booking_id' => 'BK-KEEP',
            'url' => 'https://user:pass@agency.example/v1?access_token=tok123&origin=MJI',
            'callback_url' => 'https://hooks.example/cb?api_key=key99&status=ok',
            'note' => 'https://cdn.example/assets/logo.png',
            'message' => 'plain operational text',
        ]);

        $this->assertSame('BK-KEEP', $result['booking_id']);
        $this->assertSame('plain operational text', $result['message']);
        $this->assertStringContainsString('agency.example/v1', (string) $result['url']);
        $this->assertStringContainsString('origin=MJI', (string) $result['url']);
        $this->assertStringNotContainsString('pass', (string) $result['url']);
        $this->assertStringNotContainsString('tok123', (string) $result['url']);
        $this->assertStringNotContainsString('key99', (string) $result['callback_url']);
        $this->assertStringContainsString('status=ok', (string) $result['callback_url']);
        $this->assertStringContainsString('https://cdn.example/assets/logo.png', (string) $result['note']);
    }
}
