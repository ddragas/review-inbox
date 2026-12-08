<?php

declare(strict_types=1);

use App\Domain\Data\ReplyDraft;
use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\DraftStatus;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Enums\ReplyFault;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Drafts\DraftNotApprovable;
use App\Exceptions\Drafts\DraftNotFound;
use App\Exceptions\Drafts\ReplyRefused;
use App\Exceptions\Sau\AccessDenied;
use App\Exceptions\Sau\DuplicateReply;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\QuotaExceeded;
use App\Exceptions\Sau\RateLimited;
use App\Exceptions\Sau\ReplyBlocked;
use App\Exceptions\Sau\ReplyNeedsChanges;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SiteNotConnected;
use App\Exceptions\Sau\Unauthenticated;
use App\Services\ReplyApprovalService;
use App\Services\ReplyDraftService;
use Carbon\CarbonImmutable;
use Tests\Support\FakeReviewGateway;
use Tests\Support\InMemoryAuditLogRepository;
use Tests\Support\InMemoryReplyDraftRepository;
use Tests\Support\RacingDraftRepository;
use Tests\Support\RecordingPostingQueue;
use Tests\Support\Reviews;

const REPLY = 'Sorry about that, Paige. We have changed how we seal soups.';

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-08 10:00:00');

    $this->gateway = (new FakeReviewGateway)->with(Reviews::make(id: 100));
    $this->drafts = new InMemoryReplyDraftRepository;
    $this->audit = new InMemoryAuditLogRepository;
    $this->queue = new RecordingPostingQueue;
    $policy = new ReplyPolicy;
    $this->writer = new ReplyDraftService($this->gateway, $this->drafts, $this->audit, $policy, 985007);
    $this->service = new ReplyApprovalService($this->gateway, $this->drafts, $this->audit, $policy, $this->queue, 985007);

    $this->draft = fn (string $text = REPLY): ReplyDraft => $this->writer->saveText(100, 5, $text);
    $this->approved = function (string $text = REPLY): ReplyDraft {
        $draft = ($this->draft)($text);

        return $this->service->approve($draft->id, 9);
    };
    $this->sent = function (string $text = REPLY): ReplyDraft {
        $draft = ($this->approved)($text);

        return $this->service->send($draft->id);
    };
    $this->platformShows = fn (ReplyStatus $status, string $text = REPLY, ?string $reason = null, ?string $raw = null) => $this->gateway->with(
        Reviews::make(id: 100, reply: Reviews::reply($status, $text, failureReason: $reason, rawStatus: $raw)),
    );
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('approve', function (): void {
    it('records who approved which text and when, and queues one send', function (): void {
        $draft = ($this->draft)();

        $approved = $this->service->approve($draft->id, userId: 9);

        expect($approved->status)->toBe(DraftStatus::Approved)
            ->and($approved->approvedBy)->toBe(9)
            ->and($approved->approvedAt?->toDateTimeString())->toBe('2026-12-08 10:00:00')
            ->and($this->queue->sends)->toBe([$draft->id])
            ->and($this->gateway->posted)->toBe([])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Approved)
            ->and($this->audit->last()?->userId)->toBe(9)
            ->and($this->audit->last()?->body)->toBe(REPLY)
            ->and($this->audit->last()?->detail)->toBe('written by hand');
    });

    it('notes in the audit trail whether the approved text is the AI\'s or was edited', function (bool $edit, string $detail): void {
        $draft = $this->writer->generateWithAi(100, 5);

        if ($edit) {
            $draft = $this->writer->saveText(100, 5, 'Edited by a person.');
        }

        $this->service->approve($draft->id, 9);

        expect($this->audit->last()?->detail)->toBe($detail);
    })->with([[false, 'AI draft, unchanged'], [true, 'AI draft, edited']]);

    it('does nothing the second time: double approval sends once', function (): void {
        $draft = ($this->draft)();

        $first = $this->service->approve($draft->id, 9);
        $second = $this->service->approve($draft->id, 9);
        $third = $this->service->approve($draft->id, 12);

        expect($second)->toEqual($first)
            ->and($third->approvedBy)->toBe(9)
            ->and($this->queue->sends)->toHaveCount(1)
            ->and(array_count_values(array_map(fn ($event) => $event->value, $this->audit->events()))['approved'])->toBe(1);
    });

    it('sends nothing when another request approved between our read and our write', function (): void {
        $draft = ($this->draft)();
        $racing = new class($this->drafts) extends RacingDraftRepository {};
        $service = new ReplyApprovalService($this->gateway, $racing, $this->audit, new ReplyPolicy, $this->queue, 985007);

        $result = $service->approve($draft->id, 9);

        expect($result->status)->toBe(DraftStatus::Approved)
            ->and($result->approvedBy)->toBe(77)
            ->and($this->queue->sends)->toBe([]);
    });

    it('does nothing when approved again while posting or after it is posted', function (DraftStatus $status): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, $status);

        expect($this->service->approve($draft->id, 9)->status)->toBe($status)
            ->and($this->queue->sends)->toBe([])
            ->and($this->gateway->getReviewCalls)->toBe(1);
    })->with([DraftStatus::Posting, DraftStatus::Posted]);

    it('retries a failed reply with the same text when it is approved again', function (): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, DraftStatus::Failed);

        $result = $this->service->approve($draft->id, 9);

        expect($result->status)->toBe(DraftStatus::Approved)
            ->and($result->problemMessage)->toBeNull()
            ->and($this->queue->sends)->toBe([$draft->id])
            ->and($this->audit->events())->toContain(AuditEvent::RetryRequested);
    });

    it('removes the failed reply on the platform before retrying the same text', function (): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, DraftStatus::Failed);
        ($this->platformShows)(ReplyStatus::Failed, REPLY, 'Google rejected the reply.');

        $this->service->approve($draft->id, 9);

        expect($this->gateway->deleted)->toHaveCount(1)
            ->and($this->queue->sends)->toBe([$draft->id]);
    });

    it('leaves a failed reply with another text alone when retrying', function (): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, DraftStatus::Failed);
        ($this->platformShows)(ReplyStatus::Failed, 'Some older text.', 'Google rejected the reply.');

        $this->service->approve($draft->id, 9);

        expect($this->gateway->deleted)->toBe([]);
    });

    it('does not retry a failed reply when the review got a reply in the meantime', function (): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, DraftStatus::Failed);
        $this->gateway->with(Reviews::blocked(BlockReason::ReplyAlreadySent, id: 100));

        expect($this->service->approve($draft->id, 9)->status)->toBe(DraftStatus::Blocked)
            ->and($this->queue->sends)->toBe([]);
    });

    it('refuses to approve a text the site refused until it is edited', function (DraftStatus $status, string $message): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, $status);

        expect(fn () => $this->service->approve($draft->id, 9))->toThrow(DraftNotApprovable::class, $message);
        expect($this->queue->sends)->toBe([]);
    })->with([
        [DraftStatus::NeedsChanges, 'Edit it before approving again'],
        [DraftStatus::Blocked, 'no longer accepts a reply'],
    ]);

    it('refuses when the text on the screen is not the saved text', function (): void {
        $draft = ($this->draft)();
        $this->writer->saveText(100, 6, 'Somebody else changed it.');

        expect(fn () => $this->service->approve($draft->id, 9, textSeen: REPLY))->toThrow(DraftNotApprovable::class, 'changed after you opened it');
        expect($this->queue->sends)->toBe([]);
    });

    it('accepts the text on the screen when it differs only by surrounding spaces', function (): void {
        $draft = ($this->draft)();

        expect($this->service->approve($draft->id, 9, textSeen: '  '.REPLY."\n")->status)->toBe(DraftStatus::Approved);
    });

    it('refuses an unknown draft', function (): void {
        expect(fn () => $this->service->approve(404, 9))->toThrow(DraftNotFound::class);
    });

    it('refuses text that breaks a rule and leaves it a draft', function (string $text, PolicyViolation $violation): void {
        $draft = ($this->draft)($text);

        $refusal = null;
        try {
            $this->service->approve($draft->id, 9);
        } catch (ReplyRefused $exception) {
            $refusal = $exception;
        }

        expect($refusal?->violation)->toBe($violation)
            ->and($this->drafts->find($draft->id)?->status)->toBe(DraftStatus::Draft)
            ->and($this->queue->sends)->toBe([]);
    })->with([
        'too long' => [str_repeat('a', 281), PolicyViolation::TooLong],
        'too long because of an emoji' => [str_repeat('a', 279).'😀', PolicyViolation::TooLong],
        'link' => ['See www.tacotown.com for a refund', PolicyViolation::ContainsLink],
    ]);

    it('checks the rules as they are at approval time, not when the draft was written', function (BlockReason $reason, PolicyViolation $violation): void {
        $draft = ($this->draft)();
        $this->gateway->with(Reviews::blocked($reason, id: 100));

        $result = $this->service->approve($draft->id, 9);

        expect($result->status)->toBe(DraftStatus::Blocked)
            ->and($result->problemCode)->toBe($violation->value)
            ->and($result->problemMessage)->not->toBeEmpty()
            ->and($result->approvedBy)->toBeNull()
            ->and($this->queue->sends)->toBe([])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Blocked)
            ->and($this->audit->last()?->userId)->toBe(9);
    })->with([
        'the window closed in the meantime' => [BlockReason::ReplyWindowClosed, PolicyViolation::WindowClosed],
        'someone replied on the site in the meantime' => [BlockReason::ReplyAlreadySent, PolicyViolation::AlreadySent],
        'the site rejected a reply in the meantime' => [BlockReason::ReplyRejected, PolicyViolation::Rejected],
    ]);

    it('refuses while another reply is being posted on the platform, and stays a draft', function (): void {
        $draft = ($this->draft)();
        ($this->platformShows)(ReplyStatus::Pending, 'Posted from somewhere else');

        expect(fn () => $this->service->approve($draft->id, 9))->toThrow(ReplyRefused::class, 'being posted');
        expect($this->drafts->find($draft->id)?->status)->toBe(DraftStatus::Draft);
    });

    it('refuses the same text as the reply already on the review', function (): void {
        $draft = ($this->draft)();
        $this->gateway->with(Reviews::make(id: 100, site: 'Google', reply: Reviews::reply(ReplyStatus::Posted, strtoupper(REPLY))));

        expect(fn () => $this->service->approve($draft->id, 9))->toThrow(ReplyRefused::class, 'same text');
    });

    it('refuses when the site lost its connection, and stays a draft', function (): void {
        $draft = ($this->draft)();
        $this->gateway->with(Reviews::make(id: 100, siteConnected: false));

        expect(fn () => $this->service->approve($draft->id, 9))->toThrow(ReplyRefused::class, 'not connected');
        expect($this->drafts->find($draft->id)?->status)->toBe(DraftStatus::Draft);
    });

    it('approves nothing when the platform cannot be asked', function (Throwable $failure): void {
        $draft = ($this->draft)();
        $this->gateway->failOn('getReview', $failure);

        expect(fn () => $this->service->approve($draft->id, 9))->toThrow($failure::class);
        expect($this->drafts->find($draft->id)?->status)->toBe(DraftStatus::Draft)
            ->and($this->queue->sends)->toBe([]);
    })->with([
        'outage' => [new GatewayUnavailable('down', 503)],
        'key revoked' => [new Unauthenticated('Unauthenticated.', 401)],
        'review deleted' => [new RequestRejected('The selected review id is invalid.', 422)],
    ]);
});

