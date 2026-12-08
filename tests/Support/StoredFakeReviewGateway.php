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
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\ReplyStatus;

/**
 * The review platform for browser tests. The browser talks to the web server, a different
 * process from the test, and every request is a new PHP process: so the fake keeps its state in
 * a file. Selected with SAU_GATEWAY in .env.dusk.local; never used outside browser tests.
 *
 * Like the sandbox, a reply containing TEST_FAIL is rejected by the site.
 */
final class StoredFakeReviewGateway implements ReviewGateway
{
    private FakeReviewGateway $fake;

    public function __construct()
    {
        $stored = is_file(self::path()) ? unserialize((string) file_get_contents(self::path())) : null;

        $this->fake = $stored instanceof FakeReviewGateway ? $stored : self::seed();
    }

    public static function path(): string
    {
        return storage_path('framework/testing/dusk-review-gateway.ser');
    }

    /**
     * Back to the starting reviews. Called by the browser test before each scenario.
     */
    public static function reset(): void
    {
        if (is_file(self::path())) {
            unlink(self::path());
        }
    }

    public function verifyToken(): TokenIdentity
    {
        return $this->fake->verifyToken();
    }

    public function listLocations(): array
    {
        return $this->fake->listLocations();
    }

    public function listSites(int $locationId): array
    {
        return $this->fake->listSites($locationId);
    }

    public function listReviews(ReviewQuery $query): ReviewPage
    {
        $page = $this->fake->listReviews($query);
        $search = mb_strtolower((string) $query->search);

        if ($search === '') {
            return $page;
        }

        $found = array_values(array_filter(
            $page->reviews,
            static fn (Review $review): bool => str_contains(mb_strtolower($review->reviewer.' '.$review->text), $search),
        ));

        return new ReviewPage($found, count($found), 1, $query->perPage, 1);
    }

    public function getReview(int $reviewId): Review
    {
        return $this->fake->getReview($reviewId);
    }

    public function draftAiReply(int $locationId, int $reviewId, AiTone $tone = AiTone::Professional, ?string $instructions = null): AiDraft
    {
        return $this->fake->draftAiReply($locationId, $reviewId, $tone, $instructions);
    }

    public function postReply(int $reviewId, string $text, ?int $aiDraftId = null): void
    {
        $this->fake->postReply($reviewId, $text, $aiDraftId);
        $review = $this->fake->getReview($reviewId);

        $this->fake->with(str_contains($text, 'TEST_FAIL')
            ? Reviews::make(id: $reviewId, reply: Reviews::reply(ReplyStatus::Failed, $text, failureReason: 'DoorDash rejected the reply. (Sandbox test value.)'))
            // DoorDash allows one reply: once posted, the review is closed for replies.
            : Reviews::make(id: $reviewId, canReply: false, blockReason: BlockReason::ReplyAlreadySent, reply: $review->reply));

        $this->store();
    }

    public function deleteReply(int $replyId): void
    {
        $this->fake->deleteReply($replyId);
        $this->store();
    }

    private static function seed(): FakeReviewGateway
    {
        $fake = (new FakeReviewGateway)->with(
            Reviews::make(id: 100),
            Reviews::blocked(BlockReason::ReplyWindowClosed, id: 101),
        );
        $fake->sites = [new SiteConnection(85, 'DoorDash', true, null, null)];
        $fake->repliesBecome = ReplyStatus::Posted;

        return $fake;
    }

    private function store(): void
    {
        if (! is_dir(dirname(self::path()))) {
            mkdir(dirname(self::path()), 0o775, true);
        }

        file_put_contents(self::path(), serialize($this->fake), LOCK_EX);
    }
}
