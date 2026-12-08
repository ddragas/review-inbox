<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\ReviewFilter;
use InvalidArgumentException;

final readonly class ReviewQuery
{
    /**
     * @param  list<int>  $ratings  star ratings to include; empty means all
     */
    public function __construct(
        public int $locationId,
        public ?ReviewFilter $filter = null,
        public ?int $siteId = null,
        public array $ratings = [],
        public ?string $search = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
        if ($page < 1) {
            throw new InvalidArgumentException('Page starts at 1.');
        }

        if ($perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Page size must be between 1 and 100.');
        }
    }
}