describe('send', function (): void {
    it('sends the approved text once, with the AI draft it came from, and schedules a status check', function (): void {
        $draft = $this->writer->generateWithAi(100, 5);
        $this->service->approve($draft->id, 9);

        $sent = $this->service->send($draft->id);

        expect($sent->status)->toBe(DraftStatus::Posting)
            ->and($this->gateway->posted)->toBe([['reviewId' => 100, 'text' => 'Thank you for your feedback. We will do better.', 'aiDraftId' => 7001]])
            ->and($this->queue->statusChecks)->toBe([$draft->id])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::SentToPlatform);
    });

    it('never sends a draft that was not approved', function (DraftStatus $status): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, $status);

        expect($this->service->send($draft->id)->status)->toBe($status)
            ->and($this->gateway->posted)->toBe([]);
    })->with([DraftStatus::Draft, DraftStatus::NeedsChanges, DraftStatus::Failed, DraftStatus::Blocked]);

    it('sends once when the job runs twice', function (): void {
        $draft = ($this->approved)();

        $this->service->send($draft->id);
        $this->service->send($draft->id);

        expect($this->gateway->posted)->toHaveCount(1)
            ->and($this->queue->statusChecks)->toHaveCount(1);
    });

    it('does not send again after the reply is posted', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Posted);
        $this->service->checkStatus($draft->id);

        $this->service->send($draft->id);

        expect($this->gateway->posted)->toHaveCount(1);
    });

    it('hands text back for editing when the site\'s rule refuses it', function (ReplyFault $fault): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', ReplyNeedsChanges::because($fault, 'Refused by the site.', 422));

        $result = $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::NeedsChanges)
            ->and($result->problemCode)->toBe($fault->value)
            ->and($result->problemMessage)->toBe('Refused by the site.')
            ->and($this->queue->statusChecks)->toBe([])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::NeedsChanges);
    })->with(ReplyFault::cases());

    it('hands text back for editing when it equals the reply already there', function (): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', new DuplicateReply('Your response is the same as the current reply.', 400));

        $result = $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::NeedsChanges)
            ->and($result->problemCode)->toBe('same_as_current_reply');
    });

    it('blocks the draft for good when the site no longer accepts a reply', function (BlockReason $reason): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', ReplyBlocked::because($reason, 'The site said no.', 422));

        $result = $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::Blocked)
            ->and($result->status->isFinal())->toBeTrue()
            ->and($result->problemCode)->toBe($reason->value)
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Blocked);
    })->with(BlockReason::cases());

    it('fails with the reason when the refusal has nothing to do with the text', function (Throwable $failure, string $code): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', $failure);

        $result = $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::Failed)
            ->and($result->problemCode)->toBe($code)
            ->and($result->problemMessage)->toBe($failure->getMessage())
            ->and($this->queue->statusChecks)->toBe([]);
    })->with([
        'site not connected' => [new SiteNotConnected('This review site is not connected for this store.', 422), 'site_not_connected'],
        'allowance used up' => [new QuotaExceeded('Limit reached for Response Posting.', 402), 'quota_exceeded'],
        'key revoked' => [new Unauthenticated('Unauthenticated.', 401), 'unauthenticated'],
        'not allowed' => [new AccessDenied('Forbidden', 403), 'access_denied'],
        'rate limit' => [new RateLimited('Too Many Attempts.', 429), 'rate_limited'],
        'review gone' => [new RequestRejected('The selected review id is invalid.', 422), 'request_rejected'],
    ]);

    it('does not resend after a timeout, because the reply may have arrived', function (): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', new GatewayUnavailable('The review platform could not be reached.'));

        $result = $this->service->send($draft->id);
        $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::Posting)
            ->and($this->queue->statusChecks)->toBe([$draft->id])
            ->and($this->audit->last()?->event)->toBe(AuditEvent::SendUnconfirmed);
    });

    it('a failed reply can be edited, approved again and sent again', function (): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', new SiteNotConnected('Not connected.', 422));
        $this->service->send($draft->id);
        $this->gateway->recover('postReply');

        $this->writer->saveText(100, 5, REPLY);
        $this->service->approve($draft->id, 9);
        $result = $this->service->send($draft->id);

        expect($result->status)->toBe(DraftStatus::Posting)
            ->and($result->problemCode)->toBeNull()
            ->and($this->gateway->posted)->toHaveCount(1)
            ->and($this->queue->sends)->toHaveCount(2);
    });

    it('refuses an unknown draft', function (): void {
        expect(fn () => $this->service->send(404))->toThrow(DraftNotFound::class);
    });
});

