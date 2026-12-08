<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use App\Exceptions\Drafts\InvalidDraftTransition;

/**
 * The life of a reply draft, from first text to the review site's answer.
 *
 *   draft ──approve──▶ approved ──send──▶ posting ──▶ posted
 *     ▲  └─(site no longer accepts a reply)─▶ blocked ◀──┤
 *     │                                                   ├─▶ needs_changes ─┐
 *     │                                                   └─▶ failed ────────┤
 *     └──────────────────────(a person edits the text)──────────────────────┘
 */
enum DraftStatus: string
{
    /** Text exists and can be edited. Nothing has been sent. */
    case Draft = 'draft';

    /** A person approved this exact text. It is waiting to be sent. */
    case Approved = 'approved';

    /** Sending has started; the review site has not confirmed yet. */
    case Posting = 'posting';

    /** The review site shows the reply. */
    case Posted = 'posted';

    /** Refused for a reason the person can fix by editing: too long, too short, a link, same text. */
    case NeedsChanges = 'needs_changes';

    /** The review site no longer accepts a reply for this review. */
    case Blocked = 'blocked';

    /** Not posted for a reason outside the text: site error, quota, connection, outage. */
    case Failed = 'failed';

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Approved, self::Blocked],
            self::Approved => [self::Posting],
            self::Posting => [self::Posted, self::NeedsChanges, self::Blocked, self::Failed],
            self::NeedsChanges, self::Failed => [self::Draft],
            self::Posted, self::Blocked => [],
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function assertCanBecome(self $next): void
    {
        if (! $this->canBecome($next)) {
            throw InvalidDraftTransition::between($this, $next);
        }
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }

    /**
     * Whether a person may change the text now.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::NeedsChanges, self::Failed], true);
    }

    /**
     * Approved, on its way or done: a second approval must not send anything again.
     */
    public function isApprovedOrBeyond(): bool
    {
        return in_array($this, [self::Approved, self::Posting, self::Posted], true);
    }
}
