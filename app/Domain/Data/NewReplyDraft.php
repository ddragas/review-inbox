<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class NewReplyDraft
{
    public function __construct(
        public int $reviewId,
        public int $locationId,
        public string $siteName,
        public string $body,
        public ?int $aiDraftId = null,
        public ?string $aiBody = null,
    ) {}
}
