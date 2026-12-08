<?php

declare(strict_types=1);

use App\Contracts\ReplyDraftRepository;
use App\Domain\Data\DraftChanges;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Enums\DraftStatus;
use App\Exceptions\Drafts\DraftAlreadyExists;
use App\Exceptions\Drafts\InvalidDraftTransition;
use App\Infrastructure\Persistence\EloquentReplyDraftRepository;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->repository = app(ReplyDraftRepository::class);
    $this->new = fn (int $reviewId = 100, string $body = 'Thank you.'): NewReplyDraft => new NewReplyDraft($reviewId, 985007, 'DoorDash', $body, 7001, $body);
});

it('is the bound implementation', function (): void {
    expect($this->repository)->toBeInstanceOf(EloquentReplyDraftRepository::class);
});

it('creates a draft and finds it by id and by review', function (): void {
    $draft = $this->repository->create(($this->new)());

    expect($draft->status)->toBe(DraftStatus::Draft)
        ->and($draft->reviewId)->toBe(100)
        ->and($draft->locationId)->toBe(985007)
        ->and($draft->siteName)->toBe('DoorDash')
        ->and($draft->aiDraftId)->toBe(7001)
        ->and($draft->statusChecks)->toBe(0)
        ->and($draft->approvedAt)->toBeNull()
        ->and($this->repository->find($draft->id))->toEqual($draft)
        ->and($this->repository->findByReview(100))->toEqual($draft)
        ->and($this->repository->find(999))->toBeNull()
        ->and($this->repository->findByReview(999))->toBeNull();
});

it('lets the database refuse a second draft for the same review', function (): void {
    $this->repository->create(($this->new)());

    expect(fn () => $this->repository->create(($this->new)(body: 'Another')))->toThrow(DraftAlreadyExists::class);
    expect($this->repository->findByReview(100)?->body)->toBe('Thank you.');
});

it('finds drafts for a list of reviews, keyed by review', function (): void {
    $this->repository->create(($this->new)(100));
    $this->repository->create(($this->new)(102));

    $found = $this->repository->findByReviews([100, 101, 102]);

    expect(array_keys($found))->toEqualCanonicalizing([100, 102])
        ->and($this->repository->findByReviews([]))->toBe([]);
});

it('keeps text with emoji, accents and line breaks exactly', function (): void {
    $body = "Hvala, Paige! 😀\nČekamo vas opet.";
    $draft = $this->repository->create(($this->new)(body: $body));

    expect($this->repository->find($draft->id)?->body)->toBe($body);
});

it('changes the text only while the draft is a draft', function (): void {
    $draft = $this->repository->create(($this->new)());

    expect($this->repository->updateText($draft->id, 'Edited', 7001, 'Thank you.'))->toBeTrue()
        ->and($this->repository->find($draft->id)?->editedAfterAi())->toBeTrue();

    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, DraftChanges::none());

    expect($this->repository->updateText($draft->id, 'Too late', null, null))->toBeFalse()
        ->and($this->repository->find($draft->id)?->body)->toBe('Edited');
});

it('approves once: the second identical transition changes nothing', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $draft = $this->repository->create(($this->new)());
    $at = CarbonImmutable::parse('2026-12-08 10:00:00');

    $first = $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, new DraftChanges(approvedBy: $user->id, approvedAt: $at));
    $second = $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, new DraftChanges(approvedBy: $other->id, approvedAt: $at->addMinute()));

    $stored = $this->repository->find($draft->id);

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and($stored?->status)->toBe(DraftStatus::Approved)
        ->and($stored?->approvedBy)->toBe($user->id)
        ->and($stored?->approvedAt?->equalTo($at))->toBeTrue();
});

it('refuses a move the status model does not allow, before touching the database', function (): void {
    $draft = $this->repository->create(($this->new)());

    expect(fn () => $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Posted, DraftChanges::none()))
        ->toThrow(InvalidDraftTransition::class);
    expect($this->repository->find($draft->id)?->status)->toBe(DraftStatus::Draft);
});

