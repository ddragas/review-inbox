<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

final class DraftAlreadyExists extends DraftException
{
    public static function forReview(int $reviewId): self
    {
        return new self("Review {$reviewId} already has a reply draft.");
    }
}
