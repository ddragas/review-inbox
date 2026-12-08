<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * The reply state a review list can be narrowed to.
 */
enum ReviewFilter: string
{
    case AwaitingResponse = 'awaiting_response';
    case ReplyPending = 'pending';
    case ReplyPosted = 'complete';
    case ReplyFailed = 'error';
}
