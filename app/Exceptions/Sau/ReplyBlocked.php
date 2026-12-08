<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

use App\Domain\Enums\BlockReason;

/**
 * The review site no longer accepts a reply for this review. Editing the text does not help.
 */
final class ReplyBlocked extends SauException
{
    public BlockReason $reason = BlockReason::ReplyRejected;

    public static function because(BlockReason $reason, string $message, int $status): self
    {
        $exception = new self($message, $status);
        $exception->reason = $reason;

        return $exception;
    }
}
