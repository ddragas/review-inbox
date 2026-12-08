<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class ReviewPage
{
    /**
     * @param  list<Review>  $reviews
     */
    public function __construct(
        public array $reviews,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
    ) {}
}
