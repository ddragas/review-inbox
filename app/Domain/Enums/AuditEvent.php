<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum AuditEvent: string
{
    case AiDrafted = 'ai_drafted';
    case ManuallyDrafted = 'manually_drafted';
    case Edited = 'edited';
    case Approved = 'approved';
    case SentToPlatform = 'sent_to_platform';
    case SendUnconfirmed = 'send_unconfirmed';
    case Posted = 'posted';
    case NeedsChanges = 'needs_changes';
    case Blocked = 'blocked';
    case Failed = 'failed';
    case StillPending = 'still_pending';
    case RetryRequested = 'retry_requested';
}
