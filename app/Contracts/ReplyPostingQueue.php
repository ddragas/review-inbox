<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Background work for an approved reply. Kept behind an interface so services do not know the queue.
 */
interface ReplyPostingQueue
{
    /**
     * Send the approved reply to the review platform.
     */
    public function send(int $draftId): void;

    /**
     * Ask the platform, after a pause, whether the reply is posted.
     */
    public function checkStatus(int $draftId, int $delaySeconds): void;
}
