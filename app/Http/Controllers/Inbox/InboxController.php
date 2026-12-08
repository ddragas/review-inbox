<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inbox;

use App\Domain\Data\SiteConnection;
use App\Domain\Enums\AiTone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\ListReviewsRequest;
use App\Http\Resources\ReviewPageResource;
use App\Http\Resources\ReviewResource;
use App\Http\Resources\SiteConnectionResource;
use App\Services\ReviewInboxService;
use Inertia\Inertia;
use Inertia\Response;

final class InboxController extends Controller
{
    public function __construct(private readonly ReviewInboxService $inbox) {}

    public function index(ListReviewsRequest $request): Response
    {
        return $this->render($request, null);
    }

    public function show(ListReviewsRequest $request, int $review): Response
    {
        return $this->render($request, $review);
    }

    /**
     * Each part of the page is its own lazy prop with its own resource. A partial reload (search,
     * filters, polling) asks for the parts it needs and the others are not computed at all:
     * searching the list does not fetch the opened review or the site connections again.
     */
    private function render(ListReviewsRequest $request, ?int $reviewId): Response
    {
        return Inertia::render('inbox/Index', [
            'reviews' => fn (): array => (new ReviewPageResource($this->inbox->list($request->filter())))->toArray($request),
            'sites' => fn (): array => array_map(
                static fn (SiteConnection $site): array => (new SiteConnectionResource($site))->toArray($request),
                $this->inbox->sites(),
            ),
            'selected' => fn (): ?array => $reviewId === null
                ? null
                : (new ReviewResource($this->inbox->show($reviewId)))->toArray($request),
            'filters' => $request->safe()->except('page'),
            'tones' => array_column(AiTone::cases(), 'value'),
        ]);
    }
}
