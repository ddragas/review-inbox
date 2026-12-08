<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class ReviewSite
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $color,
    ) {}
}
