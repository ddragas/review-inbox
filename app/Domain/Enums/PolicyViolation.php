<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Why a reply may not be sent. Checked by us before anything reaches the review platform.
 */
enum PolicyViolation: string
{
    // The text itself: a person can fix these by editing.
    case EmptyText = 'empty_text';
    case TooShort = 'response_too_short';
    case TooLong = 'response_too_long';
    case ContainsLink = 'response_contains_link';
    case SameAsCurrentReply = 'same_as_current_reply';

    // The review site no longer accepts a reply: final.
    case WindowClosed = 'reply_window_closed';
    case AlreadySent = 'reply_already_sent';
    case Rejected = 'reply_rejected';

    // Not possible right now, and editing the text does not help.
    case SiteNotConnected = 'site_not_connected';
    case PostingUnavailable = 'posting_unavailable';
    case ReplyInProgress = 'reply_in_progress';

    public function isFixableByEditing(): bool
    {
        return in_array($this, [self::EmptyText, self::TooShort, self::TooLong, self::ContainsLink, self::SameAsCurrentReply], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::WindowClosed, self::AlreadySent, self::Rejected], true);
    }

    public static function fromBlockReason(BlockReason $reason): self
    {
        return match ($reason) {
            BlockReason::ReplyWindowClosed => self::WindowClosed,
            BlockReason::ReplyAlreadySent => self::AlreadySent,
            BlockReason::ReplyRejected => self::Rejected,
        };
    }
}
