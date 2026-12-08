<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The review is a rating only, so the AI has nothing to answer. A person can still write a reply.
 */
final class ReviewHasNoText extends SauException {}
