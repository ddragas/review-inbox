<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The platform refused the request for a reason we have no specific type for:
 * an unknown id, a value it does not allow, a location outside the key's reach.
 */
final class RequestRejected extends SauException
{
    /** @var array<string, list<string>> */
    public array $fieldErrors = [];

    /**
     * @param  array<string, list<string>>  $fieldErrors
     */
    public static function withFields(string $message, int $status, array $fieldErrors): self
    {
        $exception = new self($message, $status);
        $exception->fieldErrors = $fieldErrors;

        return $exception;
    }
}
