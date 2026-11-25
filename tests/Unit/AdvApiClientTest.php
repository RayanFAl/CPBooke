<?php

namespace Tests\Unit;

use App\Modules\Notifications\Exceptions\AdvApiException;
use App\Modules\Notifications\Services\AdvApiClient;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdvApiClientTest extends TestCase
{
    public function test_normalize_base_url_strips_operation_paths_and_upgrades_v1(): void
    {
        $this->assertSame(
            'https://adv.ly/api/v2',
            AdvApiClient::normalizeBaseUrl('https://adv.ly/api/v1/send-sms'),
        );
        $this->assertSame(
            'https://adv.ly/api/v2',
            AdvApiClient::normalizeBaseUrl('https://adv.ly/api/v2/send'),
        );
        $this->assertSame(
            'https://adv.ly/api/v2',
            AdvApiClient::normalizeBaseUrl('https://adv.ly/api/v2/'),
        );
    }

    public function test_send_notification_posts_v2_send_payload(): void
    {
        config([
            'services.notifications.adv_api_url' => 'https://adv.ly/api/v2',
            'services.notifications.adv_api_token' => 'test-token',
            'services.notifications.sms_endpoint' => null,
            'services.notifications.sms_token' => null,
        ]);

        Http::fake([
            'https://adv.ly/api/v2/send' => Http::response([
                'success' => true,
                'message' => 'Notifications sent successfully.',
                'notification_id' => 1001,
                'channel' => 'sms',
                'data' => [['id' => 501, 'type' => 'sms', 'status' => 'pending', 'price' => 2]],
            ], 201),
        ]);

        $client = app(AdvApiClient::class);
        $this->assertTrue($client->isConfigured());

        $result = $client->sendNotification('Hello', '0921234567', 'sms');

        $this->assertTrue($result['success']);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://adv.ly/api/v2/send'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request['channel'] === 'sms'
                && $request['recipient'] === '0921234567'
                && $request['message'] === 'Hello';
        });
    }

    public function test_send_otp_maps_no_features_body_to_exception(): void
    {
        config([
            'services.notifications.adv_api_url' => 'https://adv.ly/api/v2',
            'services.notifications.adv_api_token' => 'test-token',
        ]);

        Http::fake([
            'https://adv.ly/api/v2/send-otp' => Http::response([
                'status' => false,
                'result' => 'ERROR_NO_FEATURES',
                'message' => 'لم يتم إنشاء الإشعار، يرجى التحقق من الميزات المتاحة.',
                'data' => null,
            ], 201),
        ]);

        $client = app(AdvApiClient::class);

        try {
            $client->sendOtp('0921234567', '123456', 'Your code is');
            $this->fail('Expected AdvApiException');
        } catch (AdvApiException $exception) {
            $this->assertTrue($exception->isNoFeatures());
            $this->assertSame('ERROR_NO_FEATURES', $exception->providerCode);
        }
    }

    public function test_insufficient_balance_is_detected(): void
    {
        config([
            'services.notifications.adv_api_url' => 'https://adv.ly/api/v2',
            'services.notifications.adv_api_token' => 'test-token',
        ]);

        Http::fake([
            'https://adv.ly/api/v2/send-otp' => Http::response(['message' => 'الرصيد غير كافي'], 402),
        ]);

        $client = app(AdvApiClient::class);

        try {
            $client->sendOtp('0921234567', '123456', 'Your code is');
            $this->fail('Expected AdvApiException');
        } catch (AdvApiException $exception) {
            $this->assertTrue($exception->isInsufficientBalance());
        }
    }

    public function test_legacy_custom_sms_endpoint_does_not_enable_adv_client(): void
    {
        config([
            'services.notifications.adv_api_url' => 'https://adv.ly/api/v2',
            'services.notifications.adv_api_token' => null,
            'services.notifications.sms_endpoint' => 'https://sms.example.test/send',
            'services.notifications.sms_token' => 'legacy-token',
            'services.notifications.whatsapp_endpoint' => null,
            'services.notifications.whatsapp_token' => null,
        ]);

        $service = app(SystemSettingsService::class);

        $this->assertFalse($service->isAdvApiConfigured());
        $this->assertTrue($service->isSmsGatewayConfigured());
    }
}
