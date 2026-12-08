<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\ReplyApprovalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendApprovedReply implements ShouldQueue
{
    use Queueable;

    /** Never retried by the queue: a second attempt could post a second reply. */
    public int $tries = 1;

    public function __construct(public readonly int $draftId) {}

    public function handle(ReplyApprovalService $approvals): void
    {
        $approvals->send($this->draftId);
    }
}
