<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\AuditLogRepository;
use App\Domain\Data\AuditEntry;
use App\Domain\Enums\AuditEvent;

final class InMemoryAuditLogRepository implements AuditLogRepository
{
    /** @var list<AuditEntry> */
    public array $entries = [];

    public function record(AuditEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    public function forReview(int $reviewId): array
    {
        return array_values(array_filter($this->entries, static fn (AuditEntry $entry): bool => $entry->reviewId === $reviewId));
    }

    /**
     * @return list<AuditEvent>
     */
    public function events(): array
    {
        return array_map(static fn (AuditEntry $entry): AuditEvent => $entry->event, $this->entries);
    }

    public function last(): ?AuditEntry
    {
        return $this->entries === [] ? null : $this->entries[count($this->entries) - 1];
    }
}
