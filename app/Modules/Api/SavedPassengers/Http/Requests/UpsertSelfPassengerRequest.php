<?php

namespace App\Modules\Api\SavedPassengers\Http\Requests;

use App\Modules\Api\DTO\CreateSavedPassengerDTO;
use App\Modules\Api\SavedPassengers\Rules\UniquePassportNumberForUser;
use App\Modules\Api\SavedPassengers\Services\SavedPassengerLinkService;

class UpsertSelfPassengerRequest extends SavedPassengerFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $self = app(SavedPassengerLinkService::class)->selfPassenger($this->user());

        return [
            ...$this->passengerRules(),
            'type' => ['sometimes', 'string', 'in:ADT,CHD,INF'],
            'document_type' => ['sometimes', 'string', 'in:passport,national_id'],
            'passport_number' => [
                'required',
                'string',
                'max:50',
                new UniquePassportNumberForUser($this->user(), $self?->id),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        $payload = $this->validated();
        $payload['type'] = $payload['type'] ?? 'ADT';
        $payload['document_type'] = $payload['document_type'] ?? 'passport';
        $payload['is_default'] = true;

        return CreateSavedPassengerDTO::fromArray($payload)->toAttributes((int) $this->user()->id);
    }
}
