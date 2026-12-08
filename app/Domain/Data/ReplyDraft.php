<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\DraftStatus;
use Carbon\CarbonImmutable;

/**
 * Our own record of a reply: the text, who approved it and how far it got.
 */
final readonly class ReplyDraft
{
    /**
     * @param  string|null  $aiBody  the AI's original text, kept to tell whether a person edited it
     * @param  string|null  $problemCode  machine-readable reason for needs_changes, blocked or failed
     * @param  string|null  $problemMessage  the same reason as a sentence
     * @param  int  $statusChecks  how often we have asked the platform whether the reply is posted
     */
    public function __construct(
        public int $id,
        public int $reviewId,
        public int $locationId,
        public string $siteName,
        public string $body,
        public DraftStatus $status,
        public ?int $aiDraftId = null,
        public ?string $aiBody = null,
        public ?string $problemCode = null,
        public ?string $problemMessage = null,
        public ?int $approvedBy = null,
        public ?CarbonImmutable $approvedAt = null,
        public ?int $remoteReplyId = null,
        public ?CarbonImmutable $postedAt = null,
        public int $statusChecks = 0,
    ) {}

    public function startedFromAi(): bool
    {
        return $this->aiDraftId !== null;
    }

    public function editedAfterAi(): bool
    {
        return $this->aiBody !== null && $this->aiBody !== $this->body;
    }
}
