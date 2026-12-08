<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\InboxItem;
use App\Domain\Data\InboxPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One page of the review list.
 *
 * @property-read InboxPage $resource
 */
final class ReviewPageResource extends JsonResource
{
    public function __construct(InboxPage $page)
    {
        parent::__construct($page);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'items' => array_map(
                static fn (InboxItem $item): array => (new ReviewSummaryResource($item))->toArray($request),
                $this->resource->items,
            ),
            'total' => $this->resource->total,
            'page' => $this->resource->page,
            'per_page' => $this->resource->perPage,
            'last_page' => $this->resource->lastPage,
        ];
    }
}
