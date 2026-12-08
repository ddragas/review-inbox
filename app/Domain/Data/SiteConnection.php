<?php

declare(strict_types=1);

namespace App\Domain\Data;

/**
 * A review site at a location and whether replies can be posted to it.
 */
final readonly class SiteConnection
{
    /**
     * @param  string|null  $problem  the platform's sentence on what is wrong, when posting is not active
     * @param  string|null  $connectUrl  the page where the owner connects the site
     */
    public function __construct(
        public int $siteId,
        public string $name,
        public bool $postingActive,
        public ?string $problem,
        public ?string $connectUrl,
    ) {}
}
