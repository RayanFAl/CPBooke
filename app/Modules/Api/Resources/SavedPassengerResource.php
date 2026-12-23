<?php

namespace App\Modules\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavedPassengerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->type,
            'title' => $this->resource->title,
            'first_name' => $this->resource->first_name,
            'last_name' => $this->resource->last_name,
            'date_of_birth' => $this->resource->date_of_birth?->format('Y-m-d'),
            'gender' => $this->resource->gender,
            'nationality' => $this->resource->nationality,
            'country_of_residence' => $this->resource->country_of_residence,
            'document_type' => $this->resource->document_type,
            'passport_number' => $this->resource->passport_number,
            'passport_issue_country' => $this->resource->passport_issue_country,
            'passport_issue_date' => $this->resource->passport_issue_date?->format('Y-m-d'),
            'passport_expiry' => $this->resource->passport_expiry?->format('Y-m-d'),
            'email' => $this->resource->email,
            'phone' => $this->resource->phone,
            'phone_2' => $this->resource->phone_2,
            'phone_3' => $this->resource->phone_3,
            'phones' => $this->resource->phonesList(),
            'seat_preference' => $this->resource->seat_preference,
            'meal_preference' => $this->resource->meal_preference,
            'is_default' => $this->resource->is_default,
            'is_self' => (bool) $this->resource->is_self,
            'link_status' => $this->resource->is_self
                ? null
                : ($this->resource->getAttribute('link_status') ?? \App\Models\SavedPassenger::LINK_SAVED),
            'linked_user_id' => $this->resource->is_self || $this->resource->linked_user_id === null
                ? null
                : (string) $this->resource->linked_user_id,
            'linked_customer_id' => $this->resource->is_self || $this->resource->linked_user_id === null
                ? null
                : $this->resource->linkedUser?->publicCustomerId(),
            'invite_status' => $this->resource->is_self
                ? null
                : ($this->resource->hasActiveInvite() ? \App\Models\SavedPassenger::LINK_INVITED : $this->resource->invite_status),
            'has_passport_image' => $this->resource->hasPassportImage(),
            'passport_image_uploaded_at' => $this->resource->passport_image_uploaded_at?->toIso8601String(),
            'created_at' => $this->resource->created_at?->toIso8601String(),
            'updated_at' => $this->resource->updated_at?->toIso8601String(),
        ];
    }
}
