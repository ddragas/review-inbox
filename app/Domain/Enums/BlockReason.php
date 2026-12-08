<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Why a review site no longer accepts a reply for a review. Final: editing the text does not help.
 */
enum BlockReason: string
{
    case ReplyWindowClosed = 'reply_window_closed';
    case ReplyAlreadySent = 'reply_already_sent';
    case ReplyRejected = 'reply_rejected';
}
