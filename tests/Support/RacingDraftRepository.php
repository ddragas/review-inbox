<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\ReplyDraftRepository;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\DraftStatus;
use Carbon\CarbonImmutable;

/**
 * Behaves like the wrapped repository, except that another request (user 77) approves the draft
 * a moment before ours does. Used to prove that losing the race sends nothing.
 */
abstract class RacingDraftRepository implements ReplyDraftRepository
{
    public function __construct(private readonly ReplyDraftRepository $inner) {}

    public function find(int $draftId): ?ReplyDraft
    {
        return $this->inner->find($draftId);
    }

    public function findByReview(int $reviewId): ?ReplyDraft
    {
        return $this->inner->findByReview($reviewId);
    }

    public function findByReviews(array $reviewIds): array
    {
        return $this->inner->findByReviews($reviewIds);
    }

    public function create(NewReplyDraft $draft): ReplyDraft
    {
        return $this->inner->create($draft);
    }

    public function updateText(int $draftId, string $body, ?int $aiDraftId, ?string $aiBody): bool
    {
        return $this->inner->updateText($draftId, $body, $aiDraftId, $aiBody);
    }

    public function transition(int $draftId, DraftStatus $from, DraftStatus $to, DraftChanges $changes): bool
    {
        if ($from === DraftStatus::Draft && $to === DraftStatus::Approved) {
            $this->inner->transition($draftId, $from, $to, new DraftChanges(approvedBy: 77, approvedAt: CarbonImmutable::now()));
        }

        return $this->inner->transition($draftId, $from, $to, $changes);
    }

    public function recordStatusCheck(int $draftId): int
    {
        return $this->inner->recordStatusCheck($draftId);
    }
}
