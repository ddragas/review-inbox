<?php

declare(strict_types=1);

namespace App\Http\Requests\Inbox;

use App\Domain\Enums\AiTone;
use Illuminate\Validation\Rule;

final class GenerateAiDraftRequest extends InboxRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'tone' => ['nullable', Rule::enum(AiTone::class)],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function tone(): AiTone
    {
        return $this->enum('tone', AiTone::class) ?? AiTone::Professional;
    }

    public function instructions(): ?string
    {
        return $this->filled('instructions') ? $this->string('instructions')->toString() : null;
    }
}
