<?php

namespace App\Modules\Api\Flights\Http\Requests;

use App\Modules\Api\Support\Http\Requests\ApiFormRequest;

class CalendarHintsRequest extends ApiFormRequest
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
        if ($this->has('month')) {
            $month = trim((string) $this->input('month'));
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $month) === 1) {
                $month = substr($month, 0, 7);
            }
            $merge['month'] = $month;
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
            'month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'adults' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'cabin_class' => ['sometimes', 'string', 'in:economy,business,first,all'],
        ];
    }
}
