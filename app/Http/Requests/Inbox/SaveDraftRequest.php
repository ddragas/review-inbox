<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

final class SaveDraftRequest extends InboxRequest
{
    /**
     * The site's own length limit is checked when the reply is approved, so a text that is still
     * too long can be saved as work in progress. 5,000 is above every site's limit.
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
            'body.required' => 'The reply is empty. Write something before saving.',
        ];
    }

    public function body(): string
    {
        return $this->string('body')->toString();
    }
}
