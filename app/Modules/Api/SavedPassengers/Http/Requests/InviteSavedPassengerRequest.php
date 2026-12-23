<?php

namespace App\Modules\Api\SavedPassengers\Http\Requests;

use App\Modules\Api\Support\Http\Requests\ApiFormRequest;

class InviteSavedPassengerRequest extends ApiFormRequest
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
        return [
            'phone' => ['required', 'string', 'max:30'],
        ];
    }
}
