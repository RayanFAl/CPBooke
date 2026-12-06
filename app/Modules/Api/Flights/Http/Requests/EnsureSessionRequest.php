<?php

namespace App\Modules\Api\Flights\Http\Requests;

use App\Modules\Api\Support\Http\Requests\ApiFormRequest;

class EnsureSessionRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->has('origin')) {
            $merge['origin'] = strtoupper(trim((string) $this->input('origin')));
        }
        if ($this->has('destination')) {
            $merge['destination'] = strtoupper(trim((string) $this->input('destination')));
        }
        if ($this->has('cabin_class')) {
            $merge['cabin_class'] = strtolower(trim((string) $this->input('cabin_class')));
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'min:3', 'max:32'],
            'destination' => ['required', 'string', 'min:3', 'max:32'],
            'date' => ['required', 'date_format:Y-m-d'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'adults' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'cabin_class' => ['sometimes', 'string', 'in:economy,business,first,all'],
            'offer_signature' => ['required', 'string', 'min:3', 'max:255'],
            'preferred_provider_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
