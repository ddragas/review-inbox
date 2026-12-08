<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Contracts\ReplyDraftRepository;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\DraftStatus;
use App\Exceptions\Drafts\DraftAlreadyExists;
use App\Models\ReplyDraftRecord;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

final class EloquentReplyDraftRepository implements ReplyDraftRepository
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    public function find(int $draftId): ?ReplyDraft
    {
        $record = ReplyDraftRecord::query()->find($draftId);

        return $record === null ? null : $this->toDraft($record);
    }

    public function findByReview(int $reviewId): ?ReplyDraft
    {
        $record = ReplyDraftRecord::query()->where('review_id', $reviewId)->first();

        return $record === null ? null : $this->toDraft($record);
    }

    public function findByReviews(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }

        $drafts = [];

        foreach (ReplyDraftRecord::query()->whereIn('review_id', $reviewIds)->get() as $record) {
            $drafts[$record->review_id] = $this->toDraft($record);
        }

        return $drafts;
    }

    public function create(NewReplyDraft $draft): ReplyDraft
    {
        $attributes = [
            'review_id' => $draft->reviewId,
            'location_id' => $draft->locationId,
            'site_name' => $draft->siteName,
            'body' => $draft->body,
            'status' => DraftStatus::Draft,
            'ai_draft_id' => $draft->aiDraftId,
            'ai_body' => $draft->aiBody,
        ];

        try {
            // Inside its own transaction (a savepoint when one is already open): on PostgreSQL a
            // unique violation otherwise aborts the caller's whole transaction.
            $record = $this->connection->transaction(
                static fn (): ReplyDraftRecord => ReplyDraftRecord::query()->create($attributes),
            );
        } catch (UniqueConstraintViolationException) {
            throw DraftAlreadyExists::forReview($draft->reviewId);
        }

        return $this->toDraft($record->refresh());
    }

    public function updateText(int $draftId, string $body, ?int $aiDraftId, ?string $aiBody): bool
    {
        return ReplyDraftRecord::query()
            ->whereKey($draftId)
            ->where('status', DraftStatus::Draft->value)
            ->update(['body' => $body, 'ai_draft_id' => $aiDraftId, 'ai_body' => $aiBody]) === 1;
    }

    public function transition(int $draftId, DraftStatus $from, DraftStatus $to, DraftChanges $changes): bool
    {
        $from->assertCanBecome($to);

        $attributes = [
            'status' => $to->value,
            'problem_code' => $changes->problemCode,
            'problem_message' => $changes->problemMessage,
            ...array_filter([
                'approved_by' => $changes->approvedBy,
                'approved_at' => $changes->approvedAt,
                'remote_reply_id' => $changes->remoteReplyId,
                'posted_at' => $changes->postedAt,
            ], static fn (mixed $value): bool => $value !== null),
        ];

        if ($to === DraftStatus::Posting) {
            $attributes['status_checks'] = 0;
        }

        // The status in the WHERE clause is what makes this safe against two requests at once:
        // only one of them finds the row still in $from.
        return ReplyDraftRecord::query()
            ->whereKey($draftId)
            ->where('status', $from->value)
            ->update($attributes) === 1;
    }

    public function recordStatusCheck(int $draftId): int
    {
        ReplyDraftRecord::query()->whereKey($draftId)->increment('status_checks');

        return (int) ReplyDraftRecord::query()->whereKey($draftId)->value('status_checks');
    }

    private function toDraft(ReplyDraftRecord $record): ReplyDraft
    {
        return new ReplyDraft(
            id: $record->id,
            reviewId: $record->review_id,
            locationId: $record->location_id,
            siteName: $record->site_name,
            body: $record->body,
            status: $record->status,
            aiDraftId: $record->ai_draft_id,
            aiBody: $record->ai_body,
            problemCode: $record->problem_code,
            problemMessage: $record->problem_message,
            approvedBy: $record->approved_by,
            approvedAt: $record->approved_at,
            remoteReplyId: $record->remote_reply_id,
            postedAt: $record->posted_at,
            statusChecks: $record->status_checks,
        );
    }
}
