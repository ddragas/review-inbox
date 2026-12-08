<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

use App\Domain\Enums\ReplyFault;

/**
 * The reply text breaks a rule of the review site and can be fixed by editing it.
 */
final class ReplyNeedsChanges extends SauException
{
    public ReplyFault $fault = ReplyFault::TooLong;

    public static function because(ReplyFault $fault, string $message, int $status): self
    {
        $exception = new self($message, $status);
        $exception->fault = $fault;

        return $exception;
    }
}
