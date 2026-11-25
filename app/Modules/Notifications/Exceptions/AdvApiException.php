<?php

namespace App\Modules\Notifications\Exceptions;

use RuntimeException;

class AdvApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?array $payload = null,
        public readonly ?string $providerCode = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function isInsufficientBalance(): bool
    {
        return $this->statusCode === 402;
    }

    public function isNoFeatures(): bool
    {
        if ($this->providerCode === 'ERROR_NO_FEATURES') {
            return true;
        }

        if (! is_array($this->payload)) {
            return false;
        }

        return ($this->payload['result'] ?? null) === 'ERROR_NO_FEATURES'
            || ($this->payload['status'] ?? null) === false;
    }
}
