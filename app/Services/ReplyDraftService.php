<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\AuditLogRepository;
use App\Contracts\ReplyDraftRepository;
use App\Contracts\ReviewGateway;
use App\Domain\Data\AuditEntry;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Data\PolicyVerdict;
use App\Domain\Data\ReplyDraft;
use App\Domain\Data\Review;
use App\Domain\Enums\AiTone;
use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\DraftStatus;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Rules\ReplyPolicy;
use App\Exceptions\Drafts\DraftException;
use App\Exceptions\Drafts\DraftNotEditable;
use App\Exceptions\Drafts\ReplyRefused;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SauException;

/**
 * Writing a reply: by AI or by hand, and editing it. Nothing here is sent to a review site.
 */
final readonly class ReplyDraftService
{
    public function __construct(
        private ReviewGateway $gateway,
        private ReplyDraftRepository $drafts,
        private AuditLogRepository $audit,
        private ReplyPolicy $policy,
        private int $locationId,
    ) {}

    /**
     * Ask the platform's AI for a reply and keep it as the draft. An existing draft's text is
     * replaced; if the AI call fails for any reason the existing draft stays exactly as it was.
     *
     * @throws SauException e.g. ReviewHasNoText, QuotaExceeded, RateLimited, GatewayUnavailable
     * @throws DraftException
     */
    public function generateWithAi(int $reviewId, int $userId, AiTone $tone = AiTone::Professional, ?string $instructions = null): ReplyDraft
    {
        [$review, $existing] = $this->reviewOpenForDrafting($reviewId);

        $ai = $this->gateway->draftAiReply($review->locationId, $review->id, $tone, $instructions);
        $text = $this->policy->normalize($ai->text);

        if ($text === '') {
            throw ReplyRefused::because(PolicyVerdict::refused(PolicyViolation::EmptyText, 'The AI returned an empty draft. Write the reply yourself.', 0, $review->rules->maxLength));
        }

        return $this->store($review, $existing, $userId, $text, $ai->id, $text, AuditEvent::AiDrafted, "AI draft {$ai->id}, tone {$tone->value}");
    }

    /**
     * Save text a person wrote or edited. The text may still break a rule (too long, a link);
     * that is checked when it is approved, so work in progress can be saved.
     *
     * @throws SauException
     * @throws DraftException
     */
    public function saveText(int $reviewId, int $userId, string $text): ReplyDraft
    {
        [$review, $existing] = $this->reviewOpenForDrafting($reviewId);
        $text = $this->policy->normalize($text);

        if ($this->policy->length($text) < $this->policy->minLength($review)) {
            // Empty or a single character: nothing worth keeping.
            throw ReplyRefused::because($this->policy->check($review, $text));
        }

        return $this->store(
            $review,
            $existing,
            $userId,
            $text,
            $existing?->aiDraftId,
            $existing?->aiBody,
            $existing === null ? AuditEvent::ManuallyDrafted : AuditEvent::Edited,
            $existing?->aiBody !== null && $existing->aiBody !== $text ? 'AI draft edited by a person' : null,
        );
    }

    /**
     * How a text measures up against the review's rules, without saving anything.
     *
     * @throws SauException
     */
    public function preview(int $reviewId, string $text): PolicyVerdict
    {
        return $this->policy->check($this->gateway->getReview($reviewId), $text);
    }

    /**
     * @return array{Review, ReplyDraft|null}
     */
    private function reviewOpenForDrafting(int $reviewId): array
    {
        $existing = $this->drafts->findByReview($reviewId);

        if ($existing !== null && ! $existing->status->isEditable()) {
            throw DraftNotEditable::inStatus($existing->status);
        }

        $review = $this->gateway->getReview($reviewId);

        if ($review->locationId !== $this->locationId) {
            // The key reaches every location of the partner. A review id from another location,
            // typed into the URL, must not get a draft here.
            throw new RequestRejected('This review does not belong to this location.', 404);
        }

        $verdict = $this->policy->forReview($review);

        if (! $verdict->isAllowed()) {
            throw ReplyRefused::because($verdict);
        }

        return [$review, $existing];
    }

    private function store(Review $review, ?ReplyDraft $existing, int $userId, string $text, ?int $aiDraftId, ?string $aiBody, AuditEvent $event, ?string $detail): ReplyDraft
    {
        if ($existing === null) {
            $draft = $this->drafts->create(new NewReplyDraft($review->id, $review->locationId, $review->site->name, $text, $aiDraftId, $aiBody));
            $from = null;
        } else {
            $from = $existing->status;

            // A refused or failed reply becomes an ordinary draft again the moment it is edited.
            // It needs a new approval before anything is sent.
            if ($from !== DraftStatus::Draft && ! $this->drafts->transition($existing->id, $from, DraftStatus::Draft, DraftChanges::none())) {
                throw DraftNotEditable::inStatus(DraftStatus::Draft);
            }

            if (! $this->drafts->updateText($existing->id, $text, $aiDraftId, $aiBody)) {
                throw DraftNotEditable::inStatus($this->drafts->find($existing->id)->status ?? DraftStatus::Draft);
            }

            $draft = $this->drafts->find($existing->id) ?? $existing;
        }

        $this->audit->record(new AuditEntry($draft->id, $draft->reviewId, $event, $userId, $from, DraftStatus::Draft, $text, $detail));

        return $draft;
    }
}
