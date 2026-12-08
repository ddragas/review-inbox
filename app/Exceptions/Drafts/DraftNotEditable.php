<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

use App\Domain\Enums\DraftStatus;

/**
 * The text may no longer be changed: it is approved, on its way, posted or blocked for good.
 */
final class DraftNotEditable extends DraftException
{
    public static function inStatus(DraftStatus $status): self
    {
        return new self(match ($status) {
            DraftStatus::Approved, DraftStatus::Posting => 'This reply is approved and is being posted. It can no longer be changed.',
            DraftStatus::Posted => 'This reply is already posted.',
            DraftStatus::Blocked => 'The review site no longer accepts a reply to this review.',
            default => 'This reply was changed by someone else in the meantime. Reload and try again.',
        });
    }
}
