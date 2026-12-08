<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

use Illuminate\Foundation\Http\FormRequest;

abstract class InboxRequest extends FormRequest
{
    /**
     * The signed-in person. The inbox routes sit behind the auth middleware.
     */
    public function userId(): int
    {
        $id = $this->user()?->getAuthIdentifier();

        abort_unless(is_int($id), 403);

        return $id;
    }
}
