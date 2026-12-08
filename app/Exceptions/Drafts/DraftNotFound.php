<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

final class DraftNotFound extends DraftException
{
    public static function withId(int $draftId): self
    {
        return new self("Reply draft {$draftId} does not exist.");
    }
}
