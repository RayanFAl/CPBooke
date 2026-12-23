<?php

namespace App\Modules\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LinkedAccountSearchUserResource extends JsonResource
{
    /**
     * Minimal public profile for link search.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'found' => true,
            'id' => (string) $this->resource->id,
            'user_id' => (string) $this->resource->id,
            'customer_id' => $this->resource->publicCustomerId(),
            'name' => $this->resource->full_name ?: $this->resource->name,
            'avatar' => $this->resource->avatarUrl(),
        ];
    }
}
