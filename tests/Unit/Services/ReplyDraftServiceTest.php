<?php

declare(strict_types=1);

use App\Domain\Enums\AiTone;
use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\DraftStatus;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Drafts\DraftNotEditable;
use App\Exceptions\Drafts\ReplyRefused;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\QuotaExceeded;
use App\Exceptions\Sau\RateLimited;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\ReviewHasNoText;
use App\Services\ReplyDraftService;
use Tests\Support\FakeReviewGateway;
use Tests\Support\InMemoryAuditLogRepository;
use Tests\Support\InMemoryReplyDraftRepository;
use Tests\Support\Reviews;

beforeEach(function (): void {
    $this->gateway = (new FakeReviewGateway)->with(Reviews::make(id: 100));
    $this->drafts = new InMemoryReplyDraftRepository;
    $this->audit = new InMemoryAuditLogRepository;
    $this->service = new ReplyDraftService($this->gateway, $this->drafts, $this->audit, new ReplyPolicy, 985007);
});

describe('AI draft', function (): void {
    it('stores the AI text as a draft and sends nothing to the review site', function (): void {
        $draft = $this->service->generateWithAi(100, userId: 5, tone: AiTone::Apologetic, instructions: 'Mention Marco');

        expect($draft->status)->toBe(DraftStatus::Draft)
            ->and($draft->body)->toBe('Thank you for your feedback. We will do better.')
            ->and($draft->aiDraftId)->toBe(7001)
            ->and($draft->startedFromAi())->toBeTrue()
            ->and($draft->editedAfterAi())->toBeFalse()
            ->and($draft->siteName)->toBe('DoorDash')
            ->and($this->gateway->posted)->toBe([])
            ->and($this->gateway->aiRequests[0])->toBe(['reviewId' => 100, 'tone' => AiTone::Apologetic, 'instructions' => 'Mention Marco'])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::AiDrafted)
            ->and($this->audit->last()?->userId)->toBe(5);
    });

    it('replaces the text of an existing draft instead of creating a second one', function (): void {
        $first = $this->service->saveText(100, 5, 'My own words');
        $this->gateway->aiText = 'A fresh AI text.';

        $second = $this->service->generateWithAi(100, 5);

        expect($second->id)->toBe($first->id)
            ->and($second->body)->toBe('A fresh AI text.')
            ->and($second->editedAfterAi())->toBeFalse();
    });

    it('trims the AI text', function (): void {
        $this->gateway->aiText = "  Thank you.\n";

        expect($this->service->generateWithAi(100, 5)->body)->toBe('Thank you.');
    });

    it('keeps an AI text that is too long; approval will refuse it', function (): void {
        $this->gateway->aiText = str_repeat('a', 400);

        expect($this->service->generateWithAi(100, 5)->body)->toHaveLength(400);
    });

    it('refuses an empty AI answer and creates nothing', function (): void {
        $this->gateway->aiText = '   ';

        expect(fn () => $this->service->generateWithAi(100, 5))->toThrow(ReplyRefused::class, 'The AI returned an empty draft');
        expect($this->drafts->findByReview(100))->toBeNull();
    });

    it('passes on the AI failure and leaves an existing draft untouched', function (Throwable $failure): void {
        $existing = $this->service->saveText(100, 5, 'My own words');
        $this->gateway->failOn('draftAiReply', $failure);

        expect(fn () => $this->service->generateWithAi(100, 5))->toThrow($failure::class);
        expect($this->drafts->find($existing->id)?->body)->toBe('My own words')
            ->and($this->audit->entries)->toHaveCount(1);
    })->with([
        'review has no text' => [new ReviewHasNoText('This DoorDash review has no text.', 422)],
        'AI allowance used up' => [new QuotaExceeded('Limit reached for AI Responses.', 403)],
        'rate limit' => [new RateLimited('Too Many Attempts.', 429)],
        'AI provider down' => [new GatewayUnavailable('AI response provider is currently unreachable.', 504)],
    ]);

    it('lets a person write by hand after the AI failed', function (): void {
        $this->gateway->failOn('draftAiReply', new ReviewHasNoText('No text.', 422));
        expect(fn () => $this->service->generateWithAi(100, 5))->toThrow(ReviewHasNoText::class);

        expect($this->service->saveText(100, 5, 'Thank you for the stars!')->startedFromAi())->toBeFalse();
    });

    it('does not use an AI draft for a review that can no longer be answered', function (BlockReason $reason, PolicyViolation $violation): void {
        $this->gateway->with(Reviews::blocked($reason, id: 100));

        $refusal = null;
        try {
            $this->service->generateWithAi(100, 5);
        } catch (ReplyRefused $exception) {
            $refusal = $exception;
        }

        expect($refusal?->violation)->toBe($violation)
            ->and($this->gateway->aiRequests)->toBe([]);
    })->with([
        'window closed' => [BlockReason::ReplyWindowClosed, PolicyViolation::WindowClosed],
        'already sent' => [BlockReason::ReplyAlreadySent, PolicyViolation::AlreadySent],
        'rejected' => [BlockReason::ReplyRejected, PolicyViolation::Rejected],
    ]);

    it('does not use an AI draft when the site is not connected', function (): void {
        $this->gateway->with(Reviews::make(id: 100, siteConnected: false));

        expect(fn () => $this->service->generateWithAi(100, 5))->toThrow(ReplyRefused::class);
        expect($this->gateway->aiRequests)->toBe([]);
    });
});

