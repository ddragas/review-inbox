<?php

declare(strict_types=1);

use App\Domain\Enums\BlockReason;
use App\Domain\Enums\PolicyViolation;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Rules\ReplyPolicy;
use Tests\Support\Reviews;

beforeEach(function (): void {
    $this->policy = new ReplyPolicy;
});

describe('allowed', function (): void {
    it('accepts an ordinary reply and reports its length', function (): void {
        $verdict = $this->policy->check(Reviews::make(), 'Sorry about that, Paige.');

        expect($verdict->isAllowed())->toBeTrue()
            ->and($verdict->violation)->toBeNull()
            ->and($verdict->length)->toBe(24)
            ->and($verdict->maxLength)->toBe(280);
    });

    it('accepts a reply exactly at the limit', function (): void {
        expect($this->policy->check(Reviews::make(maxLength: 280), str_repeat('a', 280))->isAllowed())->toBeTrue();
    });

    it('accepts a reply exactly at the minimum', function (): void {
        expect($this->policy->check(Reviews::make(minLength: 80, maxLength: 160), str_repeat('a', 80))->isAllowed())->toBeTrue();
    });

    it('accepts a reply to a review with no reply window', function (): void {
        expect($this->policy->check(Reviews::make(site: 'Google', maxLength: 4096, windowDays: null), 'Thank you.')->isAllowed())->toBeTrue();
    });

    it('accepts a new reply after the site failed to post the previous one', function (): void {
        $review = Reviews::make(reply: Reviews::reply(ReplyStatus::Failed, 'Old text', failureReason: 'Google rejected the reply.'));

        expect($this->policy->check($review, 'New text')->isAllowed())->toBeTrue();
    });

    it('accepts a different text where a posted reply may be edited', function (): void {
        $review = Reviews::make(site: 'Google', reply: Reviews::reply(ReplyStatus::Posted, 'Thank you.'));

        expect($this->policy->check($review, 'Thank you very much.')->isAllowed())->toBeTrue();
    });
});

describe('empty or whitespace', function (): void {
    it('refuses text with nothing in it', function (string $text): void {
        $verdict = $this->policy->check(Reviews::make(), $text);

        expect($verdict->violation)->toBe(PolicyViolation::EmptyText)
            ->and($verdict->length)->toBe(0)
            ->and($verdict->violation->isFixableByEditing())->toBeTrue();
    })->with([
        'empty string' => [''],
        'spaces, which the platform posts as an empty reply' => ['   '],
        'newline and tab, which the platform also accepts' => ["\n\t "],
        'non-breaking spaces' => ["\u{00A0}\u{00A0}"],
        'windows line breaks' => ["\r\n\r\n"],
    ]);

    it('refuses empty text even when the site has no minimum length', function (): void {
        expect($this->policy->check(Reviews::make(minLength: 0), ' ')->violation)->toBe(PolicyViolation::EmptyText);
    });
});

