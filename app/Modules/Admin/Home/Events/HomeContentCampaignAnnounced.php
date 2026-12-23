<?php

namespace App\Modules\Admin\Home\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HomeContentCampaignAnnounced
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<User>  $users
     */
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
        public readonly array $users,
    ) {}
}
