<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The review site does not allow a sent reply to be deleted.
 */
final class DeleteNotAllowed extends SauException {}
