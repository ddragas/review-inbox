<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\AuditLogRepository;
use App\Contracts\ReplyDraftRepository;
use App\Contracts\ReviewGateway;
use App\Domain\Data\InboxFilter;
use App\Domain\Data\InboxItem;
use App\Domain\Data\InboxPage;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewQuery;
use App\Domain\Data\SiteConnection;
use App\Domain\Enums\ReviewFilter;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SauException;

/**
 * What the inbox shows for its one location: reviews from the platform joined with our drafts.
 */
final readonly class ReviewInboxService
{
    /** The platform returns at most 100 reviews per call. */
    private const int PLATFORM_PAGE_SIZE = 100;

    /** Upper bound for the "can reply" filter, which has to read everything and filter here. */
    private const int MAX_PAGES_TO_SCAN = 5;

    public function __construct(
        private ReviewGateway $gateway,
        private ReplyDraftRepository $drafts,
        private AuditLogRepository $audit,
        private ReplyPolicy $policy,
        private int $locationId,
    ) {}

    /**
     * The review sites of the location and whether replies can be posted to each.
     *
     * @return list<SiteConnection>
     *
     * @throws SauException
     */
    public function sites(): array
    {
        return $this->gateway->listSites($this->locationId);
    }

    /**
     * @throws SauException
     */
    public function list(InboxFilter $filter): InboxPage
    {
        if ($filter->onlyAnswerable) {
            return $this->listAnswerable($filter);
        }

        $page = $this->gateway->listReviews($this->query($filter, $filter->state, $filter->page, $filter->perPage));

        return new InboxPage($this->items($page->reviews), $page->total, $page->page, $page->perPage, $page->lastPage);
    }

    /**
     * One review with its draft and the full history of what happened to the reply.
     *
     * @throws SauException
     */
    public function show(int $reviewId): InboxItem
    {
        $review = $this->gateway->getReview($reviewId);

        if ($review->locationId !== $this->locationId) {
            // The key reaches every location of the partner; this inbox is for one of them.
            throw new RequestRejected('This review does not belong to this location.', 404);
        }

        return new InboxItem(
            review: $review,
            draft: $this->drafts->findByReview($reviewId),
            canReply: $this->policy->forReview($review),
            history: $this->audit->forReview($reviewId),
        );
    }

    /**
     * The platform's "awaiting response" filter also returns reviews that can no longer be
     * answered, and it has no filter for "can be answered now". So we read the awaiting reviews,
     * keep the ones our policy allows and page the result ourselves.
     */
    private function listAnswerable(InboxFilter $filter): InboxPage
    {
        $answerable = [];
        $pageNumber = 1;

        do {
            $page = $this->gateway->listReviews($this->query($filter, ReviewFilter::AwaitingResponse, $pageNumber, self::PLATFORM_PAGE_SIZE));

            foreach ($page->reviews as $review) {
                if ($this->policy->forReview($review)->isAllowed()) {
                    $answerable[] = $review;
                }
            }
        } while (++$pageNumber <= min($page->lastPage, self::MAX_PAGES_TO_SCAN));

        $total = count($answerable);

        return new InboxPage(
            items: $this->items(array_slice($answerable, ($filter->page - 1) * $filter->perPage, $filter->perPage)),
            total: $total,
            page: $filter->page,
            perPage: $filter->perPage,
            lastPage: max(1, (int) ceil($total / $filter->perPage)),
        );
    }

    private function query(InboxFilter $filter, ?ReviewFilter $state, int $page, int $perPage): ReviewQuery
    {
        return new ReviewQuery(
            locationId: $this->locationId,
            filter: $state,
            siteId: $filter->siteId,
            ratings: $filter->rating === null ? [] : [$filter->rating],
            search: $filter->search,
            page: $page,
            perPage: $perPage,
        );
    }

    /**
     * @param  list<Review>  $reviews
     * @return list<InboxItem>
     */
    private function items(array $reviews): array
    {
        $drafts = $this->drafts->findByReviews(array_map(static fn (Review $review): int => $review->id, $reviews));

        return array_map(
            fn (Review $review): InboxItem => new InboxItem($review, $drafts[$review->id] ?? null, $this->policy->forReview($review)),
            $reviews,
        );
    }
}
