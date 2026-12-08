<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * Too many requests (429).
 */
final class RateLimited extends SauException {}
