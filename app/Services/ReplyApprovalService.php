<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\AuditLogRepository;
use App\Contracts\ReplyDraftRepository;
use App\Contracts\ReplyPostingQueue;
use App\Contracts\ReviewGateway;
use App\Domain\Data\AuditEntry;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\ReplyDraft;
use App\Domain\Data\Review;
use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\DraftStatus;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Drafts\DraftException;
use App\Exceptions\Drafts\DraftNotApprovable;
use App\Exceptions\Drafts\DraftNotFound;
use App\Exceptions\Drafts\ReplyRefused;
use App\Exceptions\Sau\DuplicateReply;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\ReplyBlocked;
use App\Exceptions\Sau\ReplyNeedsChanges;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SauException;
use Carbon\CarbonImmutable;

/**
 * The only way a reply leaves this application: a person approves it, then it is sent once and
 * followed until the review site answers.
 *
 * The platform has no idempotency key and lets a second save overwrite a reply that is still
 * being posted, so every step here claims the draft with an atomic status change before acting.
 */
final readonly class ReplyApprovalService
{
    public const int MAX_STATUS_CHECKS = 10;

    public const int STATUS_CHECK_DELAY_SECONDS = 2;

    public function __construct(
        private ReviewGateway $gateway,
        private ReplyDraftRepository $drafts,
        private AuditLogRepository $audit,
        private ReplyPolicy $policy,
        private ReplyPostingQueue $queue,
        private int $locationId,
    ) {}

    /**
     * A person approves the text they are looking at. Checks the review's rules as they are right
     * now, then queues the reply for sending. Approving twice sends once.
     *
     * @param  string|null  $textSeen  the text on the person's screen; when given and different
     *                                 from the saved text, the approval is refused
     *
     * @throws SauException the platform could not be asked; the draft stays a draft
     * @throws DraftException
     */
    public function approve(int $draftId, int $userId, ?string $textSeen = null): ReplyDraft
    {
        $draft = $this->drafts->find($draftId) ?? throw DraftNotFound::withId($draftId);

        if ($draft->status->isApprovedOrBeyond()) {
            return $draft;
        }

        $retry = $draft->status === DraftStatus::Failed;

        if ($retry) {
            // The person asks for the same text to be sent again. The review's rules are checked
            // again below, so a reply that did arrive after all is not sent twice.
            $draft = $this->move($draft, DraftStatus::Draft, AuditEvent::RetryRequested, DraftChanges::none(), $userId);
        }

        if ($draft->status !== DraftStatus::Draft) {
            throw DraftNotApprovable::inStatus($draft->status);
        }

        if ($textSeen !== null && $this->policy->normalize($textSeen) !== $draft->body) {
            throw DraftNotApprovable::becauseTextChanged();
        }

        $review = $this->gateway->getReview($draft->reviewId);

        if ($review->locationId !== $this->locationId) {
            // Never post to a review of another location, whatever is stored in the draft.
            throw new RequestRejected('This review does not belong to this location.', 404);
        }

        $verdict = $this->policy->check($review, $draft->body);

        if ($verdict->violation?->isFinal() === true) {
            return $this->move($draft, DraftStatus::Blocked, AuditEvent::Blocked, DraftChanges::problem($verdict->violation->value, $verdict->message), $userId);
        }

        if (! $verdict->isAllowed()) {
            throw ReplyRefused::because($verdict);
        }

        if ($retry) {
            $this->clearFailedReply($review, $draft);
        }

        $approved = $this->drafts->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, new DraftChanges(
            approvedBy: $userId,
            approvedAt: CarbonImmutable::now(),
        ));

        if (! $approved) {
            // Someone else approved or edited it between our read and our write. Send nothing.
            return $this->fresh($draft);
        }

        $this->record($draft, AuditEvent::Approved, DraftStatus::Draft, DraftStatus::Approved, $userId, $draft->editedAfterAi() ? 'AI draft, edited' : ($draft->startedFromAi() ? 'AI draft, unchanged' : 'written by hand'));
        $this->queue->send($draft->id);

        return $this->fresh($draft);
    }

    /**
     * Send an approved reply to the platform. Runs in the background; safe to run twice.
     */
    public function send(int $draftId): ReplyDraft
    {
        $draft = $this->drafts->find($draftId) ?? throw DraftNotFound::withId($draftId);

        // Claim before sending: of two workers only one gets past this line.
        if ($draft->status !== DraftStatus::Approved
            || ! $this->drafts->transition($draft->id, DraftStatus::Approved, DraftStatus::Posting, DraftChanges::none())) {
            return $this->fresh($draft);
        }

        try {
            $this->gateway->postReply($draft->reviewId, $draft->body, $draft->aiDraftId);
        } catch (ReplyNeedsChanges $refusal) {
            return $this->move($draft, DraftStatus::NeedsChanges, AuditEvent::NeedsChanges, DraftChanges::problem($refusal->fault->value, $refusal->getMessage()), from: DraftStatus::Posting);
        } catch (DuplicateReply $refusal) {
            return $this->move($draft, DraftStatus::NeedsChanges, AuditEvent::NeedsChanges, DraftChanges::problem('same_as_current_reply', $refusal->getMessage()), from: DraftStatus::Posting);
        } catch (ReplyBlocked $refusal) {
            return $this->move($draft, DraftStatus::Blocked, AuditEvent::Blocked, DraftChanges::problem($refusal->reason->value, $refusal->getMessage()), from: DraftStatus::Posting);
        } catch (GatewayUnavailable $outage) {
            // A timeout does not tell us whether the reply arrived. Sending again could post twice,
            // so we do not retry: the status checks find out what the platform has.
            $this->record($draft, AuditEvent::SendUnconfirmed, DraftStatus::Posting, DraftStatus::Posting, detail: $outage->getMessage());
            $this->queue->checkStatus($draft->id, self::STATUS_CHECK_DELAY_SECONDS);

            return $this->fresh($draft);
        } catch (SauException $failure) {
            return $this->move($draft, DraftStatus::Failed, AuditEvent::Failed, DraftChanges::problem($this->code($failure), $failure->getMessage()), from: DraftStatus::Posting);
        }

        $this->record($draft, AuditEvent::SentToPlatform, DraftStatus::Approved, DraftStatus::Posting);
        $this->queue->checkStatus($draft->id, self::STATUS_CHECK_DELAY_SECONDS);

        return $this->fresh($draft);
    }

    /**
     * Ask the platform whether the reply is posted. Runs in the background, repeats itself up to
     * MAX_STATUS_CHECKS times, and can be called again later by a person ("refresh").
     */
    public function checkStatus(int $draftId): ReplyDraft
    {
        $draft = $this->drafts->find($draftId) ?? throw DraftNotFound::withId($draftId);

        if ($draft->status !== DraftStatus::Posting) {
            return $draft;
        }

        try {
            $reply = $this->gateway->getReview($draft->reviewId)->reply;
        } catch (SauException) {
            return $this->checkAgainOrGiveUp($draft, null);
        }

        // The platform returns no id when a reply is saved, so the text is the only way to know
        // that the reply it shows is the one we sent.
        if ($reply === null || ! $this->policy->sameText($reply->text, $draft->body)) {
            return $this->checkAgainOrGiveUp($draft, 'The review platform does not show this reply. It may not have arrived; check the review before sending again.');
        }

        return match ($reply->status) {
            ReplyStatus::Posted => $this->move($draft, DraftStatus::Posted, AuditEvent::Posted, new DraftChanges(remoteReplyId: $reply->id, postedAt: $reply->repliedAt ?? CarbonImmutable::now()), from: DraftStatus::Posting),
            ReplyStatus::Failed => $this->move($draft, DraftStatus::Failed, AuditEvent::Failed, new DraftChanges('post_'.$reply->rawStatus, $reply->failureReason ?? 'The review site did not post the reply.', remoteReplyId: $reply->id), from: DraftStatus::Posting),
            ReplyStatus::Pending => $this->checkAgainOrGiveUp($draft, null),
        };
    }

    /**
     * @param  string|null  $failWith  when set, the draft fails with this sentence once the checks
     *                                 are used up; when null it stays "posting" for a later refresh
     */
    private function checkAgainOrGiveUp(ReplyDraft $draft, ?string $failWith): ReplyDraft
    {
        $checks = $this->drafts->recordStatusCheck($draft->id);

        if ($checks < self::MAX_STATUS_CHECKS) {
            $this->queue->checkStatus($draft->id, self::STATUS_CHECK_DELAY_SECONDS);

            return $this->fresh($draft);
        }

        if ($failWith !== null) {
            return $this->move($draft, DraftStatus::Failed, AuditEvent::Failed, DraftChanges::problem('not_confirmed', $failWith), from: DraftStatus::Posting);
        }

        if ($checks === self::MAX_STATUS_CHECKS) {
            $this->record($draft, AuditEvent::StillPending, DraftStatus::Posting, DraftStatus::Posting, detail: "Still not confirmed after {$checks} checks");
        }

        return $this->fresh($draft);
    }

    /**
     * The platform refuses a text that equals the reply it already holds, even when that reply
     * failed. So a retry with the same text first removes the failed reply.
     *
     * @throws SauException
     */
    private function clearFailedReply(Review $review, ReplyDraft $draft): void
    {
        $reply = $review->reply;

        if ($reply !== null
            && $reply->status === ReplyStatus::Failed
            && $review->rules->canDelete
            && $this->policy->sameText($reply->text, $draft->body)) {
            $this->gateway->deleteReply($reply->id);
        }
    }

    private function move(ReplyDraft $draft, DraftStatus $to, AuditEvent $event, DraftChanges $changes, ?int $userId = null, ?DraftStatus $from = null): ReplyDraft
    {
        $from ??= $draft->status;

        if ($this->drafts->transition($draft->id, $from, $to, $changes)) {
            $this->record($draft, $event, $from, $to, $userId, $changes->problemMessage);
        }

        return $this->fresh($draft);
    }

    /**
     * The draft as it is stored now, after whatever this call or another one changed.
     */
    private function fresh(ReplyDraft $draft): ReplyDraft
    {
        $stored = $this->drafts->find($draft->id);

        return $stored ?? $draft;
    }

    private function record(ReplyDraft $draft, AuditEvent $event, DraftStatus $from, DraftStatus $to, ?int $userId = null, ?string $detail = null): void
    {
        $this->audit->record(new AuditEntry($draft->id, $draft->reviewId, $event, $userId, $from, $to, $draft->body, $detail));
    }

    private function code(SauException $failure): string
    {
        $name = substr(strrchr($failure::class, '\\') ?: $failure::class, 1);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
