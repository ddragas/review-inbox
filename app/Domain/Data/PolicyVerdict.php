<?php

declare(strict_types=1);

namespace App\Domain\Data;

use App\Domain\Enums\PolicyViolation;

/**
 * The reply policy's answer for one review and one text.
 */
final readonly class PolicyVerdict
{
    /**
     * @param  string  $message  a sentence for the person, empty when allowed
     * @param  int  $length  how long the text is the way the review platform counts it
     */
    private function __construct(
        public ?PolicyViolation $violation,
        public string $message,
        public int $length,
        public int $maxLength,
    ) {}

    public static function allowed(int $length, int $maxLength): self
    {
        return new self(null, '', $length, $maxLength);
    }

    public static function refused(PolicyViolation $violation, string $message, int $length, int $maxLength): self
    {
        return new self($violation, $message, $length, $maxLength);
    }

    public function isAllowed(): bool
    {
        return $this->violation === null;
    }
}
