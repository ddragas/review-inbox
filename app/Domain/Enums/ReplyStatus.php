<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Where a reply is on its way to the review site.
 *
 * The API documents the status as free text ("complete", "pending", "or why it wasn't posted,
 * e.g. login_error"), so everything that is neither pending nor complete counts as failed.
 */
enum ReplyStatus: string
{
    case Pending = 'pending';
    case Posted = 'posted';
    case Failed = 'failed';

    public static function fromApi(string $status): self
    {
        return match ($status) {
            'pending' => self::Pending,
            'complete' => self::Posted,
            default => self::Failed,
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}
