<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Domain\Data\AuditEntry;

interface AuditLogRepository
{
    public function record(AuditEntry $entry): void;

    /**
     * @return list<AuditEntry> oldest first
     */
    public function forReview(int $reviewId): array;
}
