<?php

declare(strict_types=1);

use App\Domain\Enums\DraftStatus;
use App\Exceptions\Drafts\InvalidDraftTransition;

it('allows exactly the documented moves', function (DraftStatus $from, array $allowed): void {
    foreach (DraftStatus::cases() as $to) {
        expect($from->canBecome($to))->toBe(in_array($to, $allowed, true), "{$from->value} → {$to->value}");
    }
})->with([
    'draft' => [DraftStatus::Draft, [DraftStatus::Approved, DraftStatus::Blocked]],
    'approved' => [DraftStatus::Approved, [DraftStatus::Posting]],
    'posting' => [DraftStatus::Posting, [DraftStatus::Posted, DraftStatus::NeedsChanges, DraftStatus::Blocked, DraftStatus::Failed]],
    'needs changes' => [DraftStatus::NeedsChanges, [DraftStatus::Draft]],
    'failed' => [DraftStatus::Failed, [DraftStatus::Draft]],
    'posted' => [DraftStatus::Posted, []],
    'blocked' => [DraftStatus::Blocked, []],
]);

it('never lets a draft skip approval on its way out', function (DraftStatus $to): void {
    expect(DraftStatus::Draft->canBecome($to))->toBeFalse()
        ->and(DraftStatus::NeedsChanges->canBecome($to))->toBeFalse()
        ->and(DraftStatus::Failed->canBecome($to))->toBeFalse();
})->with([DraftStatus::Posting, DraftStatus::Posted]);

it('cannot be sent twice: approved can only become posting, and posting cannot go back', function (): void {
    expect(DraftStatus::Approved->allowedNext())->toBe([DraftStatus::Posting])
        ->and(DraftStatus::Posting->canBecome(DraftStatus::Approved))->toBeFalse()
        ->and(DraftStatus::Posting->canBecome(DraftStatus::Draft))->toBeFalse();
});

it('cannot stay where it is', function (DraftStatus $status): void {
    expect($status->canBecome($status))->toBeFalse();
})->with(DraftStatus::cases());

it('treats posted and blocked as the end', function (): void {
    $final = array_filter(DraftStatus::cases(), fn (DraftStatus $status): bool => $status->isFinal());

    expect(array_values($final))->toBe([DraftStatus::Posted, DraftStatus::Blocked]);
});

it('lets a person edit only a draft, a refused text or a failed reply', function (): void {
    $editable = array_filter(DraftStatus::cases(), fn (DraftStatus $status): bool => $status->isEditable());

    expect(array_values($editable))->toBe([DraftStatus::Draft, DraftStatus::NeedsChanges, DraftStatus::Failed]);
});

it('throws on a move that is not allowed and names both ends', function (): void {
    expect(fn () => DraftStatus::Posted->assertCanBecome(DraftStatus::Draft))
        ->toThrow(InvalidDraftTransition::class, 'A reply cannot go from posted to draft.');
});

it('does not throw on an allowed move', function (): void {
    DraftStatus::Draft->assertCanBecome(DraftStatus::Approved);

    expect(true)->toBeTrue();
});
