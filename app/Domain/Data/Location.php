<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class Location
{
    public function __construct(
        public int $id,
        public string $name,
        public string $accountName,
        public ?string $address,
        public ?string $clientLocationId,
    ) {}
}
