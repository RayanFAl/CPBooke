<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

final class CustomerCodeGenerator
{
    public const MIN = 1000;

    public const MAX = 9999;

    public static function next(): string
    {
        for ($attempt = 0; $attempt < 80; $attempt++) {
            $code = (string) random_int(self::MIN, self::MAX);

            $exists = User::withTrashed()
                ->where('customer_code', $code)
                ->exists();

            if (! $exists) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to allocate a unique 4-digit customer ID.');
    }

    public static function isValid(?string $code): bool
    {
        return is_string($code) && preg_match('/^\d{4}$/', $code) === 1;
    }
}
