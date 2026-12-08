<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read AuditEntry $resource
 */
final class AuditEntryResource extends JsonResource
{
    public function __construct(AuditEntry $entry)
    {
        parent::__construct($entry);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'event' => $entry->event->value,
            'by' => $entry->userName ?? ($entry->userId === null ? 'System' : 'Deleted user'),
            'from' => $entry->from?->value,
            'to' => $entry->to?->value,
            'body' => $entry->body,
            'detail' => $entry->detail,
            'at' => $entry->recordedAt?->toIso8601String(),
        ];
    }
}
