<?php

namespace App\Modules\Api\Notifications\Http\Requests;

use App\Models\TravelSearchIntent;
use App\Modules\Api\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpsertTravelSearchIntentRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $productType = strtolower(trim((string) $this->input('product_type', TravelSearchIntent::PRODUCT_FLIGHT)));

        if ($productType === '') {
            $productType = TravelSearchIntent::PRODUCT_FLIGHT;
        }

        $this->merge([
            'product_type' => $productType,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        $productType = (string) $this->input('product_type', TravelSearchIntent::PRODUCT_FLIGHT);

        return [
            'product_type' => ['required', 'string', Rule::in(TravelSearchIntent::productTypes())],
            'origin' => [
                Rule::requiredIf($productType === TravelSearchIntent::PRODUCT_FLIGHT),
                'nullable',
                'string',
                'max:64',
            ],
            'destination' => [
                Rule::requiredIf(in_array($productType, [
                    TravelSearchIntent::PRODUCT_FLIGHT,
                    TravelSearchIntent::PRODUCT_INSURANCE,
                ], true)),
                'nullable',
                'string',
                'max:64',
            ],
            'departure_date' => ['sometimes', 'nullable', 'date'],
            'return_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:departure_date'],
            'flight_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'offer_id' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cabin' => ['sometimes', 'nullable', 'string', 'max:32'],
            'lowest_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'available_seats' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'city' => [
                Rule::requiredIf($productType === TravelSearchIntent::PRODUCT_HOTEL),
                'nullable',
                'string',
                'max:120',
            ],
            'city_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'check_in' => ['sometimes', 'nullable', 'date'],
            'check_out' => ['sometimes', 'nullable', 'date', 'after_or_equal:check_in'],
            'hotel_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'hotel_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'adults' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20'],
            'zone' => ['sometimes', 'nullable', 'string', 'max:120'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'coverage_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'country' => [
                Rule::requiredIf($productType === TravelSearchIntent::PRODUCT_ESIM),
                'nullable',
                'string',
                'max:120',
            ],
            'package_id' => ['sometimes', 'nullable', 'string', 'max:120'],
            'criteria' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $productType = (string) $this->input('product_type');

            if ($productType === TravelSearchIntent::PRODUCT_HOTEL
                && ! $this->filled('city')
                && ! $this->filled('destination')
            ) {
                $validator->errors()->add('city', 'The city field is required for hotel searches.');
            }

            if ($productType === TravelSearchIntent::PRODUCT_INSURANCE
                && ! $this->filled('destination')
                && ! $this->filled('zone')
            ) {
                $validator->errors()->add('destination', 'The destination or zone field is required for insurance searches.');
            }
        });
    }
}
