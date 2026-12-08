<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class AiDraft
{
    /**
     * @param  int|null  $remaining  AI drafts left this period; null when there is no cap
     */
    public function __construct(
        public int $id,
        public string $text,
        public ?int $remaining,
        public bool $billedAsOverage,
    ) {}
}
