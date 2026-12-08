<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

use App\Domain\Data\InboxFilter;
use App\Domain\Enums\ReviewFilter;
use Illuminate\Validation\Rule;

final class ListReviewsRequest extends InboxRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'state' => ['nullable', Rule::enum(ReviewFilter::class)],
            'site' => ['nullable', 'integer', 'min:1'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'search' => ['nullable', 'string', 'max:255'],
            'answerable' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function filter(): InboxFilter
    {
        return new InboxFilter(
            state: $this->enum('state', ReviewFilter::class),
            siteId: $this->filled('site') ? $this->integer('site') : null,
            rating: $this->filled('rating') ? $this->integer('rating') : null,
            search: $this->filled('search') ? $this->string('search')->toString() : null,
            onlyAnswerable: $this->boolean('answerable'),
            page: max(1, $this->integer('page', 1)),
        );
    }
}
