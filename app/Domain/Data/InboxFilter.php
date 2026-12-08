<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\ReviewFilter;

/**
 * What the person asked the inbox to show.
 */
final readonly class InboxFilter
{
    public function __construct(
        public ?ReviewFilter $state = null,
        public ?int $siteId = null,
        public ?int $rating = null,
        public ?string $search = null,
        public bool $onlyAnswerable = false,
        public int $page = 1,
        public int $perPage = 20,
    ) {}
}
