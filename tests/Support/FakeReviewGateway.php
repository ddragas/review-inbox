<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\ReviewGateway;
use App\Domain\Data\AiDraft;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewPage;
use App\Domain\Data\ReviewQuery;
use App\Domain\Data\SiteConnection;
use App\Domain\Data\TokenIdentity;
use App\Domain\Enums\AiTone;
use App\Domain\Enums\ReplyStatus;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SauException;

/**
 * A review platform in memory. Holds reviews, records what was posted and fails on demand.
 */
final class FakeReviewGateway implements ReviewGateway
{
    /** @var array<int, Review> */
    public array $reviews = [];

    /** @var list<array{reviewId: int, text: string, aiDraftId: int|null}> */
    public array $posted = [];

    /** @var list<array{reviewId: int, tone: AiTone, instructions: string|null}> */
    public array $aiRequests = [];

    public string $aiText = 'Thank you for your feedback. We will do better.';

    public int $getReviewCalls = 0;

    public int $listSitesCalls = 0;

    /** @var list<SiteConnection> */
    public array $sites = [];

    /** @var list<ReviewQuery> */
    public array $queries = [];

    /** When set, a posted reply shows up on the review with this status, as the platform would. */
    public ?ReplyStatus $repliesBecome = null;

    /** @var array<string, SauException> */
    private array $failures = [];

    /** @var list<int> ids of the replies that were deleted */
    public array $deleted = [];

    public function with(Review ...$reviews): self
    {
        foreach ($reviews as $review) {
            $this->reviews[$review->id] = $review;
        }

        return $this;
    }

    /**
     * Make the next and every later call of a method throw.
     */
    public function failOn(string $method, SauException $exception): self
    {
        $this->failures[$method] = $exception;

        return $this;
    }

    public function recover(string $method): self
    {
        unset($this->failures[$method]);

        return $this;
    }

    public function verifyToken(): TokenIdentity
    {
        $this->maybeFail(__FUNCTION__);

        return new TokenIdentity(1, 'Owner', 1, 'Test', 1);
    }

    public function listLocations(): array
    {
        $this->maybeFail(__FUNCTION__);

        return [];
    }

    public function listSites(int $locationId): array
    {
        $this->listSitesCalls++;
        $this->maybeFail(__FUNCTION__);

        return $this->sites;
    }

    public function listReviews(ReviewQuery $query): ReviewPage
    {
        $this->maybeFail(__FUNCTION__);
        $this->queries[] = $query;
        $all = array_values($this->reviews);
        $reviews = array_slice($all, ($query->page - 1) * $query->perPage, $query->perPage);

        return new ReviewPage($reviews, count($all), $query->page, $query->perPage, max(1, (int) ceil(count($all) / $query->perPage)));
    }

    public function getReview(int $reviewId): Review
    {
        $this->getReviewCalls++;
        $this->maybeFail(__FUNCTION__);

        return $this->reviews[$reviewId] ?? throw new RequestRejected('The selected review id is invalid.', 422);
    }

    public function draftAiReply(int $locationId, int $reviewId, AiTone $tone = AiTone::Professional, ?string $instructions = null): AiDraft
    {
        $this->maybeFail(__FUNCTION__);
        $this->aiRequests[] = ['reviewId' => $reviewId, 'tone' => $tone, 'instructions' => $instructions];

        return new AiDraft(7000 + count($this->aiRequests), $this->aiText, 49, false);
    }

    public function postReply(int $reviewId, string $text, ?int $aiDraftId = null): void
    {
        $this->maybeFail(__FUNCTION__);
        $this->posted[] = ['reviewId' => $reviewId, 'text' => $text, 'aiDraftId' => $aiDraftId];

        if ($this->repliesBecome !== null && isset($this->reviews[$reviewId])) {
            $review = $this->reviews[$reviewId];
            $this->reviews[$reviewId] = new Review(...[...get_object_vars($review), 'reply' => Reviews::reply(
                $this->repliesBecome,
                $text,
                failureReason: $this->repliesBecome === ReplyStatus::Failed ? 'Google rejected the reply. (Sandbox test value.)' : null,
            )]);
        }
    }

    public function deleteReply(int $replyId): void
    {
        $this->maybeFail(__FUNCTION__);
        $this->deleted[] = $replyId;
    }

    private function maybeFail(string $method): void
    {
        if (isset($this->failures[$method])) {
            throw $this->failures[$method];
        }
    }
}
