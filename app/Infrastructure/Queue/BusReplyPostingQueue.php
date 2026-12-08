<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Contracts\ReplyPostingQueue;
use App\Jobs\CheckReplyStatus;
use App\Jobs\SendApprovedReply;
use Illuminate\Contracts\Bus\Dispatcher;

final readonly class BusReplyPostingQueue implements ReplyPostingQueue
{
    public function __construct(private Dispatcher $bus) {}

    public function send(int $draftId): void
    {
        $this->bus->dispatch(new SendApprovedReply($draftId));
    }

    public function checkStatus(int $draftId, int $delaySeconds): void
    {
        $this->bus->dispatch((new CheckReplyStatus($draftId))->delay($delaySeconds));
    }
}
