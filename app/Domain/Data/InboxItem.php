<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\ReplyStatus;

/**
 * A review as the inbox shows it: the review, our draft for it and whether a reply is possible.
 */
final readonly class InboxItem
{
    /**
     * @param  list<AuditEntry>  $history  filled only when one review is opened
     */
    public function __construct(
        public Review $review,
        public ?ReplyDraft $draft,
        public PolicyVerdict $canReply,
        public array $history = [],
    ) {}

    /**
     * One word for where the reply to this review stands: our draft's status when we have a
     * draft, otherwise what the review platform shows.
     */
    public function state(): string
    {
        $reply = $this->review->reply;

        return match (true) {
            $this->draft !== null => $this->draft->status->value,
            $reply?->status === ReplyStatus::Posted => 'replied',
            $reply?->status === ReplyStatus::Pending => 'posting',
            $reply?->status === ReplyStatus::Failed => 'failed',
            ! $this->canReply->isAllowed() => 'cannot_reply',
            default => 'awaiting',
        };
    }
}