describe('writing and editing', function (): void {
    it('creates a hand-written draft', function (): void {
        $draft = $this->service->saveText(100, 5, '  Sorry about that, Paige.  ');

        expect($draft->body)->toBe('Sorry about that, Paige.')
            ->and($draft->status)->toBe(DraftStatus::Draft)
            ->and($draft->startedFromAi())->toBeFalse()
            ->and($this->audit->last()?->event)->toBe(AuditEvent::ManuallyDrafted);
    });

    it('marks an AI draft as edited once a person changes it, and keeps the AI original', function (): void {
        $this->service->generateWithAi(100, 5);

        $draft = $this->service->saveText(100, 6, 'Thank you for your feedback, Paige. We will do better.');

        expect($draft->editedAfterAi())->toBeTrue()
            ->and($draft->aiDraftId)->toBe(7001)
            ->and($draft->aiBody)->toBe('Thank you for your feedback. We will do better.')
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Edited)
            ->and($this->audit->last()?->detail)->toBe('AI draft edited by a person')
            ->and($this->audit->last()?->userId)->toBe(6);
    });

    it('does not count saving the unchanged AI text as an edit', function (): void {
        $this->service->generateWithAi(100, 5);

        expect($this->service->saveText(100, 5, ' Thank you for your feedback. We will do better. ')->editedAfterAi())->toBeFalse();
    });

    it('refuses to save empty or whitespace-only text and keeps the old text', function (string $text): void {
        $this->service->saveText(100, 5, 'Keep me');

        expect(fn () => $this->service->saveText(100, 5, $text))->toThrow(ReplyRefused::class, 'The reply is empty');
        expect($this->drafts->findByReview(100)?->body)->toBe('Keep me');
    })->with(['', '   ', "\n\t"]);

    it('saves work in progress that still breaks a rule', function (string $text): void {
        expect($this->service->saveText(100, 5, $text)->status)->toBe(DraftStatus::Draft);
    })->with([
        'too long' => [str_repeat('a', 300)],
        'with a link' => ['See www.tacotown.com'],
    ]);

    it('turns a refused text back into a draft when it is edited, and clears the problem', function (DraftStatus $status): void {
        $draft = $this->service->saveText(100, 5, str_repeat('a', 300));
        $this->drafts->force($draft->id, $status);

        $edited = $this->service->saveText(100, 5, 'Shorter now.');

        expect($edited->status)->toBe(DraftStatus::Draft)
            ->and($edited->problemCode)->toBeNull()
            ->and($edited->body)->toBe('Shorter now.')
            ->and($this->audit->last()?->from)->toBe($status);
    })->with([DraftStatus::NeedsChanges, DraftStatus::Failed]);

    it('refuses to change a reply that is approved, on its way, posted or blocked', function (DraftStatus $status, string $message): void {
        $draft = $this->service->saveText(100, 5, 'Approved text');
        $this->drafts->force($draft->id, $status);

        expect(fn () => $this->service->saveText(100, 5, 'Sneaky change'))->toThrow(DraftNotEditable::class, $message);
        expect(fn () => $this->service->generateWithAi(100, 5))->toThrow(DraftNotEditable::class);
        expect($this->drafts->find($draft->id)?->body)->toBe('Approved text')
            ->and($this->gateway->aiRequests)->toBe([]);
    })->with([
        [DraftStatus::Approved, 'is being posted'],
        [DraftStatus::Posting, 'is being posted'],
        [DraftStatus::Posted, 'already posted'],
        [DraftStatus::Blocked, 'no longer accepts'],
    ]);

    it('refuses to start a draft for a review past its window', function (): void {
        $this->gateway->with(Reviews::blocked(BlockReason::ReplyWindowClosed, id: 100));

        expect(fn () => $this->service->saveText(100, 5, 'Thank you.'))->toThrow(ReplyRefused::class, '7 days');
        expect($this->drafts->findByReview(100))->toBeNull();
    });

    it('refuses to edit while another reply is being posted for the review', function (): void {
        $this->gateway->with(Reviews::make(id: 100, reply: Reviews::reply(ReplyStatus::Pending, 'On its way')));

        expect(fn () => $this->service->saveText(100, 5, 'Another'))->toThrow(ReplyRefused::class, 'being posted');
    });

    it('passes on an unknown review', function (): void {
        expect(fn () => $this->service->saveText(999, 5, 'Hello'))->toThrow(RequestRejected::class);
    });

    it('passes on a platform outage without creating anything', function (): void {
        $this->gateway->failOn('getReview', new GatewayUnavailable('down', 503));

        expect(fn () => $this->service->saveText(100, 5, 'Hello'))->toThrow(GatewayUnavailable::class);
        expect($this->drafts->findByReview(100))->toBeNull();
    });

    it('keeps one draft per review however often it is saved', function (): void {
        $first = $this->service->saveText(100, 5, 'One');
        $second = $this->service->saveText(100, 5, 'Two');

        expect($second->id)->toBe($first->id)
            ->and($this->drafts->findByReviews([100]))->toHaveCount(1);
    });
});

describe('preview', function (): void {
    it('measures a text against the rules without saving', function (): void {
        $verdict = $this->service->preview(100, str_repeat('a', 281));

        expect($verdict->violation)->toBe(PolicyViolation::TooLong)
            ->and($this->drafts->findByReview(100))->toBeNull();
    });
});
