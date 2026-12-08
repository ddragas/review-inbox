<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

use App\Domain\Data\PolicyVerdict;
use App\Domain\Enums\PolicyViolation;

/**
 * Our reply policy said no. Nothing was sent to the review platform.
 */
final class ReplyRefused extends DraftException
{
    public PolicyViolation $violation = PolicyViolation::PostingUnavailable;

    public static function because(PolicyVerdict $verdict): self
    {
        $exception = new self($verdict->message);
        $exception->violation = $verdict->violation ?? PolicyViolation::PostingUnavailable;

        return $exception;
    }
}
