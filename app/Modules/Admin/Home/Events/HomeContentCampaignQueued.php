<?php

namespace App\Modules\Admin\Home\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired once when an admin publishes a home banner/offer and chooses to notify everyone.
 * The listener fans out per-user pushes after the HTTP response.
 */
class HomeContentCampaignQueued
{
    use Dispatchable;
    use SerializesModels;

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
}
