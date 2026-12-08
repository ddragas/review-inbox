<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

final class CheckStatusRequest extends InboxRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
