<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\ReplyApprovalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CheckReplyStatus implements ShouldQueue
{
    use Queueable;

    /** The service schedules the next check itself and counts them. */
    public int $tries = 1;

    public function __construct(public readonly int $draftId) {}

    public function handle(ReplyApprovalService $approvals): void
    {
        $approvals->checkStatus($this->draftId);
    }
}