describe('too long', function (): void {
    it('refuses one character over the limit and says how many', function (): void {
        $verdict = $this->policy->check(Reviews::make(maxLength: 280), str_repeat('a', 281));

        expect($verdict->violation)->toBe(PolicyViolation::TooLong)
            ->and($verdict->length)->toBe(281)
            ->and($verdict->message)->toBe('DoorDash allows up to 280 characters. This reply has 281.');
    });

    it('uses the limit of the review\'s own site', function (string $site, int $limit): void {
        $review = Reviews::make(site: $site, maxLength: $limit);

        expect($this->policy->check($review, str_repeat('a', $limit))->isAllowed())->toBeTrue()
            ->and($this->policy->check($review, str_repeat('a', $limit + 1))->violation)->toBe(PolicyViolation::TooLong);
    })->with([
        ['DoorDash', 280],
        ['Uber Eats', 600],
        ['Grubhub', 1000],
        ['Tripadvisor', 1000],
    ]);

    it('caps a reply at 1000 characters where the site allows more', function (): void {
        $review = Reviews::make(site: 'Google', maxLength: 4096);
        $verdict = $this->policy->check($review, str_repeat('a', 1001));

        expect($this->policy->check($review, str_repeat('a', 1000))->isAllowed())->toBeTrue()
            ->and($verdict->violation)->toBe(PolicyViolation::TooLong)
            ->and($verdict->maxLength)->toBe(1000)
            ->and($verdict->message)->toBe('A reply can have up to 1000 characters. This reply has 1001.');
    });

    it('refuses a reply of one character, whatever the site allows', function (string $text): void {
        $verdict = $this->policy->check(Reviews::make(), $text);

        expect($verdict->violation)->toBe(PolicyViolation::TooShort)
            ->and($verdict->message)->toBe('A reply needs at least 2 characters. This reply has 1.');
    })->with(['a', ' a ', '!', '7']);

    it('accepts a reply of two characters', function (): void {
        expect($this->policy->check(Reviews::make(), 'Ok')->isAllowed())->toBeTrue();
    });

    it('does not count spaces around the text', function (): void {
        $verdict = $this->policy->check(Reviews::make(maxLength: 280), '  '.str_repeat('a', 280)."   \n");

        expect($verdict->isAllowed())->toBeTrue()
            ->and($verdict->length)->toBe(280);
    });

    it('counts spaces and line breaks inside the text', function (): void {
        expect($this->policy->length("a b\nc"))->toBe(5);
    });

    it('counts an emoji as two, the way the platform does', function (): void {
        // Checked live: 279 letters and one emoji is refused on DoorDash as "Your reply has 281".
        $review = Reviews::make(maxLength: 280);

        expect($this->policy->length(str_repeat('a', 279).'😀'))->toBe(281)
            ->and($this->policy->check($review, str_repeat('a', 279).'😀')->violation)->toBe(PolicyViolation::TooLong)
            ->and($this->policy->check($review, str_repeat('a', 278).'😀')->isAllowed())->toBeTrue();
    });

    it('counts an accented letter as one, not as its bytes', function (): void {
        // Checked live: 280 times "č" (560 bytes) is accepted on DoorDash, 281 is refused.
        $review = Reviews::make(maxLength: 280);

        expect($this->policy->length(str_repeat('č', 280)))->toBe(280)
            ->and($this->policy->check($review, str_repeat('č', 280))->isAllowed())->toBeTrue()
            ->and($this->policy->check($review, str_repeat('č', 281))->violation)->toBe(PolicyViolation::TooLong);
    });

    it('counts a letter with a separate accent mark as two', function (): void {
        expect($this->policy->length("e\u{0301}"))->toBe(2);
    });

    it('counts a family emoji as eight', function (): void {
        expect($this->policy->length('👨‍👩‍👧'))->toBe(8);
    });
});

describe('too short', function (): void {
    it('refuses a reply under the site\'s minimum', function (): void {
        $verdict = $this->policy->check(Reviews::make(site: 'Optspot', minLength: 80, maxLength: 160), 'Thanks!');

        expect($verdict->violation)->toBe(PolicyViolation::TooShort)
            ->and($verdict->message)->toBe('Optspot needs at least 80 characters. This reply has 7.');
    });

    it('measures the minimum after trimming', function (): void {
        $review = Reviews::make(minLength: 10);

        expect($this->policy->check($review, 'Thanks    ')->violation)->toBe(PolicyViolation::TooShort);
    });
});

describe('link', function (): void {
    it('refuses a reply with a link and names it', function (): void {
        $verdict = $this->policy->check(Reviews::make(), 'Sorry, see www.tacotown.com for a refund');

        expect($verdict->violation)->toBe(PolicyViolation::ContainsLink)
            ->and($verdict->message)->toBe('Replies can\'t include links. Remove "www.tacotown.com".');
    });

    it('refuses links the platform itself would let through', function (string $text): void {
        expect($this->policy->check(Reviews::make(), $text)->violation)->toBe(PolicyViolation::ContainsLink);
    })->with(['See HTTPS://X.Y', 'visit WWW.Tacos']);

    it('accepts an e-mail address, as the platform does and as its own AI drafts contain', function (): void {
        expect($this->policy->check(Reviews::make(), 'Tell us more at hello@taco-town.example.')->isAllowed())->toBeTrue();
    });

    it('reports the length problem before the link when both are wrong', function (): void {
        expect($this->policy->check(Reviews::make(maxLength: 20), 'Please see www.tacotown.com now')->violation)->toBe(PolicyViolation::TooLong);
    });
});

describe('window closed', function (): void {
    it('refuses, with the number of days', function (): void {
        $verdict = $this->policy->check(Reviews::blocked(BlockReason::ReplyWindowClosed), 'Thank you.');

        expect($verdict->violation)->toBe(PolicyViolation::WindowClosed)
            ->and($verdict->violation->isFinal())->toBeTrue()
            ->and($verdict->violation->isFixableByEditing())->toBeFalse()
            ->and($verdict->message)->toBe('DoorDash accepts replies for 7 days after the review. This review is older than that.');
    });

    it('refuses even a perfect text', function (): void {
        expect($this->policy->check(Reviews::blocked(BlockReason::ReplyWindowClosed), 'Thank you.')->isAllowed())->toBeFalse();
    });

    it('reports the closed window, not the empty text, when both apply', function (): void {
        expect($this->policy->check(Reviews::blocked(BlockReason::ReplyWindowClosed), '')->violation)->toBe(PolicyViolation::WindowClosed);
    });

    it('is refused for the review alone, before any text exists', function (): void {
        expect($this->policy->forReview(Reviews::blocked(BlockReason::ReplyWindowClosed))->violation)->toBe(PolicyViolation::WindowClosed);
    });

    it('trusts the block reason even if can_reply still says yes', function (): void {
        // Seen live: the two fields of the API do not always agree.
        $review = Reviews::make(canReply: true, blockReason: BlockReason::ReplyWindowClosed);

        expect($this->policy->forReview($review)->violation)->toBe(PolicyViolation::WindowClosed);
    });
});

