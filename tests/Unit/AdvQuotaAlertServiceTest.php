<?php

namespace Tests\Unit;

use App\Mail\AdvQuotaExhaustedMail;
use App\Models\User;
use App\Modules\Notifications\Services\AdvQuotaAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdvQuotaAlertServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_throttled_quota_exhausted_email_to_admins(): void
    {
        Mail::fake();
        Cache::flush();

        User::factory()->create([
            'email' => 'ops@booke.test',
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);

        $service = app(AdvQuotaAlertService::class);

        $this->assertTrue($service->notifyExhausted([
            'balance' => 0,
            'wallet_name' => 'SMS Wallet',
            'trigger' => 'unit_test',
        ]));

        Mail::assertQueued(AdvQuotaExhaustedMail::class, function (AdvQuotaExhaustedMail $mail): bool {
            return $mail->hasTo('ops@booke.test');
        });

        $queuedAfterFirst = Mail::queued(AdvQuotaExhaustedMail::class)->count();
        $this->assertGreaterThanOrEqual(1, $queuedAfterFirst);

        $this->assertFalse($service->notifyExhausted([
            'balance' => 0,
            'trigger' => 'unit_test_repeat',
        ]));

        $this->assertSame($queuedAfterFirst, Mail::queued(AdvQuotaExhaustedMail::class)->count());
    }
}
