<?php

namespace App\Modules\Notifications\Services;

use App\Mail\AdvQuotaExhaustedMail;
use App\Models\User;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AdvQuotaAlertService
{
    public const CACHE_KEY = 'adv_quota_exhausted_alert_sent';

    public const THROTTLE_HOURS = 12;

    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    /**
     * Notify admins that ADV SMS/OTP quota is exhausted (throttled).
     *
     * @param  array{balance?: float|int|null, wallet_name?: string|null, trigger?: string|null}  $meta
     */
    public function notifyExhausted(array $meta = []): bool
    {
        if (Cache::has(self::CACHE_KEY)) {
            return false;
        }

        $recipients = $this->recipients();
        if ($recipients === []) {
            Log::warning('ADV quota exhausted but no admin email recipients were found.', $meta);

            return false;
        }

        $locale = $this->systemSettingsService->current()->locale
            ?: (string) config('app.locale', 'en');

        try {
            // Queue so slow/unreachable SMTP never blocks HTTP (OTP send / admin UI).
            foreach ($recipients as $email) {
                Mail::to($email)->queue(new AdvQuotaExhaustedMail($locale, $meta));
            }
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('Failed to queue ADV quota exhausted alert email.', [
                'error' => $exception->getMessage(),
                'recipients' => $recipients,
            ]);

            return false;
        }

        Cache::put(self::CACHE_KEY, true, now()->addHours(self::THROTTLE_HOURS));

        Log::info('ADV quota exhausted alert queued for admins.', [
            'recipients' => $recipients,
            'meta' => $meta,
        ]);

        return true;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        $emails = [];

        $support = trim($this->systemSettingsService->supportEmail());
        if ($support !== '' && filter_var($support, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $support;
        }

        $adminEmails = User::query()
            ->where('is_admin', true)
            ->where('account_type', User::ACCOUNT_TYPE_ADMIN)
            ->whereNotNull('email')
            ->pluck('email')
            ->all();

        foreach ($adminEmails as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }
}