describe('already sent', function (): void {
    it('refuses a second reply on a one-reply site', function (): void {
        $review = Reviews::make(canReply: false, blockReason: BlockReason::ReplyAlreadySent, reply: Reviews::reply(ReplyStatus::Posted, 'First reply'));
        $verdict = $this->policy->check($review, 'A second, different reply.');

        expect($verdict->violation)->toBe(PolicyViolation::AlreadySent)
            ->and($verdict->violation->isFinal())->toBeTrue()
            ->and($verdict->message)->toBe('DoorDash allows one reply per review, and this review already has one.');
    });

    it('refuses while another reply is still being posted, because a second one would overwrite it', function (): void {
        // Seen live: the platform accepts a second save while the first is pending.
        $review = Reviews::make(reply: Reviews::reply(ReplyStatus::Pending, 'On its way'));
        $verdict = $this->policy->check($review, 'Another one');

        expect($verdict->violation)->toBe(PolicyViolation::ReplyInProgress)
            ->and($verdict->violation->isFinal())->toBeFalse()
            ->and($verdict->violation->isFixableByEditing())->toBeFalse();
    });

    it('refuses the same text as the posted reply, ignoring case and surrounding spaces', function (string $text): void {
        $review = Reviews::make(site: 'Google', reply: Reviews::reply(ReplyStatus::Posted, 'Thank you, Paige.'));

        expect($this->policy->check($review, $text)->violation)->toBe(PolicyViolation::SameAsCurrentReply);
    })->with(['Thank you, Paige.', '  thank you, paige.  ', 'THANK YOU, PAIGE.']);
});

describe('rejected and unavailable', function (): void {
    it('refuses when the site rejected a reply to this review', function (): void {
        $verdict = $this->policy->forReview(Reviews::blocked(BlockReason::ReplyRejected));

        expect($verdict->violation)->toBe(PolicyViolation::Rejected)
            ->and($verdict->violation->isFinal())->toBeTrue();
    });

    it('refuses when the site is not connected, although the reply rules say yes', function (): void {
        // Seen live before the owner gave permission: can_reply true, posting impossible.
        $review = Reviews::make(siteConnected: false, postingAvailable: false, postingUnavailableReason: 'Tripadvisor is not connected for posting at this location. Send the business owner a connection link.');
        $verdict = $this->policy->check($review, 'Thank you.');

        expect($verdict->violation)->toBe(PolicyViolation::SiteNotConnected)
            ->and($verdict->violation->isFinal())->toBeFalse()
            ->and($verdict->message)->toContain('not connected for posting');
    });

    it('refuses when the platform says posting is unavailable for another reason', function (): void {
        $verdict = $this->policy->forReview(Reviews::make(postingAvailable: false, postingUnavailableReason: 'no_store_plan'));

        expect($verdict->violation)->toBe(PolicyViolation::PostingUnavailable)
            ->and($verdict->message)->toBe('no_store_plan');
    });

    it('refuses when can_reply is false without any reason', function (): void {
        $verdict = $this->policy->forReview(Reviews::make(canReply: false));

        expect($verdict->violation)->toBe(PolicyViolation::PostingUnavailable)
            ->and($verdict->message)->toBe('DoorDash does not accept a reply to this review right now.');
    });

    it('reports the site\'s final refusal before the missing connection', function (): void {
        $review = Reviews::make(canReply: false, blockReason: BlockReason::ReplyWindowClosed, siteConnected: false);

        expect($this->policy->forReview($review)->violation)->toBe(PolicyViolation::WindowClosed);
    });
});

describe('normalising', function (): void {
    it('removes whitespace around the text and keeps it inside', function (): void {
        expect($this->policy->normalize("  \n Thank you,\n\nPaige. \t"))->toBe("Thank you,\n\nPaige.");
    });

    it('classifies every violation as exactly one kind', function (PolicyViolation $violation): void {
        expect($violation->isFinal() && $violation->isFixableByEditing())->toBeFalse();
    })->with(PolicyViolation::cases());
});
