<?php

namespace App\Modules\Notifications\Jobs;

use App\Models\User;
use App\Modules\Admin\Home\Events\HomeContentCampaignAnnounced;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\NotificationTemplateSyncService;
use App\Modules\Notifications\Support\NotificationChannels;
use Illuminate\Foundation\Bus\Dispatchable;

class BroadcastHomeContentCampaignJob
{
    use Dispatchable;

    public function __construct(
        public readonly string $contentType,
        public readonly int $contentId,
        public readonly string $publicId,
        public readonly string $titleEn,
        public readonly string $titleAr,
        public readonly string $bodyEn,
        public readonly string $bodyAr,
        public readonly string $deepLink,
        public readonly string $category,
    ) {}

    /**
     * @return array{recipients: int, delivered: int, failed: int}
     */
    public function handle(
        NotificationService $notificationService,
        NotificationTemplateSyncService $templateSyncService,
    ): array {
        $templateSyncService->syncMissing();

        $recipients = 0;
        $delivered = 0;
        $failed = 0;

        User::query()
            ->where('account_type', User::ACCOUNT_TYPE_CUSTOMER)
            ->where('is_active', true)
            ->whereNull('account_deleted_at')
            ->orderBy('id')
            ->chunkById(50, function ($users) use ($notificationService, &$recipients, &$delivered, &$failed): void {
                foreach ($users as $user) {
                    $recipients++;

                    $notificationService->dispatchForEvent(new HomeContentCampaignAnnounced(
                        contentType: $this->contentType,
                        contentId: $this->contentId,
                        publicId: $this->publicId,
                        titleEn: $this->titleEn,
                        titleAr: $this->titleAr,
                        bodyEn: $this->bodyEn,
                        bodyAr: $this->bodyAr,
                        deepLink: $this->deepLink,
                        category: $this->category,
                        users: [$user],
                    ));

                    $hasPushDevice = $user->notificationDevices()
                        ->where('is_active', true)
                        ->where('channel', NotificationChannels::PUSH)
                        ->exists();

                    if ($hasPushDevice) {
                        $delivered++;
                    } else {
                        $failed++;
                    }
                }
            });

        return [
            'recipients' => $recipients,
            'delivered' => $delivered,
            'failed' => $failed,
        ];
    }
}
