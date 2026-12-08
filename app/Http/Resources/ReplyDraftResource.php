<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\DraftStatus;
use App\Services\ReplyApprovalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read ReplyDraft $resource
 */
final class ReplyDraftResource extends JsonResource
{
    private const int WORKER_GRACE_SECONDS = 20;

    public function __construct(ReplyDraft $draft)
    {
        parent::__construct($draft);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $draft = $this->resource;

        return [
            'id' => $draft->id,
            'body' => $draft->body,
            'status' => $draft->status->value,
            'is_editable' => $draft->status->isEditable(),
            'is_final' => $draft->status->isFinal(),
            'from_ai' => $draft->startedFromAi(),
            'edited_after_ai' => $draft->editedAfterAi(),
            'problem_code' => $draft->problemCode,
            'problem_message' => $draft->problemMessage,
            'approved_at' => $draft->approvedAt?->toIso8601String(),
            'posted_at' => $draft->postedAt?->toIso8601String(),
            'still_posting' => $draft->status === DraftStatus::Posting
                && $draft->statusChecks >= ReplyApprovalService::MAX_STATUS_CHECKS,
            // Approved but not picked up by the queue worker: the page must not spin forever.
            'waiting_for_worker' => $draft->status === DraftStatus::Approved
                && $draft->approvedAt !== null
                && $draft->approvedAt->diffInSeconds(now()) > self::WORKER_GRACE_SECONDS,
        ];
    }
}
