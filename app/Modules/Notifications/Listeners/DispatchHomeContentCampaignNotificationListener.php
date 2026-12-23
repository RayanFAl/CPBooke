<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Admin\Home\Events\HomeContentCampaignQueued;
use App\Modules\Notifications\Jobs\BroadcastHomeContentCampaignJob;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\NotificationTemplateSyncService;

/**
 * Campaign pushes must not block the admin create-banner/offer response.
 */
class DispatchHomeContentCampaignNotificationListener
{
    public function handle(HomeContentCampaignQueued $event): void
    {
        $contentType = $event->contentType;
        $contentId = $event->contentId;
        $publicId = $event->publicId;
        $titleEn = $event->titleEn;
        $titleAr = $event->titleAr;
        $bodyEn = $event->bodyEn;
        $bodyAr = $event->bodyAr;
        $deepLink = $event->deepLink;
        $category = $event->category;

        dispatch(function () use (
            $contentType,
            $contentId,
            $publicId,
            $titleEn,
            $titleAr,
            $bodyEn,
            $bodyAr,
            $deepLink,
            $category,
        ): void {
            (new BroadcastHomeContentCampaignJob(
                contentType: $contentType,
                contentId: $contentId,
                publicId: $publicId,
                titleEn: $titleEn,
                titleAr: $titleAr,
                bodyEn: $bodyEn,
                bodyAr: $bodyAr,
                deepLink: $deepLink,
                category: $category,
            ))->handle(
                app(NotificationService::class),
                app(NotificationTemplateSyncService::class),
            );
        })->afterResponse();
    }
}
