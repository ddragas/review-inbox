<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The platform could not be reached or answered with something unusable: 5xx, timeout, non-JSON body.
 */
final class GatewayUnavailable extends SauException {}
