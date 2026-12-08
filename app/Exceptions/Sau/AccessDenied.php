<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The key may not touch this review or location (403).
 */
final class AccessDenied extends SauException {}
