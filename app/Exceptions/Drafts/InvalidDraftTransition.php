<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

use App\Domain\Enums\DraftStatus;

final class InvalidDraftTransition extends DraftException
{
    public static function between(DraftStatus $from, DraftStatus $to): self
    {
        return new self("A reply cannot go from {$from->value} to {$to->value}.");
    }
}
