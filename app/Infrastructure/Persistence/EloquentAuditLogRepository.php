<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Contracts\AuditLogRepository;
use App\Domain\Data\AuditEntry;
use App\Models\AuditRecord;
use Carbon\CarbonImmutable;

final class EloquentAuditLogRepository implements AuditLogRepository
{
    public function record(AuditEntry $entry): void
    {
        AuditRecord::query()->create([
            'reply_draft_id' => $entry->draftId,
            'review_id' => $entry->reviewId,
            'user_id' => $entry->userId,
            'event' => $entry->event,
            'from_status' => $entry->from,
            'to_status' => $entry->to,
            'body' => $entry->body,
            'detail' => $entry->detail,
            'created_at' => $entry->recordedAt ?? CarbonImmutable::now(),
        ]);
    }

    public function forReview(int $reviewId): array
    {
        $entries = [];

        foreach (AuditRecord::query()->with('user:id,name')->where('review_id', $reviewId)->orderBy('created_at')->orderBy('id')->get() as $record) {
            $entries[] = new AuditEntry(
                draftId: $record->reply_draft_id,
                reviewId: $record->review_id,
                event: $record->event,
                userId: $record->user_id,
                from: $record->from_status,
                to: $record->to_status,
                body: $record->body,
                detail: $record->detail,
                recordedAt: $record->created_at,
                userName: $record->user?->name,
            );
        }

        return $entries;
    }
}
