<?php

declare(strict_types=1);

namespace App\Infrastructure\Sau;

use App\Domain\Enums\BlockReason;
use App\Domain\Enums\ReplyFault;
use App\Exceptions\Sau\AccessDenied;
use App\Exceptions\Sau\DeleteNotAllowed;
use App\Exceptions\Sau\DuplicateReply;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\QuotaExceeded;
use App\Exceptions\Sau\RateLimited;
use App\Exceptions\Sau\ReplyBlocked;
use App\Exceptions\Sau\ReplyNeedsChanges;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\ReviewHasNoText;
use App\Exceptions\Sau\SauException;
use App\Exceptions\Sau\SiteNotConnected;
use App\Exceptions\Sau\Unauthenticated;

/**
 * Turns a failed API answer into a typed exception.
 *
 * The API's `errors` value is a map on 422, a plain string on 400 and 403, a list on 500 and
 * absent on 402, so it is read defensively and the HTTP status decides first.
 */
final class SauErrorMapper
{
    /**
     * @param  array<array-key, mixed>|null  $body  decoded JSON, or null when the body was not JSON
     */
    public function map(int $status, ?array $body, SauOperation $operation): SauException
    {
        $message = $this->message($status, $body);

        return match (true) {
            $status === 401 => new Unauthenticated($message, $status),
            $status === 402 => new QuotaExceeded($message, $status),
            $status === 403 => $operation === SauOperation::DraftAiReply
                ? new QuotaExceeded($message, $status)
                : new AccessDenied($message, $status),
            $status === 429 => new RateLimited($message, $status),
            $status === 400 && $operation === SauOperation::PostReply => new DuplicateReply($message, $status),
            $status === 422 => $this->unprocessable($message, $body ?? [], $operation),
            $status >= 500 || $body === null => new GatewayUnavailable($message, $status),
            default => RequestRejected::withFields($message, $status, $this->fieldErrors($body)),
        };
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private function unprocessable(string $message, array $body, SauOperation $operation): SauException
    {
        $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
        $rule = is_array($errors['reply_rule'] ?? null) ? ($errors['reply_rule']['code'] ?? null) : null;

        if (is_string($rule)) {
            $fault = ReplyFault::tryFrom($rule);
            $block = BlockReason::tryFrom($rule);

            return match (true) {
                $fault !== null => ReplyNeedsChanges::because($fault, $message, 422),
                $block !== null => ReplyBlocked::because($block, $message, 422),
                $rule === 'delete_not_allowed' => new DeleteNotAllowed($message, 422),
                default => RequestRejected::withFields($message, 422, $this->fieldErrors($body)),
            };
        }

        if (isset($errors['connection']) || isset($errors['posting'])) {
            return new SiteNotConnected($message, 422);
        }

        // No error code for this case: the live answer reports it on the review_id field, the
        // specification with an empty list. The sentence is the only thing both have in common.
        if ($operation === SauOperation::DraftAiReply && str_contains(strtolower($message), 'no text')) {
            return new ReviewHasNoText($message, 422);
        }

        return RequestRejected::withFields($message, 422, $this->fieldErrors($body));
    }

    /**
     * @param  array<array-key, mixed>|null  $body
     */
    private function message(int $status, ?array $body): string
    {
        $message = $body['message'] ?? null;

        return is_string($message) && $message !== ''
            ? $message
            : "The review platform answered with HTTP {$status}.";
    }

    /**
     * @param  array<array-key, mixed>  $body
     * @return array<string, list<string>>
     */
    private function fieldErrors(array $body): array
    {
        $fields = [];

        foreach (is_array($body['errors'] ?? null) ? $body['errors'] : [] as $field => $messages) {
            if (is_string($field) && is_array($messages)) {
                $fields[$field] = array_values(array_filter($messages, is_string(...)));
            }
        }

        return $fields;
    }
}
