<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The API key is missing, expired or revoked (401).
 */
final class Unauthenticated extends SauException {}
