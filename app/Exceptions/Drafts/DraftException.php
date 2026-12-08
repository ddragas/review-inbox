<?php

declare(strict_types=1);

namespace App\Exceptions\Drafts;

use RuntimeException;

/**
 * Base for refusals that come from our own rules, not from the review platform.
 */
abstract class DraftException extends RuntimeException {}
