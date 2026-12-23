<?php

namespace App\Modules\Api\Orders\Support;

final class PassengerLinkFields
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(string $prefix = 'passengers'): array
    {
        return [
            $prefix.'.*.saved_passenger_id' => ['nullable', 'string', 'max:40'],
            $prefix.'.*.linked_user_id' => ['nullable', 'string', 'max:40'],
        ];
    }
}
