<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * What is wrong with the reply text itself. Fixable: the person edits the text and tries again.
 */
enum ReplyFault: string
{
    case TooLong = 'response_too_long';
    case TooShort = 'response_too_short';
    case ContainsLink = 'response_contains_link';
}
