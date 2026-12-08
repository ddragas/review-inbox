<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\ReplyStatus;
use Carbon\CarbonImmutable;

/**
 * The reply the API holds for a review, with its posting state.
 */
final readonly class Reply
{
    public function __construct(
        public int $id,
        public ReplyStatus $status,
        public string $rawStatus,
        public string $text,
        public ?CarbonImmutable $repliedAt,
        public ?string $failureReason,
    ) {}
}
