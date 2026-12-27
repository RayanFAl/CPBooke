<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Provider;
use App\Models\SystemSetting;
use App\Models\User;
use App\Modules\Orders\Services\OrderCostService;
use App\Modules\Settings\Services\SystemSettingsService;
use App\Support\Rbac\RbacRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_update_contact_emails_and_phone_from_settings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create(SystemSetting::defaultAttributes());

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'contact',
                'support_email' => 'help@booke.test',
                'support_phone' => '+218910000000',
                'noreply_email' => 'noreply@booke.test',
                'info_email' => 'info@booke.test',
                'feedback_email' => 'feedback@booke.test',
                'email_from_name' => 'Booke Desk',
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $settings = SystemSetting::query()->firstOrFail();

        $this->assertSame('help@booke.test', $settings->support_email);
        $this->assertSame('+218910000000', $settings->support_phone);
        $this->assertSame('noreply@booke.test', $settings->noreply_email);
        $this->assertSame('info@booke.test', $settings->info_email);
        $this->assertSame('feedback@booke.test', $settings->feedback_email);

        $service = app(SystemSettingsService::class);
        $service->forgetCache();

        $this->assertSame('help@booke.test', $service->supportEmail());
        $this->assertSame('+218910000000', $service->supportPhone());
        $this->assertSame('noreply@booke.test', $service->noreplyEmail());
        $this->assertSame('no-reply@booke.ly', $service->canonicalNoreplyEmail('noreply@booke.ly'));
        $this->assertSame('info@booke.test', $service->infoEmail());
        $this->assertSame('feedback@booke.test', $service->feedbackEmail());
        $this->assertSame('Booke Desk', $service->mailFromName());

        $payload = $service->platformPayload();
        $this->assertSame('help@booke.test', $payload['support_email']);
        $this->assertSame('+218910000000', $payload['support_phone']);
        $this->assertSame('noreply@booke.test', $payload['noreply_email']);
    }

    public function test_super_admin_can_configure_smtp_from_settings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'mail_password' => 'old-smtp-pass',
        ]);

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'contact',
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.booke.test',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => 'mailer@booke.test',
                'mail_password' => 'new-smtp-pass',
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $settings = SystemSetting::query()->firstOrFail();
        $this->assertSame('smtp.booke.test', $settings->mail_host);
        $this->assertSame('new-smtp-pass', $settings->mail_password);

        $service = app(SystemSettingsService::class);
        $service->forgetCache();
        $service->applyMailConfiguration();

        $this->assertSame('smtp.booke.test', config('mail.mailers.smtp.host'));
        $this->assertSame('new-smtp-pass', config('mail.mailers.smtp.password'));
        $this->assertTrue($service->isMailDeliveryConfigured());

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'contact',
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.booke.test',
                'mail_port' => 587,
                'mail_password' => '',
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $this->assertSame('new-smtp-pass', SystemSetting::query()->firstOrFail()->mail_password);
        $this->assertTrue(app(SystemSettingsService::class)->mailPasswordIsSet());
    }

    public function test_super_admin_can_send_test_mail_when_log_mailer_configured(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
            'email' => 'admin@booke.test',
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'mail_mailer' => 'log',
        ]);

        app(SystemSettingsService::class)->forgetCache();

        $this->actingAs($actor)
            ->post(route('admin.settings.test-mail'))
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');
    }

    public function test_super_admin_test_mail_rejects_invalid_recipient(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
            'email' => 'admin@booke.test',
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'mail_mailer' => 'log',
        ]);

        app(SystemSettingsService::class)->forgetCache();

        $this->actingAs($actor)
            ->from(route('admin.settings.index'))
            ->post(route('admin.settings.test-mail'), ['recipient' => 'not-an-email'])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHasErrors('recipient');
    }

    public function test_super_admin_can_update_sms_and_whatsapp_gateway_credentials(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'sms_token' => 'old-sms-token',
            'whatsapp_token' => 'old-wa-token',
        ]);

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'channels',
                'channel_sms_enabled' => true,
                'channel_whatsapp_enabled' => true,
                'sms_endpoint' => 'https://sms.example.test/send',
                'sms_token' => 'new-sms-token',
                'whatsapp_endpoint' => 'https://wa.example.test/send',
                'whatsapp_token' => '',
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $settings = SystemSetting::query()->firstOrFail();
        $this->assertSame('https://sms.example.test/send', $settings->sms_endpoint);
        $this->assertSame('new-sms-token', $settings->sms_token);
        $this->assertSame('https://wa.example.test/send', $settings->whatsapp_endpoint);
        $this->assertSame('old-wa-token', $settings->whatsapp_token);
        $this->assertTokenStoredEncrypted('sms_token', 'new-sms-token');
        $this->assertTokenStoredEncrypted('whatsapp_token', 'old-wa-token');

        $service = app(SystemSettingsService::class);
        $service->forgetCache();
        $this->assertTrue($service->isSmsGatewayConfigured());
        $this->assertTrue($service->isWhatsAppGatewayConfigured());
        $this->assertSame('new-sms-token', $service->smsToken());
        $this->assertSame('old-wa-token', $service->whatsappToken());

        $this->actingAs($actor)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('settings.sms_token_set', true)
                ->where('settings.whatsapp_token_set', true)
                ->where('adv_wallet.configured', false)
                ->missing('settings.sms_token')
                ->missing('settings.whatsapp_token'));
    }

    public function test_settings_page_exposes_adv_wallet_balance_when_configured(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        config([
            'services.notifications.adv_api_url' => 'https://adv.ly/api/v2',
            'services.notifications.adv_api_token' => 'settings-adv-token',
            'services.notifications.sms_endpoint' => null,
            'services.notifications.sms_token' => null,
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://adv.ly/api/v2/wallet' => \Illuminate\Support\Facades\Http::response([
                'success' => true,
                'data' => [
                    'team_id' => 70,
                    'slug' => 'sms-wallet',
                    'name' => 'SMS Wallet',
                    'balance' => 0,
                    'decimal_places' => 0,
                ],
            ], 200),
        ]);

        \Illuminate\Support\Facades\Mail::fake();

        $this->actingAs($actor)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adv_wallet.configured', true)
                ->where('adv_wallet.available', true)
                ->where('adv_wallet.balance', 0)
                ->where('adv_wallet.exhausted', true)
                ->where('adv_wallet.name', 'SMS Wallet'));

        // Settings GET is display-only — must not trigger SMTP/mail on page load.
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingQueued();
    }

    public function test_settings_page_requires_settings_manage_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_TEAM_MEMBER]);

        $this->actingAs($actor)
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_save_hotel_provider_credentials_in_settings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create(SystemSetting::defaultAttributes());

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'credentials',
                'hotel_provider_base_url' => 'https://agency.example.test/agency/median/api/v1',
                'hotel_provider_token' => 'settings-hotel-token',
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $settings = SystemSetting::query()->firstOrFail();
        $this->assertSame('https://agency.example.test/agency/median/api/v1', $settings->hotel_provider_base_url);
        $this->assertSame('settings-hotel-token', $settings->hotel_provider_token);
        $this->assertTokenStoredEncrypted('hotel_provider_token', 'settings-hotel-token');

        $service = app(SystemSettingsService::class);
        $service->forgetCache();
        $this->assertTrue($service->isHotelProviderConfigured());
        $this->assertTrue(app(\App\Modules\Admin\Home\Services\AdminHotelLookupService::class)->isConfigured());

        $this->actingAs($actor)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('settings.hotel_provider_token_set', true)
                ->where('settings.hotel_provider_configured', true)
                ->where('settings.hotel_provider_base_url', 'https://agency.example.test/agency/median/api/v1')
                ->where('settings.provider_api_ssl_verify', true)
                ->missing('settings.hotel_provider_token'));
    }

    public function test_super_admin_can_disable_provider_api_ssl_verify(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        SystemSetting::query()->create(SystemSetting::defaultAttributes());

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'section' => 'integrations',
                'provider_api_ssl_verify' => false,
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $service = app(SystemSettingsService::class);
        $service->forgetCache();
        $this->assertFalse($service->providerApiSslVerify());

        $this->actingAs($actor)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('settings.provider_api_ssl_verify', false));
    }

    public function test_super_admin_can_update_company_and_currency_settings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_SUPER_ADMIN]);

        $this->actingAs($actor)
            ->put(route('admin.settings.update'), [
                'company_name' => 'Booke Ops',
                'support_email' => 'support@booke.test',
                'default_currency' => 'usd',
                'timezone' => 'UTC',
                'locale' => 'en',
                'default_commission_percent' => 12.5,
            ])
            ->assertRedirect(route('admin.settings.index'));

        $settings = SystemSetting::query()->firstOrFail();

        $this->assertSame('Booke Ops', $settings->company_name);
        $this->assertSame('support@booke.test', $settings->support_email);
        $this->assertSame('USD', $settings->default_currency);
        $this->assertSame('12.50', (string) $settings->default_commission_percent);
        $this->assertSame(2, (int) $settings->settings_version);

        $this->assertSame('USD', app(SystemSettingsService::class)->defaultCurrency());
    }

    public function test_non_super_admin_cannot_enable_maintenance_mode(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);
        $actor->syncRolesByName([RbacRegistry::ROLE_ADMIN]);

        SystemSetting::query()->create(SystemSetting::defaultAttributes());

        $this->actingAs($actor)
            ->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), [
                'feature_maintenance_mode' => true,
                'default_currency' => 'LYD',
                'timezone' => 'UTC',
                'locale' => 'en',
            ])
            ->assertForbidden();

        $this->assertFalse((bool) SystemSetting::query()->firstOrFail()->feature_maintenance_mode);
    }

    public function test_order_cost_service_uses_platform_default_commission_after_provider(): void
    {
        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'default_commission_percent' => 10,
        ]);

        app(SystemSettingsService::class)->forgetCache();

        $order = new Order([
            'total_amount' => 100,
            'final_amount' => 100,
        ]);

        $resolved = app(OrderCostService::class)->resolve($order, null, []);

        $this->assertSame('10.00', $resolved['commission_amount']);
        $this->assertSame('90.00', $resolved['supplier_cost']);
        $this->assertSame('10.00', $resolved['margin_percent']);
    }

    public function test_provider_commission_wins_over_platform_default(): void
    {
        SystemSetting::query()->create([
            ...SystemSetting::defaultAttributes(),
            'default_commission_percent' => 10,
        ]);

        app(SystemSettingsService::class)->forgetCache();

        $provider = new Provider([
            'commission_rate' => 25,
        ]);

        $order = new Order([
            'total_amount' => 200,
            'final_amount' => 200,
        ]);

        $resolved = app(OrderCostService::class)->resolve($order, $provider, []);

        $this->assertSame('50.00', $resolved['commission_amount']);
        $this->assertSame('150.00', $resolved['supplier_cost']);
    }

    public function test_existing_plaintext_channel_tokens_are_encrypted_by_migration(): void
    {
        SystemSetting::query()->create(SystemSetting::defaultAttributes());

        DB::table('system_settings')->update([
            'sms_token' => 'legacy-sms-token',
            'whatsapp_token' => 'legacy-wa-token',
            'hotel_provider_token' => 'legacy-hotel-token',
        ]);

        $migration = require database_path('migrations/2026_12_25_120000_encrypt_system_setting_tokens.php');
        $migration->up();
        $migration->up();

        $settings = SystemSetting::query()->firstOrFail();
        $this->assertSame('legacy-sms-token', $settings->sms_token);
        $this->assertSame('legacy-wa-token', $settings->whatsapp_token);
        $this->assertSame('legacy-hotel-token', $settings->hotel_provider_token);
        $this->assertTokenStoredEncrypted('sms_token', 'legacy-sms-token');
        $this->assertTokenStoredEncrypted('whatsapp_token', 'legacy-wa-token');
        $this->assertTokenStoredEncrypted('hotel_provider_token', 'legacy-hotel-token');
    }

    private function assertTokenStoredEncrypted(string $column, string $plaintext): void
    {
        $stored = DB::table('system_settings')->value($column);

        $this->assertIsString($stored);
        $this->assertNotSame($plaintext, $stored);
        $this->assertStringNotContainsString($plaintext, $stored);
    }
}
