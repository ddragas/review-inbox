<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\AuditLogRepository;
use App\Contracts\ReplyDraftRepository;
use App\Contracts\ReplyPostingQueue;
use App\Infrastructure\Persistence\EloquentAuditLogRepository;
use App\Infrastructure\Persistence\EloquentReplyDraftRepository;
use App\Infrastructure\Queue\BusReplyPostingQueue;
use App\Services\ReplyApprovalService;
use App\Services\ReplyDraftService;
use App\Services\ReviewInboxService;
use Illuminate\Support\ServiceProvider;

final class RepositoryServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        ReplyDraftRepository::class => EloquentReplyDraftRepository::class,
        AuditLogRepository::class => EloquentAuditLogRepository::class,
        ReplyPostingQueue::class => BusReplyPostingQueue::class,
    ];

    public function register(): void
    {
        // The inbox is for one location, chosen in the environment.
        $this->app->when([ReviewInboxService::class, ReplyDraftService::class, ReplyApprovalService::class])
            ->needs('$locationId')
            ->give(fn (): int => (int) config('services.sau.store_id'));
    }
}
