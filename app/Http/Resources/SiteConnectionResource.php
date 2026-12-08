<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Data\SiteConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read SiteConnection $resource
 */
final class SiteConnectionResource extends JsonResource
{
    public function __construct(SiteConnection $site)
    {
        parent::__construct($site);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->siteId,
            'name' => $this->resource->name,
            'posting_active' => $this->resource->postingActive,
            'problem' => $this->resource->problem,
            'connect_url' => SafeValue::webUrl($this->resource->connectUrl),
        ];
    }
}
