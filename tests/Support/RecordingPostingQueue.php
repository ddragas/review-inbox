<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\ReplyPostingQueue;

final class RecordingPostingQueue implements ReplyPostingQueue
{
    /** @var list<int> */
    public array $sends = [];

    /** @var list<int> */
    public array $statusChecks = [];

    public function send(int $draftId): void
    {
        $this->sends[] = $draftId;
    }

    public function checkStatus(int $draftId, int $delaySeconds): void
    {
        $this->statusChecks[] = $draftId;
    }
}
