<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'company_name',
    'company_address',
    'support_email',
    'support_phone',
    'noreply_email',
    'info_email',
    'feedback_email',
    'tax_id',
    'logo_path',
    'default_currency',
    'timezone',
    'locale',
    'default_commission_percent',
    'channel_email_enabled',
    'channel_sms_enabled',
    'channel_whatsapp_enabled',
    'channel_push_enabled',
    'email_from_name',
    'mail_mailer',
    'mail_host',
    'mail_port',
    'mail_encryption',
    'mail_username',
    'mail_password',
    'sms_sender_name',
    'sms_endpoint',
    'sms_token',
    'whatsapp_sender_name',
    'whatsapp_endpoint',
    'whatsapp_token',
    'hotel_provider_base_url',
    'hotel_provider_token',
    'feature_maintenance_mode',
    'feature_chat_enabled',
    'feature_legacy_order_create',
    'settings_version',
    'updated_by_user_id',
    'metadata',
])]
class SystemSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_commission_percent' => 'decimal:2',
            'channel_email_enabled' => 'boolean',
            'channel_sms_enabled' => 'boolean',
            'channel_whatsapp_enabled' => 'boolean',
            'channel_push_enabled' => 'boolean',
            'feature_maintenance_mode' => 'boolean',
            'feature_chat_enabled' => 'boolean',
            'feature_legacy_order_create' => 'boolean',
            'settings_version' => 'integer',
            'mail_port' => 'integer',
            'mail_password' => 'encrypted',
            'sms_token' => 'encrypted',
            'whatsapp_token' => 'encrypted',
            'hotel_provider_token' => 'encrypted',
            'metadata' => 'array',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function current(): self
    {
        if (! Schema::hasTable('system_settings')) {
            return new self(self::defaultAttributes());
        }

        return self::query()->first() ?? new self(self::defaultAttributes());
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultAttributes(): array
    {
        return [
            'company_name' => config('app.name', 'Booke'),
            'company_address' => null,
            'support_email' => config('mail.addresses.support'),
            'support_phone' => null,
            'noreply_email' => config('mail.addresses.noreply'),
            'info_email' => config('mail.addresses.info'),
            'feedback_email' => config('mail.addresses.feedback'),
            'tax_id' => null,
            'logo_path' => null,
            'default_currency' => strtoupper((string) config('settlements.default_currency', 'LYD')),
            'timezone' => 'Africa/Tripoli',
            'locale' => (string) config('app.locale', 'en'),
            'default_commission_percent' => null,
            'channel_email_enabled' => true,
            'channel_sms_enabled' => true,
            'channel_whatsapp_enabled' => true,
            'channel_push_enabled' => true,
            'email_from_name' => config('mail.from.name'),
            'mail_mailer' => null,
            'mail_host' => null,
            'mail_port' => null,
            'mail_encryption' => null,
            'mail_username' => null,
            'mail_password' => null,
            'sms_sender_name' => null,
            'sms_endpoint' => null,
            'sms_token' => null,
            'whatsapp_sender_name' => null,
            'whatsapp_endpoint' => null,
            'whatsapp_token' => null,
            'hotel_provider_base_url' => null,
            'hotel_provider_token' => null,
            'feature_maintenance_mode' => false,
            'feature_chat_enabled' => true,
            'feature_legacy_order_create' => false,
            'settings_version' => 1,
            'updated_by_user_id' => null,
            'metadata' => [],
        ];
    }
}
