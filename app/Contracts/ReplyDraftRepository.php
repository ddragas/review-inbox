<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\DraftStatus;
use App\Exceptions\Drafts\DraftAlreadyExists;
use App\Exceptions\Drafts\InvalidDraftTransition;

interface ReplyDraftRepository
{
    public function find(int $draftId): ?ReplyDraft;

    public function findByReview(int $reviewId): ?ReplyDraft;

    /**
     * @param  list<int>  $reviewIds
     * @return array<int, ReplyDraft> keyed by review id
     */
    public function findByReviews(array $reviewIds): array;

    /**
     * A review has at most one draft.
     *
     * @throws DraftAlreadyExists
     */
    public function create(NewReplyDraft $draft): ReplyDraft;

    /**
     * Replace the text, only while the draft is still in status "draft".
     *
     * @return bool false when the draft is no longer a draft (someone approved it meanwhile)
     */
    public function updateText(int $draftId, string $body, ?int $aiDraftId, ?string $aiBody): bool;

    /**
     * Move the draft from one status to another in one atomic step.
     *
     * @return bool false when the draft was not in $from any more: someone else got there first
     *
     * @throws InvalidDraftTransition when the status model does not allow the move at all
     */
    public function transition(int $draftId, DraftStatus $from, DraftStatus $to, DraftChanges $changes): bool;

    /**
     * Count one more "is it posted yet?" check and return the new count.
     */
    public function recordStatusCheck(int $draftId): int;
}
