<?php

declare(strict_types=1);

use App\Contracts\AuditLogRepository;
use App\Contracts\ReplyDraftRepository;
use App\Domain\Data\AuditEntry;
use App\Domain\Data\NewReplyDraft;
use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\DraftStatus;
use App\Infrastructure\Persistence\EloquentAuditLogRepository;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->audit = app(AuditLogRepository::class);
    $this->draft = app(ReplyDraftRepository::class)->create(new NewReplyDraft(100, 985007, 'DoorDash', 'Thank you.'));
});

it('is the bound implementation', function (): void {
    expect($this->audit)->toBeInstanceOf(EloquentAuditLogRepository::class);
});

it('records who did what, with the text at that moment', function (): void {
    $user = User::factory()->create();
    CarbonImmutable::setTestNow('2026-12-08 10:00:00');

    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::Approved, $user->id, DraftStatus::Draft, DraftStatus::Approved, 'Thank you.', 'written by hand'));

    $entry = $this->audit->forReview(100)[0];
    CarbonImmutable::setTestNow();

    expect($entry->event)->toBe(AuditEvent::Approved)
        ->and($entry->userId)->toBe($user->id)
        ->and($entry->from)->toBe(DraftStatus::Draft)
        ->and($entry->to)->toBe(DraftStatus::Approved)
        ->and($entry->body)->toBe('Thank you.')
        ->and($entry->detail)->toBe('written by hand')
        ->and($entry->draftId)->toBe($this->draft->id)
        ->and($entry->recordedAt?->toDateTimeString())->toBe('2026-12-08 10:00:00');
});

it('records system steps without a user', function (): void {
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::SentToPlatform, from: DraftStatus::Approved, to: DraftStatus::Posting));

    $entry = $this->audit->forReview(100)[0];

    expect($entry->userId)->toBeNull()
        ->and($entry->body)->toBeNull();
});

it('returns the history oldest first and only for the asked review', function (): void {
    $other = app(ReplyDraftRepository::class)->create(new NewReplyDraft(200, 985007, 'Google', 'Hi'));
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::Posted, recordedAt: CarbonImmutable::parse('2026-12-08 10:00:09')));
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::ManuallyDrafted, recordedAt: CarbonImmutable::parse('2026-12-08 10:00:00')));
    $this->audit->record(new AuditEntry($other->id, 200, AuditEvent::ManuallyDrafted));
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::Approved, recordedAt: CarbonImmutable::parse('2026-12-08 10:00:05')));

    $events = array_map(fn (AuditEntry $entry): AuditEvent => $entry->event, $this->audit->forReview(100));

    expect($events)->toBe([AuditEvent::ManuallyDrafted, AuditEvent::Approved, AuditEvent::Posted])
        ->and($this->audit->forReview(999))->toBe([]);
});

it('keeps entries in the order written when they share a timestamp', function (): void {
    $at = CarbonImmutable::parse('2026-12-08 10:00:00');
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::Approved, recordedAt: $at));
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::SentToPlatform, recordedAt: $at));

    expect($this->audit->forReview(100)[1]->event)->toBe(AuditEvent::SentToPlatform);
});

it('keeps the trail when the user is deleted', function (): void {
    $user = User::factory()->create();
    $this->audit->record(new AuditEntry($this->draft->id, 100, AuditEvent::Approved, $user->id));

    $user->delete();

    expect($this->audit->forReview(100))->toHaveCount(1)
        ->and($this->audit->forReview(100)[0]->userId)->toBeNull();
});
