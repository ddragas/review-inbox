<?php

declare(strict_types=1);

namespace App\Exceptions\Sau;

/**
 * The plan's allowance for replies or AI drafts is used up (402, or 403 on AI drafts).
 */
final class QuotaExceeded extends SauException {}
