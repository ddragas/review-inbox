<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

use App\Domain\Enums\DraftStatus;

final class DraftNotApprovable extends DraftException
{
    public static function inStatus(DraftStatus $status): self
    {
        return new self(match ($status) {
            DraftStatus::NeedsChanges => 'The review site refused this text. Edit it before approving again.',
            DraftStatus::Failed => 'Posting this reply failed. Save the text again to retry, then approve it.',
            DraftStatus::Blocked => 'The review site no longer accepts a reply to this review.',
            default => "A reply that is {$status->value} cannot be approved.",
        });
    }

    public static function becauseTextChanged(): self
    {
        return new self('The text was changed after you opened it. Read the current text and approve again.');
    }
}
