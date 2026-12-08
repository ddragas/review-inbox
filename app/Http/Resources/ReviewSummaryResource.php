<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\InboxItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A review as one row of the list: only what the row shows. The full text, the reply rules, the
 * draft and the history travel with the opened review (ReviewResource), not with every row.
 *
 * @property-read InboxItem $resource
 */
final class ReviewSummaryResource extends JsonResource
{
    public const int EXCERPT_LENGTH = 160;

    public function __construct(InboxItem $item)
    {
        parent::__construct($item);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $review = $this->resource->review;
        $verdict = $this->resource->canReply;

        return [
            'id' => $review->id,
            'site' => [
                'name' => $review->site->name,
                'slug' => $review->site->slug,
                'color' => SafeValue::hexColor($review->site->color),
            ],
            'reviewer' => $review->reviewer,
            'rating' => $review->rating,
            'excerpt' => Str::limit($review->text, self::EXCERPT_LENGTH),
            'reviewed_at' => $review->reviewedAt?->toIso8601String(),
            'state' => $this->resource->state(),
            'blocked_message' => $verdict->isAllowed() ? null : $verdict->message,
        ];
    }
}
