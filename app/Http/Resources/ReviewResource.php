<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\InboxItem;
use App\Domain\Rules\ReplyPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One opened review with everything the reply panel needs. Review text is somebody else's input: it is sent as plain
 * text and rendered by Vue with escaping, never as HTML.
 *
 * @property-read InboxItem $resource
 */
final class ReviewResource extends JsonResource
{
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
        $draft = $this->resource->draft;
        $verdict = $this->resource->canReply;

        return [
            'id' => $review->id,
            'site' => [
                'id' => $review->site->id,
                'name' => $review->site->name,
                'slug' => $review->site->slug,
                'color' => SafeValue::hexColor($review->site->color),
            ],
            'reviewer' => $review->reviewer,
            'rating' => $review->rating,
            'text' => $review->text,
            'has_text' => $review->hasText(),
            'reviewed_at' => $review->reviewedAt?->toIso8601String(),
            'url' => SafeValue::webUrl($review->url),
            'rules' => [
                // The limits we enforce: the site's, tightened by our own 2 to 1000 characters.
                'min_length' => max($review->rules->minLength, ReplyPolicy::MIN_LENGTH),
                'max_length' => $verdict->maxLength,
                'reply_window_days' => $review->rules->replyWindowDays,
            ],
            'can_reply' => [
                'allowed' => $verdict->isAllowed(),
                'code' => $verdict->violation?->value,
                'final' => $verdict->violation?->isFinal() ?? false,
                'message' => $verdict->message,
            ],
            'platform_reply' => $review->reply === null ? null : [
                'status' => $review->reply->status->value,
                'text' => $review->reply->text,
                'replied_at' => $review->reply->repliedAt?->toIso8601String(),
                'failure_reason' => $review->reply->failureReason,
            ],
            'draft' => $draft === null ? null : (new ReplyDraftResource($draft))->toArray($request),
            'state' => $this->resource->state(),
            'history' => array_map(
                static fn ($entry): array => (new AuditEntryResource($entry))->toArray($request),
                $this->resource->history,
            ),
        ];
    }
}
