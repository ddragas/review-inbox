<?php

declare(strict_types=1);

namespace App\Domain\Data;

use Carbon\CarbonImmutable;

/**
 * What a status change writes besides the status. The problem is always written (null clears it);
 * the other values are written only when given.
 */
final readonly class DraftChanges
{
    public function __construct(
        public ?string $problemCode = null,
        public ?string $problemMessage = null,
        public ?int $approvedBy = null,
        public ?CarbonImmutable $approvedAt = null,
        public ?int $remoteReplyId = null,
        public ?CarbonImmutable $postedAt = null,
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public static function problem(string $code, string $message): self
    {
        return new self(problemCode: $code, problemMessage: $message);
    }
}
