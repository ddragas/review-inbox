<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Data\PolicyVerdict;
use App\Domain\Data\Review;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Enums\ReplyStatus;

/**
 * Decides whether a reply may be sent, before anything reaches the review platform.
 *
 * The platform checks again and has the last word; this exists so a person gets the answer while
 * typing, and because the platform accepts things a review site should never receive (a reply of
 * spaces only is posted as an empty reply and uses up the one reply some sites allow).
 */
final readonly class ReplyPolicy
{
    /** Our own limits, on top of each site's: a reply has 2 to 1000 characters. */
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 1000;

    public function __construct(private LinkDetector $links = new LinkDetector) {}

    /**
     * The text as it will be sent: without leading and trailing whitespace.
     */
    public function normalize(string $text): string
    {
        return preg_replace('/^\s+|\s+$/u', '', $text) ?? trim($text);
    }

    /**
     * Length the way the platform counts it: UTF-16 units after trimming, the same number a
     * browser reports as `text.length`. An emoji counts as 2, "č" as 1.
     */
    public function length(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($this->normalize($text), 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * Can this review be answered at all, whatever the text?
     */
    public function forReview(Review $review): PolicyVerdict
    {
        $rules = $review->rules;
        $site = $review->site->name;
        $max = $this->maxLength($review);
        $refuse = static fn (PolicyViolation $violation, string $message): PolicyVerdict => PolicyVerdict::refused($violation, $message, 0, $max);

        if ($rules->blockReason !== null) {
            $violation = PolicyViolation::fromBlockReason($rules->blockReason);

            return $refuse($violation, match ($violation) {
                PolicyViolation::WindowClosed => $rules->replyWindowDays === null
                    ? "{$site} no longer accepts a reply to this review."
                    : "{$site} accepts replies for {$rules->replyWindowDays} days after the review. This review is older than that.",
                PolicyViolation::AlreadySent => "{$site} allows one reply per review, and this review already has one.",
                default => "{$site} refused a reply to this review.",
            });
        }

        if (! $rules->canReply) {
            return $refuse(PolicyViolation::PostingUnavailable, "{$site} does not accept a reply to this review right now.");
        }

        if (! $review->siteConnected) {
            return $refuse(PolicyViolation::SiteNotConnected, $review->postingUnavailableReason
                ?? "{$site} is not connected for posting at this location.");
        }

        if (! $review->postingAvailable) {
            return $refuse(PolicyViolation::PostingUnavailable, $review->postingUnavailableReason
                ?? "A reply cannot be posted to {$site} right now.");
        }

        if ($review->reply?->status === ReplyStatus::Pending) {
            return $refuse(PolicyViolation::ReplyInProgress, "A reply to this review is being posted to {$site} right now. Wait until it is done.");
        }

        return PolicyVerdict::allowed(0, $max);
    }

    /**
     * May exactly this text be sent as the reply to this review?
     */
    public function check(Review $review, string $text): PolicyVerdict
    {
        $forReview = $this->forReview($review);

        if (! $forReview->isAllowed()) {
            return $forReview;
        }

        $site = $review->site->name;
        $min = $this->minLength($review);
        $max = $this->maxLength($review);
        $normalized = $this->normalize($text);
        $length = $this->length($normalized);
        $refuse = static fn (PolicyViolation $violation, string $message): PolicyVerdict => PolicyVerdict::refused($violation, $message, $length, $max);

        if ($normalized === '') {
            return $refuse(PolicyViolation::EmptyText, 'The reply is empty. Write something before approving.');
        }

        if ($length < $min) {
            return $refuse(PolicyViolation::TooShort, $min > $review->rules->minLength
                ? "A reply needs at least {$min} characters. This reply has {$length}."
                : "{$site} needs at least {$min} characters. This reply has {$length}.");
        }

        if ($length > $max) {
            return $refuse(PolicyViolation::TooLong, $max < $review->rules->maxLength
                ? "A reply can have up to {$max} characters. This reply has {$length}."
                : "{$site} allows up to {$max} characters. This reply has {$length}.");
        }

        $link = $this->links->firstLink($normalized);

        if ($link !== null) {
            return $refuse(PolicyViolation::ContainsLink, "Replies can't include links. Remove \"{$link}\".");
        }

        if ($review->reply?->status === ReplyStatus::Posted && $this->sameText($review->reply->text, $normalized)) {
            return $refuse(PolicyViolation::SameAsCurrentReply, 'This is the same text as the reply already on the review. Change it before posting again.');
        }

        return PolicyVerdict::allowed($length, $max);
    }

    /**
     * The shortest reply we accept for this review: the site's minimum, and never under ours.
     */
    public function minLength(Review $review): int
    {
        return max($review->rules->minLength, self::MIN_LENGTH);
    }

    /**
     * The longest reply we accept for this review: the site's limit, and never over ours.
     */
    public function maxLength(Review $review): int
    {
        return min($review->rules->maxLength, self::MAX_LENGTH);
    }

    /**
     * The platform compares replies ignoring case and surrounding spaces.
     */
    public function sameText(string $first, string $second): bool
    {
        return mb_strtolower($this->normalize($first)) === mb_strtolower($this->normalize($second));
    }
}
