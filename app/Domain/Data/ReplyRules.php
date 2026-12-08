<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\BlockReason;

/**
 * The review site's own rules for replying to one review.
 */
final readonly class ReplyRules
{
    public function __construct(
        public int $minLength,
        public int $maxLength,
        public int $aiMaxLength,
        public ?int $replyWindowDays,
        public bool $canReply,
        public bool $canDelete,
        public ?BlockReason $blockReason,
    ) {}
}
