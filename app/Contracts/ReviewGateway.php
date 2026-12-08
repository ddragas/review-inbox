<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Domain\Data\AiDraft;
use App\Domain\Data\Location;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewPage;
use App\Domain\Data\ReviewQuery;
use App\Domain\Data\SiteConnection;
use App\Domain\Data\TokenIdentity;
use App\Domain\Enums\AiTone;
use App\Exceptions\Sau\SauException;

/**
 * The review platform (Shout About Us). Every method throws a SauException subclass on failure.
 */
interface ReviewGateway
{
    /**
     * @throws SauException
     */
    public function verifyToken(): TokenIdentity;

    /**
     * @return list<Location>
     *
     * @throws SauException
     */
    public function listLocations(): array;

    /**
     * The review sites of a location and whether replies can be posted to each.
     *
     * @return list<SiteConnection>
     *
     * @throws SauException
     */
    public function listSites(int $locationId): array;

    /**
     * @throws SauException
     */
    public function listReviews(ReviewQuery $query): ReviewPage;

    /**
     * @throws SauException
     */
    public function getReview(int $reviewId): Review;

    /**
     * Ask the platform's AI for a draft. Nothing is posted.
     *
     * @throws SauException
     */
    public function draftAiReply(int $locationId, int $reviewId, AiTone $tone = AiTone::Professional, ?string $instructions = null): AiDraft;

    /**
     * Queue a reply for posting on the review site. The platform returns no id and no status;
     * read the outcome with getReview().
     *
     * @throws SauException
     */
    public function postReply(int $reviewId, string $text, ?int $aiDraftId = null): void;

    /**
     * @throws SauException
     */
    public function deleteReply(int $replyId): void;
}
