<?php

declare(strict_types=1);

namespace App\Infrastructure\Sau;

use App\Domain\Data\AiDraft;
use App\Domain\Data\Location;
use App\Domain\Data\Reply;
use App\Domain\Data\ReplyRules;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewPage;
use App\Domain\Data\ReviewSite;
use App\Domain\Data\SiteConnection;
use App\Domain\Data\TokenIdentity;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\ReplyStatus;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Turns the API's JSON into our DTOs. The only place that knows the API's field names.
 */
final class SauResponseMapper
{
    public function tokenIdentity(Payload $body): TokenIdentity
    {
        $user = $body->child('data')->child('user');
        $company = $body->child('data')->child('company');

        return new TokenIdentity(
            userId: $user->int('id'),
            role: $user->stringOrNull('role') ?? '',
            companyId: $company->int('id'),
            companyName: $company->stringOrNull('name') ?? '',
            locationCount: $user->intOrNull('total_location') ?? 0,
        );
    }

    /**
     * `name` in this list is the account's name; the location's own name is `store_name`.
     */
    public function location(Payload $item): Location
    {
        return new Location(
            id: $item->int('id'),
            name: $item->stringOrNull('store_name') ?? $item->string('name'),
            accountName: $item->stringOrNull('account_name') ?? '',
            address: $item->stringOrNull('full_address'),
            clientLocationId: $item->stringOrNull('client_location_id'),
        );
    }

    /**
     * The API describes the connection in five fields (`posting_status`, `connectionStatus`,
     * `is_connected`, `needs_connection`, `fix_sheet`); `posting_status` is the one that says
     * whether a reply will go out.
     */
    public function siteConnection(Payload $item): SiteConnection
    {
        $site = $item->child('review_site');
        $active = $item->stringOrNull('posting_status') === 'active';

        return new SiteConnection(
            siteId: $site->int('id'),
            name: $site->string('name'),
            postingActive: $active,
            problem: $active ? null : ($item->stringOrNull('error_reason') ?? $item->stringOrNull('error_title') ?? 'Replies cannot be posted to this site until the owner connects it.'),
            connectUrl: $item->stringOrNull('connect_page_url'),
        );
    }

    public function reviewPage(Payload $body): ReviewPage
    {
        $meta = $body->child('meta');

        return new ReviewPage(
            reviews: array_map($this->review(...), $body->items('data')),
            total: $meta->int('total'),
            page: $meta->int('current_page'),
            perPage: $meta->int('per_page'),
            lastPage: $meta->int('last_page'),
        );
    }

    public function review(Payload $item): Review
    {
        $review = $item->child('review');
        $site = $item->child('reviewsite');
        $capabilities = $item->childOrNull('response_capabilities');
        $connection = $item->childOrNull('store_reviewsite');

        return new Review(
            id: $item->int('id'),
            locationId: $item->child('store')->int('id'),
            site: new ReviewSite(
                id: $site->int('id'),
                name: $site->string('name'),
                slug: $item->stringOrNull('source_platform') ?? strtolower($site->string('name')),
                color: $site->stringOrNull('review_site_color'),
            ),
            reviewer: $review->stringOrNull('reviewer') ?? '',
            rating: $review->intOrNull('rating') ?? 0,
            text: $review->stringOrNull('message') ?? '',
            reviewedAt: $this->time($review->stringOrNull('review_date')),
            url: $item->stringOrNull('review_url'),
            rules: $this->replyRules($item->child('reply_rules')),
            siteConnected: $connection?->bool('is_connected') ?? false,
            postingAvailable: $capabilities?->bool('manual') ?? true,
            postingUnavailableReason: $capabilities?->stringOrNull('reason'),
            reply: $this->reply($item->childOrNull('response')),
        );
    }

    public function aiDraft(Payload $body): AiDraft
    {
        $draft = $body->child('data')->child('data');

        return new AiDraft(
            id: $draft->int('ai_review_response_id'),
            text: $draft->string('response_text'),
            remaining: $draft->intOrNull('remaining'),
            billedAsOverage: $draft->bool('overage'),
        );
    }

    private function replyRules(Payload $rules): ReplyRules
    {
        return new ReplyRules(
            minLength: $rules->int('min_length'),
            maxLength: $rules->int('max_length'),
            aiMaxLength: $rules->int('ai_max_length'),
            replyWindowDays: $rules->intOrNull('reply_window_days'),
            canReply: $rules->bool('can_reply'),
            canDelete: $rules->bool('can_delete'),
            blockReason: BlockReason::tryFrom($rules->stringOrNull('block_reason') ?? ''),
        );
    }

    private function reply(?Payload $response): ?Reply
    {
        if ($response === null) {
            return null;
        }

        $rawStatus = $response->string('status');
        $status = ReplyStatus::fromApi($rawStatus);

        return new Reply(
            id: $response->int('id'),
            status: $status,
            rawStatus: $rawStatus,
            text: $response->stringOrNull('public_contents') ?? '',
            repliedAt: $this->time($response->stringOrNull('response_date')),
            // `error_reason` is not in the specification; it is present only on failed replies.
            failureReason: $status === ReplyStatus::Failed
                ? ($response->stringOrNull('error_reason') ?? "The review site did not post the reply ({$rawStatus}).")
                : null,
        );
    }

    private function time(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
