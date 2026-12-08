<?php

declare(strict_types=1);

namespace App\Domain\Data;

final readonly class TokenIdentity
{
    public function __construct(
        public int $userId,
        public string $role,
        public int $companyId,
        public string $companyName,
        public int $locationCount,
    ) {}
}
