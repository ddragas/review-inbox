<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Data\Reply;
use App\Domain\Data\ReplyRules;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewSite;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\ReplyStatus;
use Carbon\CarbonImmutable;

/**
 * Builds reviews for tests. Defaults: a DoorDash review that can be answered, 280 characters, 7 days.
 */
final class Reviews
{
    public static function make(
        int $id = 100,
        string $site = 'DoorDash',
        int $minLength = 0,
        int $maxLength = 280,
        ?int $windowDays = 7,
        bool $canReply = true,
        ?BlockReason $blockReason = null,
        bool $siteConnected = true,
        bool $postingAvailable = true,
        ?string $postingUnavailableReason = null,
        ?Reply $reply = null,
        string $text = 'The order was cold and late.',
    ): Review {
        return new Review(
            id: $id,
            locationId: 985007,
            site: new ReviewSite(85, $site, strtolower(str_replace(' ', '', $site)), '#FF3008'),
            reviewer: 'Paige F.',
            rating: 2,
            text: $text,
            reviewedAt: CarbonImmutable::parse('2026-12-07T09:30:42Z'),
            url: null,
            rules: new ReplyRules($minLength, $maxLength, min(400, $maxLength), $windowDays, $canReply, true, $blockReason),
            siteConnected: $siteConnected,
            postingAvailable: $postingAvailable,
            postingUnavailableReason: $postingUnavailableReason,
            reply: $reply,
        );
    }

    public static function blocked(BlockReason $reason, int $id = 100, string $site = 'DoorDash'): Review
    {
        return self::make(id: $id, site: $site, canReply: false, blockReason: $reason);
    }

    public static function reply(ReplyStatus $status, string $text, int $id = 8800038, ?string $failureReason = null, ?string $rawStatus = null): Reply
    {
        return new Reply($id, $status, $rawStatus ?? match ($status) {
            ReplyStatus::Pending => 'pending',
            ReplyStatus::Posted => 'complete',
            ReplyStatus::Failed => 'error',
        }, $text, CarbonImmutable::parse('2026-12-08T09:35:47Z'), $failureReason);
    }
}
