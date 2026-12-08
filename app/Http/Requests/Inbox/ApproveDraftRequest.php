<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

final class ApproveDraftRequest extends InboxRequest
{
    /**
     * `body` is the text on the person's screen. Approval is refused when the saved text differs.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'The reply is empty. Write something before approving.',
        ];
    }

    public function textSeen(): string
    {
        return $this->string('body')->toString();
    }
}
