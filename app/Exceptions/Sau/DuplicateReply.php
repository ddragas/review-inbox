<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The text is the same as the reply already on the review (400).
 */
final class DuplicateReply extends SauException {}
