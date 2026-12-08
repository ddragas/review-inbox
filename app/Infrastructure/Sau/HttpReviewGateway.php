<?php

declare(strict_types=1);

namespace App\Infrastructure\Sau;

use App\Contracts\ReviewGateway;
use App\Domain\Data\AiDraft;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewPage;
use App\Domain\Data\ReviewQuery;
use App\Domain\Data\TokenIdentity;
use App\Domain\Enums\AiTone;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\Unauthenticated;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use SensitiveParameter;

/**
 * Shout About Us API v3 over HTTP. The only class in the application that makes HTTP calls.
 */
final readonly class HttpReviewGateway implements ReviewGateway
{
    private const string API_PATH = '/api/v3';

    private const int LOCATIONS_PER_PAGE = 100;

    private const int MAX_LOCATION_PAGES = 20;

    public function __construct(
        private Factory $http,
        private SauResponseMapper $responses,
        private SauErrorMapper $errors,
        private string $baseUrl,
        #[SensitiveParameter] private string $apiKey,
        private int $timeoutSeconds = 15,
    ) {}

    public function verifyToken(): TokenIdentity
    {
        return $this->responses->tokenIdentity(
            $this->send(SauOperation::VerifyToken, 'GET', '/verify-token'),
        );
    }

    public function listLocations(): array
    {
        $locations = [];
        $page = 1;

        do {
            $body = $this->send(SauOperation::ListLocations, 'GET', '/partner/store/list', [
                'limit' => self::LOCATIONS_PER_PAGE,
                'page' => $page,
            ]);

            foreach ($body->items('data') as $item) {
                $locations[] = $this->responses->location($item);
            }

            $lastPage = $body->child('meta')->int('last_page');
        } while (++$page <= min($lastPage, self::MAX_LOCATION_PAGES));

        return $locations;
    }

    public function listSites(int $locationId): array
    {
        $body = $this->send(SauOperation::ListSites, 'POST', '/store-review-site/list', ['store_id' => $locationId]);

        return array_map($this->responses->siteConnection(...), $body->items('data'));
    }

    public function listReviews(ReviewQuery $query): ReviewPage
    {
        // `limit` and `page` are always sent: with a date range and no limit the API returns
        // every review in one answer.
        $filters = array_filter([
            'store_id' => $query->locationId,
            'status' => $query->filter?->value,
            'review_site_id' => $query->siteId,
            'rating' => $query->ratings,
            'search' => $query->search,
            'sort_field' => 'review_date',
            'sort_by' => 'desc',
            'limit' => $query->perPage,
            'page' => $query->page,
        ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        return $this->responses->reviewPage(
            $this->send(SauOperation::ListReviews, 'POST', '/partner/report/review-response/feed', $filters),
        );
    }

    public function getReview(int $reviewId): Review
    {
        $body = $this->send(SauOperation::GetReview, 'GET', '/response/get/review', ['review_id' => $reviewId]);

        return $this->responses->review($body->child('data'));
    }

    public function draftAiReply(int $locationId, int $reviewId, AiTone $tone = AiTone::Professional, ?string $instructions = null): AiDraft
    {
        $request = ['store_id' => $locationId, 'review_id' => $reviewId, 'tone' => $tone->value];

        if ($instructions !== null && trim($instructions) !== '') {
            $request['owner_instructions'] = $instructions;
        }

        return $this->responses->aiDraft(
            $this->send(SauOperation::DraftAiReply, 'POST', '/account/generate-ai-response', $request),
        );
    }

    public function postReply(int $reviewId, string $text, ?int $aiDraftId = null): void
    {
        $request = ['review_id' => $reviewId, 'response' => $text];

        if ($aiDraftId !== null) {
            $request['ai_response_id'] = $aiDraftId;
        }

        $this->send(SauOperation::PostReply, 'POST', '/response/save', $request);
    }

    public function deleteReply(int $replyId): void
    {
        // The API removes a reply with a GET; there is no DELETE or POST for it.
        $this->send(SauOperation::DeleteReply, 'GET', '/response/delete', ['response_id' => $replyId]);
    }

    /**
     * @param  array<string, mixed>  $data  query string for GET, JSON body for POST
     */
    private function send(SauOperation $operation, string $method, string $path, array $data = []): Payload
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new Unauthenticated('The review platform is not configured: SAU_BASE_URL or SAU_API_KEY is empty.');
        }

        try {
            $response = $this->http
                ->baseUrl(rtrim($this->baseUrl, '/').self::API_PATH)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->withUserAgent('ReviewInbox/1.0')
                ->connectTimeout(5)
                ->timeout($this->timeoutSeconds)
                ->send($method, $path, $method === 'GET' ? ['query' => $data] : ['json' => $data]);
        } catch (ConnectionException) {
            // The original message is dropped on purpose: nothing from the request may leak into logs.
            throw new GatewayUnavailable('The review platform could not be reached. Try again in a moment.');
        }

        $body = $response->json();

        if ($response->failed()) {
            throw $this->errors->map($response->status(), is_array($body) ? $body : null, $operation);
        }

        return Payload::from($body);
    }
}