it('returns false for a draft that does not exist', function (): void {
    expect($this->repository->transition(999, DraftStatus::Draft, DraftStatus::Approved, DraftChanges::none()))->toBeFalse();
});

it('writes the problem on a refusal and clears it when the draft is edited again', function (): void {
    $draft = $this->repository->create(($this->new)());
    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, DraftChanges::none());
    $this->repository->transition($draft->id, DraftStatus::Approved, DraftStatus::Posting, DraftChanges::none());
    $this->repository->transition($draft->id, DraftStatus::Posting, DraftStatus::NeedsChanges, DraftChanges::problem('response_too_long', 'Too long.'));

    $refused = $this->repository->find($draft->id);
    $this->repository->transition($draft->id, DraftStatus::NeedsChanges, DraftStatus::Draft, DraftChanges::none());
    $edited = $this->repository->find($draft->id);

    expect($refused?->problemCode)->toBe('response_too_long')
        ->and($refused?->problemMessage)->toBe('Too long.')
        ->and($edited?->status)->toBe(DraftStatus::Draft)
        ->and($edited?->problemCode)->toBeNull()
        ->and($edited?->problemMessage)->toBeNull();
});

it('stores the site\'s reply id and time when posted, and keeps who approved', function (): void {
    $user = User::factory()->create();
    $draft = $this->repository->create(($this->new)());
    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, new DraftChanges(approvedBy: $user->id, approvedAt: CarbonImmutable::now()));
    $this->repository->transition($draft->id, DraftStatus::Approved, DraftStatus::Posting, DraftChanges::none());
    $postedAt = CarbonImmutable::parse('2026-12-08T09:35:47Z');

    $this->repository->transition($draft->id, DraftStatus::Posting, DraftStatus::Posted, new DraftChanges(remoteReplyId: 8800038, postedAt: $postedAt));
    $posted = $this->repository->find($draft->id);

    expect($posted?->status)->toBe(DraftStatus::Posted)
        ->and($posted?->remoteReplyId)->toBe(8800038)
        ->and($posted?->postedAt?->equalTo($postedAt))->toBeTrue()
        ->and($posted?->approvedBy)->toBe($user->id);
});

it('counts status checks and starts from zero on every new send', function (): void {
    $draft = $this->repository->create(($this->new)());
    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, DraftChanges::none());
    $this->repository->transition($draft->id, DraftStatus::Approved, DraftStatus::Posting, DraftChanges::none());

    expect($this->repository->recordStatusCheck($draft->id))->toBe(1)
        ->and($this->repository->recordStatusCheck($draft->id))->toBe(2)
        ->and($this->repository->find($draft->id)?->statusChecks)->toBe(2);

    $this->repository->transition($draft->id, DraftStatus::Posting, DraftStatus::Failed, DraftChanges::problem('post_error', 'Rejected.'));
    $this->repository->transition($draft->id, DraftStatus::Failed, DraftStatus::Draft, DraftChanges::none());
    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, DraftChanges::none());
    $this->repository->transition($draft->id, DraftStatus::Approved, DraftStatus::Posting, DraftChanges::none());

    expect($this->repository->find($draft->id)?->statusChecks)->toBe(0);
});

it('keeps the approver\'s draft when the user is deleted', function (): void {
    $user = User::factory()->create();
    $draft = $this->repository->create(($this->new)());
    $this->repository->transition($draft->id, DraftStatus::Draft, DraftStatus::Approved, new DraftChanges(approvedBy: $user->id, approvedAt: CarbonImmutable::now()));

    $user->delete();

    expect($this->repository->find($draft->id)?->approvedBy)->toBeNull()
        ->and($this->repository->find($draft->id)?->status)->toBe(DraftStatus::Approved);
});
