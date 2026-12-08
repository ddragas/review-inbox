<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\ReplyDraftRepository;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\DraftStatus;
use App\Exceptions\Drafts\DraftAlreadyExists;

final class InMemoryReplyDraftRepository implements ReplyDraftRepository
{
    /** @var array<int, ReplyDraft> */
    private array $drafts = [];

    private int $nextId = 1;

    public function find(int $draftId): ?ReplyDraft
    {
        return $this->drafts[$draftId] ?? null;
    }

    public function findByReview(int $reviewId): ?ReplyDraft
    {
        foreach ($this->drafts as $draft) {
            if ($draft->reviewId === $reviewId) {
                return $draft;
            }
        }

        return null;
    }

    public function findByReviews(array $reviewIds): array
    {
        $found = [];

        foreach ($this->drafts as $draft) {
            if (in_array($draft->reviewId, $reviewIds, true)) {
                $found[$draft->reviewId] = $draft;
            }
        }

        return $found;
    }

    public function create(NewReplyDraft $draft): ReplyDraft
    {
        if ($this->findByReview($draft->reviewId) !== null) {
            throw DraftAlreadyExists::forReview($draft->reviewId);
        }

        $id = $this->nextId++;

        return $this->drafts[$id] = new ReplyDraft($id, $draft->reviewId, $draft->locationId, $draft->siteName, $draft->body, DraftStatus::Draft, $draft->aiDraftId, $draft->aiBody);
    }

    public function updateText(int $draftId, string $body, ?int $aiDraftId, ?string $aiBody): bool
    {
        $draft = $this->drafts[$draftId] ?? null;

        if ($draft === null || $draft->status !== DraftStatus::Draft) {
            return false;
        }

        $this->drafts[$draftId] = $this->copy($draft, ['body' => $body, 'aiDraftId' => $aiDraftId, 'aiBody' => $aiBody]);

        return true;
    }

    public function transition(int $draftId, DraftStatus $from, DraftStatus $to, DraftChanges $changes): bool
    {
        $from->assertCanBecome($to);
        $draft = $this->drafts[$draftId] ?? null;

        if ($draft === null || $draft->status !== $from) {
            return false;
        }

        $this->drafts[$draftId] = $this->copy($draft, [
            'status' => $to,
            'problemCode' => $changes->problemCode,
            'problemMessage' => $changes->problemMessage,
            'approvedBy' => $changes->approvedBy ?? $draft->approvedBy,
            'approvedAt' => $changes->approvedAt ?? $draft->approvedAt,
            'remoteReplyId' => $changes->remoteReplyId ?? $draft->remoteReplyId,
            'postedAt' => $changes->postedAt ?? $draft->postedAt,
            'statusChecks' => $to === DraftStatus::Posting ? 0 : $draft->statusChecks,
        ]);

        return true;
    }

    public function recordStatusCheck(int $draftId): int
    {
        $draft = $this->drafts[$draftId];
        $this->drafts[$draftId] = $this->copy($draft, ['statusChecks' => $draft->statusChecks + 1]);

        return $draft->statusChecks + 1;
    }

    /**
     * Test helper: put a draft straight into a status, as if earlier steps had happened.
     */
    public function force(int $draftId, DraftStatus $status): ReplyDraft
    {
        return $this->drafts[$draftId] = $this->copy($this->drafts[$draftId], ['status' => $status]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function copy(ReplyDraft $draft, array $changes): ReplyDraft
    {
        return new ReplyDraft(...[...get_object_vars($draft), ...$changes]);
    }
}
