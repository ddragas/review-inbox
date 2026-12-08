<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

use RuntimeException;

/**
 * Base for everything the review platform can refuse or fail at.
 * The message is the platform's own sentence, safe to show to a person.
 */
abstract class SauException extends RuntimeException
{
    final public function __construct(
        string $message,
        public readonly int $status = 0,
    ) {
        parent::__construct($message);
    }
}
