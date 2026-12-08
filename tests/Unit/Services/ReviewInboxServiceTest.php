<?php

declare(strict_types=1);

use App\Domain\Data\InboxFilter;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Sau\Unauthenticated;
use App\Services\ReplyDraftService;
use App\Services\ReviewInboxService;
use Tests\Support\FakeReviewGateway;
use Tests\Support\InMemoryAuditLogRepository;
use Tests\Support\InMemoryReplyDraftRepository;
use Tests\Support\Reviews;

beforeEach(function (): void {
    $this->gateway = (new FakeReviewGateway)->with(
        Reviews::make(id: 100),
        Reviews::blocked(BlockReason::ReplyWindowClosed, id: 101),
        Reviews::make(id: 102, site: 'Google', maxLength: 4096, windowDays: null),
    );
    $this->drafts = new InMemoryReplyDraftRepository;
    $this->audit = new InMemoryAuditLogRepository;
    $policy = new ReplyPolicy;
    $this->writer = new ReplyDraftService($this->gateway, $this->drafts, $this->audit, $policy, 985007);
    $this->service = new ReviewInboxService($this->gateway, $this->drafts, $this->audit, $policy, 985007);
});

it('lists reviews with our draft and whether each can be answered', function (): void {
    $this->writer->saveText(102, 5, 'Thank you!');

    $page = $this->service->list(new InboxFilter);

    expect($page->total)->toBe(3)
        ->and($page->items)->toHaveCount(3)
        ->and($page->items[0]->canReply->isAllowed())->toBeTrue()
        ->and($page->items[0]->draft)->toBeNull()
        ->and($page->items[1]->canReply->violation)->toBe(PolicyViolation::WindowClosed)
        ->and($page->items[1]->canReply->message)->toContain('7 days')
        ->and($page->items[2]->draft?->body)->toBe('Thank you!')
        ->and($page->items[2]->canReply->maxLength)->toBe(1000);
});

it('returns an empty page for a location without reviews', function (): void {
    $service = new ReviewInboxService(new FakeReviewGateway, $this->drafts, $this->audit, new ReplyPolicy, 985007);

    expect($service->list(new InboxFilter)->items)->toBe([]);
});

it('shows one review with its draft and its history', function (): void {
    $this->writer->generateWithAi(100, 5);
    $this->writer->saveText(100, 5, 'Edited.');
    $this->writer->saveText(102, 5, 'Other review.');

    $item = $this->service->show(100);

    expect($item->review->id)->toBe(100)
        ->and($item->draft?->body)->toBe('Edited.')
        ->and($item->history)->toHaveCount(2)
        ->and($item->canReply->isAllowed())->toBeTrue();
});

it('shows a blocked review with the reason and no draft', function (): void {
    $item = $this->service->show(101);

    expect($item->draft)->toBeNull()
        ->and($item->canReply->violation)->toBe(PolicyViolation::WindowClosed);
});

it('passes on a rejected key', function (): void {
    $this->gateway->failOn('listReviews', new Unauthenticated('Unauthenticated.', 401));

    expect(fn () => $this->service->list(new InboxFilter))->toThrow(Unauthenticated::class);
});
