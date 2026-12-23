<?php

namespace App\Modules\Api\SavedPassengers\Http\Requests;

use App\Models\LinkedAccount;
use App\Modules\Api\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class LinkSavedPassengerRequest extends ApiFormRequest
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
            'identifier' => ['required', 'string', 'max:191'],
            'relationship_type' => ['required', 'string', Rule::in(LinkedAccount::relationshipTypes())],
            'nickname' => ['nullable', 'string', 'max:120'],
        ];
    }
}
