<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\DraftStatus;
use Carbon\CarbonImmutable;

/**
 * One line of the audit trail: who did what to a reply, and the text at that moment.
 */
final readonly class AuditEntry
{
    /**
     * @param  int|null  $userId  null when the system acted (sending, status checks)
     * @param  CarbonImmutable|null  $recordedAt  set by the repository
     * @param  string|null  $userName  filled when the trail is read
     */
    public function __construct(
        public int $draftId,
        public int $reviewId,
        public AuditEvent $event,
        public ?int $userId = null,
        public ?DraftStatus $from = null,
        public ?DraftStatus $to = null,
        public ?string $body = null,
        public ?string $detail = null,
        public ?CarbonImmutable $recordedAt = null,
        public ?string $userName = null,
    ) {}
}
