<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\ReviewGateway;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewQuery;
use App\Domain\Enums\ReviewFilter;
use App\Exceptions\Sau\SauException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

#[Signature('sau:smoke
    {--draft : Also ask the AI for a draft for the first review that can be answered (uses one AI draft)}
    {--post= : Review id to post a reply to (publishes on the review site)}
    {--text=Thank you for your feedback. : Reply text used with --post}
    {--delete= : Reply id to delete}')]
#[Description('Call the review platform with the configured key and show what comes back. Read-only unless an option is given.')]
final class SauSmokeCommand extends Command
{
    public function handle(ReviewGateway $gateway, Repository $config): int
    {
        try {
            $identity = $gateway->verifyToken();
            $this->info("Key accepted: {$identity->companyName} ({$identity->role}), {$identity->locationCount} locations.");

            $locations = $gateway->listLocations();
            $this->table(['Id', 'Location', 'Account'], array_map(
                static fn ($location): array => [$location->id, $location->name, $location->accountName],
                $locations,
            ));

            $locationId = $config->get('services.sau.store_id');

            if (! is_int($locationId)) {
                $this->warn('SAU_STORE_ID is not set; stopping after the location list.');

                return self::SUCCESS;
            }

            $all = $gateway->listReviews(new ReviewQuery($locationId, perPage: 100));
            $awaiting = $gateway->listReviews(new ReviewQuery($locationId, ReviewFilter::AwaitingResponse, perPage: 100));
            $answerable = array_values(array_filter($awaiting->reviews, static fn (Review $review): bool => $review->canBeAnswered()));
            $this->info("Location {$locationId}: {$all->total} reviews, {$awaiting->total} awaiting a reply, ".count($answerable).' of those can be answered.');

            $this->table(['Id', 'Site', 'Stars', 'Limit', 'Can reply', 'Blocked because'], array_map(
                static fn (Review $review): array => [
                    $review->id,
                    $review->site->name,
                    $review->rating,
                    $review->rules->maxLength,
                    $review->canBeAnswered() ? 'yes' : 'no',
                    $review->rules->blockReason->value ?? $review->postingUnavailableReason ?? '',
                ],
                array_slice($awaiting->reviews, 0, 8),
            ));

            $first = $answerable[0] ?? null;

            if ($first !== null) {
                $review = $gateway->getReview($first->id);
                $this->info("Review {$review->id} from {$review->reviewer} on {$review->site->name}: ".mb_strimwidth($review->text, 0, 70, '…'));

                if ($this->option('draft')) {
                    $draft = $gateway->draftAiReply($locationId, $review->id);
                    $this->info("AI draft {$draft->id} (".mb_strlen($draft->text)." characters): {$draft->text}");
                }
            }

            $post = $this->option('post');

            if (is_string($post) && $post !== '') {
                $text = $this->option('text');
                $gateway->postReply((int) $post, is_string($text) ? $text : '');
                $reply = $gateway->getReview((int) $post)->reply;
                $this->info('Reply queued. Reply id '.($reply->id ?? 'unknown').', status '.($reply->rawStatus ?? 'unknown').'.');
            }

            $delete = $this->option('delete');

            if (is_string($delete) && $delete !== '') {
                $gateway->deleteReply((int) $delete);
                $this->info("Reply {$delete} deleted.");
            }
        } catch (SauException $exception) {
            $this->error(class_basename($exception)." (HTTP {$exception->status}): {$exception->getMessage()}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
