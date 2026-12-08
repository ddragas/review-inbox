<?php

declare(strict_types=1);

namespace App\Domain\Data;

use Carbon\CarbonImmutable;

final readonly class Review
{
    /**
     * @param  bool  $postingAvailable  false when the API says a reply cannot be sent for a reason
     *                                  outside the site's reply rules, e.g. the site is not connected
     * @param  string|null  $postingUnavailableReason  the API's own sentence explaining why
     */
    public function __construct(
        public int $id,
        public int $locationId,
        public ReviewSite $site,
        public string $reviewer,
        public int $rating,
        public string $text,
        public ?CarbonImmutable $reviewedAt,
        public ?string $url,
        public ReplyRules $rules,
        public bool $siteConnected,
        public bool $postingAvailable,
        public ?string $postingUnavailableReason,
        public ?Reply $reply,
    ) {}

    public function hasText(): bool
    {
        return trim($this->text) !== '';
    }

    /**
     * A reply will only go through when the site's rules, the connection and the API all allow it.
     */
    public function canBeAnswered(): bool
    {
        return $this->rules->canReply && $this->siteConnected && $this->postingAvailable;
    }
}
