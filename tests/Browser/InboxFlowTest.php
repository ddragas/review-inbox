<?php

declare(strict_types=1);

use App\Domain\Enums\DraftStatus;
use App\Models\ReplyDraftRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\Support\StoredFakeReviewGateway;

/*
 * The main flow in a real browser: list, draft, edit, approve, post. The review platform is the
 * stored fake (see .env.dusk.example); nothing reaches the sandbox.
 */

uses(DatabaseMigrations::class);

const EDITED = 'Sorry about that, Paige. We have changed how we seal soups.';

beforeEach(function (): void {
    StoredFakeReviewGateway::reset();
    $this->user = User::factory()->create(['name' => 'Dana Approver']);
});

afterEach(fn () => StoredFakeReviewGateway::reset());

function approveReply(Browser $browser, string $text): Browser
{
    return $browser->waitFor('@reply-text')
        ->type('@reply-text', $text)
        ->click('@approve')
        ->waitFor('@confirm-text')
        ->assertSeeIn('@confirm-text', $text)
        ->click('@confirm-approve');
}

test('list, AI draft, edit, approve and post', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)
            ->visit('/inbox')
            ->waitFor('@review-100')
            ->assertSeeIn('@review-count', '2 reviews')
            ->assertSeeIn('@review-100', 'DoorDash')
            ->assertSeeIn('@review-100', 'Awaiting reply')
            ->assertSeeIn('@review-101', 'Cannot reply')
            ->click('@review-100')
            ->waitFor('@reply-text')
            ->assertSeeIn('@reply-counter', '0 / 280')
            ->assertDisabled('@approve')
            ->click('@ai-draft')
            ->waitUsing(10, 100, fn (): bool => $browser->inputValue('@reply-text') !== '')
            ->assertSee('AI draft, not edited.');

        expect(ReplyDraftRecord::query()->sole()->status)->toBe(DraftStatus::Draft);

        approveReply($browser, EDITED)
            ->waitFor('@reply-posted')
            ->assertSeeIn('@reply-posted', 'Posted on DoorDash')
            ->assertSeeIn('@reply-posted', EDITED)
            ->assertMissing('@reply-text')
            ->assertSeeIn('@review-100', 'Posted')
            ->assertSeeIn('@audit-trail', 'Approved for posting')
            ->assertSeeIn('@audit-trail', 'Dana Approver')
            ->assertSeeIn('@audit-trail', 'Posted on the review site');

        $draft = ReplyDraftRecord::query()->sole();
        expect($draft->status)->toBe(DraftStatus::Posted)->and($draft->body)->toBe(EDITED);
    });
});

test('nothing is posted before the confirmation', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)
            ->visit('/inbox/reviews/100')
            ->waitFor('@reply-text')
            ->type('@reply-text', EDITED)
            ->assertSeeIn('@reply-counter', mb_strlen(EDITED).' / 280')
            ->click('@approve')
            ->waitFor('@confirm-text')
            ->press('Keep editing')
            ->waitUntilMissing('@confirm-text')
            ->assertMissing('@reply-posted');

        expect(ReplyDraftRecord::query()->count())->toBe(0);
    });
});

test('a text over the limit of the site cannot be approved', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)
            ->visit('/inbox/reviews/100')
            ->waitFor('@reply-text')
            ->type('@reply-text', str_repeat('a', 281))
            ->assertSeeIn('@reply-counter', '281 / 280')
            ->assertSeeIn('@reply-counter', '1 too many')
            ->assertDisabled('@approve');
    });
});

test('a review past the reply window shows why and has no editor', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)
            ->visit('/inbox/reviews/101')
            ->waitFor('@cannot-reply')
            ->assertSeeIn('@cannot-reply', 'The reply window is closed')
            ->assertSeeIn('@cannot-reply', 'DoorDash accepts replies for 7 days')
            ->assertMissing('@reply-text')
            ->assertMissing('@approve');
    });
});

test('a rejected reply shows the reason and can be retried', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)->visit('/inbox/reviews/100');

        approveReply($browser, 'TEST_FAIL Sorry about that.')
            ->waitFor('@reply-failed')
            ->assertSeeIn('@reply-failed', 'DoorDash rejected the reply.')
            ->assertSeeIn('@approve', 'Retry posting')
            ->assertSeeIn('@review-100', 'Failed');

        approveReply($browser, EDITED)
            ->waitFor('@reply-posted')
            ->assertSeeIn('@reply-posted', EDITED)
            ->assertSeeIn('@audit-trail', 'Posting failed');
    });
});

test('the "can reply now" filter and the search narrow the list', function (): void {
    $this->browse(function (Browser $browser): void {
        $browser->loginAs($this->user)
            ->visit('/inbox')
            ->waitFor('@review-101')
            ->click('label:has([dusk="filter-answerable"])')
            ->waitUntilMissing('@review-101')
            ->assertSeeIn('@review-count', '1 review')
            ->assertPresent('@review-100')
            ->click('@filter-clear')
            ->waitFor('@review-101')
            ->type('@filter-search', 'zzz-no-such-review')
            ->waitFor('@empty-list', 5)
            ->assertSee('No reviews match these filters.');
    });
});