describe('status check', function (): void {
    it('marks the reply posted once the site confirms it', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Posted);

        $result = $this->service->checkStatus($draft->id);

        expect($result->status)->toBe(DraftStatus::Posted)
            ->and($result->remoteReplyId)->toBe(8800038)
            ->and($result->postedAt?->toIso8601String())->toBe('2026-12-08T09:35:47+00:00')
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Posted);
    });

    it('fails with the site\'s reason when the site refuses the reply after accepting it', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Failed, REPLY, 'Google rejected the reply. (Sandbox test value.)');

        $result = $this->service->checkStatus($draft->id);

        expect($result->status)->toBe(DraftStatus::Failed)
            ->and($result->problemCode)->toBe('post_error')
            ->and($result->problemMessage)->toBe('Google rejected the reply. (Sandbox test value.)')
            ->and($this->audit->last()?->event)->toBe(AuditEvent::Failed);
    });

    it('keeps the raw status of an unknown failure such as login_error', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Failed, REPLY, 'The review site did not post the reply (login_error).', 'login_error');

        expect($this->service->checkStatus($draft->id)->problemCode)->toBe('post_login_error');
    });

    it('asks again while the reply is pending', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Pending);

        $result = $this->service->checkStatus($draft->id);

        expect($result->status)->toBe(DraftStatus::Posting)
            ->and($result->statusChecks)->toBe(1)
            ->and($this->queue->statusChecks)->toHaveCount(2);
    });

    it('stops asking after ten checks and leaves the reply as still posting', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Pending);

        foreach (range(1, 12) as $ignored) {
            $result = $this->service->checkStatus($draft->id);
        }

        expect($result->status)->toBe(DraftStatus::Posting)
            ->and($result->statusChecks)->toBe(12)
            // one from send, nine re-queues; the tenth check and later ones queue nothing
            ->and($this->queue->statusChecks)->toHaveCount(10)
            ->and(array_count_values(array_map(fn ($event) => $event->value, $this->audit->events()))['still_pending'])->toBe(1);
    });

    it('finishes on a later refresh when the site confirms after the checks ran out', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Pending);
        foreach (range(1, 10) as $ignored) {
            $this->service->checkStatus($draft->id);
        }
        ($this->platformShows)(ReplyStatus::Posted);

        expect($this->service->checkStatus($draft->id)->status)->toBe(DraftStatus::Posted);
    });

    it('does not take somebody else\'s reply on the review for ours', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Posted, 'A reply written on the site itself');

        $result = $this->service->checkStatus($draft->id);

        expect($result->status)->toBe(DraftStatus::Posting)
            ->and($result->remoteReplyId)->toBeNull();
    });

    it('recognises our reply when the platform changed only case or surrounding spaces', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Posted, '  '.REPLY.' ');

        expect($this->service->checkStatus($draft->id)->status)->toBe(DraftStatus::Posted);
    });

    it('fails as "not confirmed" when the platform never shows our reply', function (): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', new GatewayUnavailable('timeout'));
        $this->service->send($draft->id);

        foreach (range(1, 10) as $ignored) {
            $result = $this->service->checkStatus($draft->id);
        }

        expect($result->status)->toBe(DraftStatus::Failed)
            ->and($result->problemCode)->toBe('not_confirmed')
            ->and($result->problemMessage)->toContain('check the review before sending again')
            ->and($this->gateway->posted)->toBe([]);
    });

    it('confirms a reply whose send timed out but arrived anyway', function (): void {
        $draft = ($this->approved)();
        $this->gateway->failOn('postReply', new GatewayUnavailable('timeout'));
        $this->service->send($draft->id);
        ($this->platformShows)(ReplyStatus::Posted);

        expect($this->service->checkStatus($draft->id)->status)->toBe(DraftStatus::Posted);
    });

    it('keeps waiting through a platform outage instead of failing the reply', function (): void {
        $draft = ($this->sent)();
        $this->gateway->failOn('getReview', new GatewayUnavailable('down', 503));

        foreach (range(1, 11) as $ignored) {
            $result = $this->service->checkStatus($draft->id);
        }

        expect($result->status)->toBe(DraftStatus::Posting);

        $this->gateway->recover('getReview');
        ($this->platformShows)(ReplyStatus::Posted);

        expect($this->service->checkStatus($draft->id)->status)->toBe(DraftStatus::Posted);
    });

    it('does nothing for a draft that is not being posted', function (DraftStatus $status): void {
        $draft = ($this->draft)();
        $this->drafts->force($draft->id, $status);
        $calls = $this->gateway->getReviewCalls;

        expect($this->service->checkStatus($draft->id)->status)->toBe($status)
            ->and($this->gateway->getReviewCalls)->toBe($calls)
            ->and($this->queue->statusChecks)->toBe([]);
    })->with([DraftStatus::Draft, DraftStatus::Approved, DraftStatus::Posted, DraftStatus::Blocked, DraftStatus::Failed, DraftStatus::NeedsChanges]);

    it('records a posted reply once even when two checks arrive together', function (): void {
        $draft = ($this->sent)();
        ($this->platformShows)(ReplyStatus::Posted);

        $this->service->checkStatus($draft->id);
        $this->service->checkStatus($draft->id);

        expect(array_count_values(array_map(fn ($event) => $event->value, $this->audit->events()))['posted'])->toBe(1);
    });
});

it('leaves a complete audit trail of the happy path', function (): void {
    $draft = $this->writer->generateWithAi(100, 5);
    $this->writer->saveText(100, 5, REPLY);
    $this->service->approve($draft->id, 9);
    $this->service->send($draft->id);
    ($this->platformShows)(ReplyStatus::Posted);
    $this->service->checkStatus($draft->id);

    expect($this->audit->events())->toBe([
        AuditEvent::AiDrafted,
        AuditEvent::Edited,
        AuditEvent::Approved,
        AuditEvent::SentToPlatform,
        AuditEvent::Posted,
    ]);
});
