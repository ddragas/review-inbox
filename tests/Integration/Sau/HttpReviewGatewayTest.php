<?php

declare(strict_types=1);

use App\Contracts\ReviewGateway;
use App\Domain\Data\ReviewQuery;
use App\Domain\Enums\AiTone;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\ReplyFault;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Enums\ReviewFilter;
use App\Exceptions\Sau\AccessDenied;
use App\Exceptions\Sau\DeleteNotAllowed;
use App\Exceptions\Sau\DuplicateReply;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\QuotaExceeded;
use App\Exceptions\Sau\RateLimited;
use App\Exceptions\Sau\ReplyBlocked;
use App\Exceptions\Sau\ReplyNeedsChanges;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\ReviewHasNoText;
use App\Exceptions\Sau\SauException;
use App\Exceptions\Sau\SiteNotConnected;
use App\Exceptions\Sau\Unauthenticated;
use App\Infrastructure\Sau\HttpReviewGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Fixtures in tests/Fixtures/sau are answers recorded from the sandbox on 2026-12-08.
 * Fixtures in tests/Fixtures/sau/spec are examples copied from openapi.json for the cases
 * the sandbox cannot produce (quota, rate limit, AI provider down, site not connected).
 */

const SAU_TEST_KEY = 'sau_sandbox_forkline_testkey';

/**
 * @return array<array-key, mixed>
 */
function sauFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/sau/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
}

function fakeSau(string $fixture, int $status = 200): void
{
    Http::fake(['*' => Http::response(sauFixture($fixture), $status)]);
}

function gateway(): ReviewGateway
{
    return app(ReviewGateway::class);
}

function caught(Closure $call): SauException
{
    try {
        $call();
    } catch (SauException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected the gateway to throw.');
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('services.sau.base_url', 'https://sau.test/');
    config()->set('services.sau.key', SAU_TEST_KEY);
});

it('is bound to the HTTP gateway', function (): void {
    expect(gateway())->toBeInstanceOf(HttpReviewGateway::class);
});

describe('verify token', function (): void {
    it('returns who the key belongs to and sends the key as a bearer header', function (): void {
        fakeSau('verify-token-200');

        $identity = gateway()->verifyToken();

        expect($identity->companyName)->toBe('Forkline (sample platform)')
            ->and($identity->role)->toBe('Owner')
            ->and($identity->locationCount)->toBe(6);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://sau.test/api/v3/verify-token'
            && $request->hasHeader('Authorization', 'Bearer '.SAU_TEST_KEY)
            && $request->hasHeader('Accept', 'application/json')
            && $request->hasHeader('User-Agent', 'ReviewInbox/1.0'));
    });

    it('reports a rejected key', function (): void {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        expect(fn () => gateway()->verifyToken())->toThrow(Unauthenticated::class, 'Unauthenticated.');
    });

    it('refuses to call anything when the key is not configured', function (): void {
        config()->set('services.sau.key', '');
        Http::fake();

        expect(fn () => gateway()->verifyToken())->toThrow(Unauthenticated::class);
        Http::assertNothingSent();
    });
});

describe('list locations', function (): void {
    it('uses the location name, not the account name', function (): void {
        fakeSau('store-list-200');

        $locations = gateway()->listLocations();

        expect($locations)->toHaveCount(6)
            ->and($locations[0]->id)->toBe(920001)
            ->and($locations[0]->name)->toBe('Harbor Table - Little Italy')
            ->and($locations[0]->accountName)->toBe('Harbor Table Group')
            ->and($locations[5]->name)->toBe('Taco Town - Main');
    });

    it('follows the pages to the end', function (): void {
        $page = sauFixture('store-list-200');
        $page['meta']['last_page'] = 2;
        Http::fake(['*' => Http::sequence()->push($page)->push(sauFixture('store-list-200'))]);

        expect(gateway()->listLocations())->toHaveCount(12);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'page=2'));
    });
});

describe('list reviews', function (): void {
    it('maps a page of reviews with their site, rules and paging', function (): void {
        fakeSau('feed-taco-town');

        $page = gateway()->listReviews(new ReviewQuery(985007, perPage: 100));

        expect($page->total)->toBe(20)
            ->and($page->perPage)->toBe(100)
            ->and($page->lastPage)->toBe(1)
            ->and($page->reviews)->toHaveCount(20);

        $review = $page->reviews[0];

        expect($review->id)->toBe(9600029)
            ->and($review->locationId)->toBe(985007)
            ->and($review->site->name)->toBe('Tripadvisor')
            ->and($review->site->slug)->toBe('tripadvisor')
            ->and($review->reviewer)->toBe('Riley K.')
            ->and($review->rating)->toBe(3)
            ->and($review->text)->toStartWith('Average for the area')
            ->and($review->reviewedAt?->toIso8601String())->toBe('2026-12-07T09:30:42+00:00')
            ->and($review->rules->maxLength)->toBe(1000)
            ->and($review->rules->replyWindowDays)->toBeNull()
            ->and($review->siteConnected)->toBeTrue()
            ->and($review->reply)->toBeNull()
            ->and($review->canBeAnswered())->toBeTrue();
    });

    it('marks reviews past the reply window as not answerable, whatever response_capabilities says', function (): void {
        fakeSau('feed-taco-town');

        $closed = array_values(array_filter(
            gateway()->listReviews(new ReviewQuery(985007, perPage: 100))->reviews,
            fn ($review): bool => $review->rules->blockReason === BlockReason::ReplyWindowClosed,
        ));

        expect($closed)->toHaveCount(2)
            ->and($closed[0]->postingAvailable)->toBeTrue()
            ->and($closed[0]->canBeAnswered())->toBeFalse();
    });

    it('does not offer a reply when the API says posting is unavailable', function (): void {
        $feed = sauFixture('feed-taco-town');
        $feed['data'][0]['response_capabilities'] = ['manual' => false, 'ai' => true, 'reason' => 'Tripadvisor is not connected for posting at this location. Send the business owner a connection link.'];
        $feed['data'][0]['store_reviewsite']['is_connected'] = false;
        Http::fake(['*' => Http::response($feed)]);

        $review = gateway()->listReviews(new ReviewQuery(985007))->reviews[0];

        expect($review->rules->canReply)->toBeTrue()
            ->and($review->canBeAnswered())->toBeFalse()
            ->and($review->postingUnavailableReason)->toContain('not connected');
    });

    it('sends the filters and always sends limit and page', function (): void {
        fakeSau('feed-200-filtered');

        $page = gateway()->listReviews(new ReviewQuery(
            locationId: 985007,
            filter: ReviewFilter::AwaitingResponse,
            siteId: 85,
            ratings: [1, 2],
            search: 'cold',
            page: 2,
            perPage: 10,
        ));

        expect($page->total)->toBe(3);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://sau.test/api/v3/partner/report/review-response/feed'
            && $request->data() === [
                'store_id' => 985007,
                'status' => 'awaiting_response',
                'review_site_id' => 85,
                'rating' => [1, 2],
                'search' => 'cold',
                'sort_field' => 'review_date',
                'sort_by' => 'desc',
                'limit' => 10,
                'page' => 2,
            ]);
    });

    it('leaves out filters that are not set', function (): void {
        fakeSau('feed-200-filtered');

        gateway()->listReviews(new ReviewQuery(985007));

        Http::assertSent(fn (Request $request): bool => array_keys($request->data()) === ['store_id', 'sort_field', 'sort_by', 'limit', 'page']);
    });

    it('reports a location outside the key\'s reach with the field errors', function (): void {
        fakeSau('feed-422-foreign-store', 422);

        $exception = caught(fn () => gateway()->listReviews(new ReviewQuery(3007)));

        expect($exception)->toBeInstanceOf(RequestRejected::class)
            ->and($exception->getMessage())->toContain('does not belong to your company hierarchy')
            ->and($exception->fieldErrors)->toHaveKey('store_id');
    });

    it('rejects a page size the API would refuse before calling it', function (): void {
        expect(fn () => new ReviewQuery(985007, perPage: 500))->toThrow(InvalidArgumentException::class);
    });
});

describe('get review', function (): void {
    it('maps a review without a reply', function (): void {
        fakeSau('review-get-200');

        $review = gateway()->getReview(9600017);

        expect($review->id)->toBe(9600017)
            ->and($review->site->name)->toBe('DoorDash')
            ->and($review->rules->maxLength)->toBe(280)
            ->and($review->rules->replyWindowDays)->toBe(7)
            ->and($review->reply)->toBeNull();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://sau.test/api/v3/response/get/review?review_id=9600017');
    });

    it('maps a reply that is still being posted', function (): void {
        fakeSau('review-get-200-pending');

        $reply = gateway()->getReview(9600034)->reply;

        expect($reply?->id)->toBe(8800038)
            ->and($reply?->status)->toBe(ReplyStatus::Pending)
            ->and($reply?->status->isFinal())->toBeFalse()
            ->and($reply?->text)->toBe('We are sorry about the spill, Paige. We have changed how we seal soups.')
            ->and($reply?->failureReason)->toBeNull();
    });

    it('maps a posted reply and the rule that now blocks a second one', function (): void {
        fakeSau('review-get-200-complete');

        $review = gateway()->getReview(9600034);

        expect($review->reply?->status)->toBe(ReplyStatus::Posted)
            ->and($review->rules->canReply)->toBeFalse()
            ->and($review->rules->canDelete)->toBeFalse()
            ->and($review->rules->blockReason)->toBe(BlockReason::ReplyAlreadySent);
    });

    it('maps a reply the site refused, with the reason', function (): void {
        fakeSau('review-get-200-error');

        $reply = gateway()->getReview(9600035)->reply;

        expect($reply?->status)->toBe(ReplyStatus::Failed)
            ->and($reply?->rawStatus)->toBe('error')
            ->and($reply?->failureReason)->toBe('Google rejected the reply. (Sandbox test value.)');
    });

    it('treats an unknown status such as login_error as failed', function (): void {
        $body = sauFixture('review-get-200-pending');
        $body['data']['response']['status'] = 'login_error';
        Http::fake(['*' => Http::response($body)]);

        $reply = gateway()->getReview(9600034)->reply;

        expect($reply?->status)->toBe(ReplyStatus::Failed)
            ->and($reply?->failureReason)->toContain('login_error');
    });

    it('reports an unknown review', function (): void {
        fakeSau('review-get-422-missing', 422);

        expect(fn () => gateway()->getReview(1))->toThrow(RequestRejected::class, 'The selected review id is invalid.');
    });
});

describe('draft AI reply', function (): void {
    it('returns the draft and what is left of the allowance', function (): void {
        fakeSau('ai-draft-200');

        $draft = gateway()->draftAiReply(920001, 9600034, AiTone::Apologetic, 'Mention the manager');

        expect($draft->id)->toBe(990036)
            ->and($draft->text)->toStartWith("Paige, we're sorry")
            ->and($draft->remaining)->toBe(496)
            ->and($draft->billedAsOverage)->toBeFalse();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sau.test/api/v3/account/generate-ai-response'
            && $request->data() === ['store_id' => 920001, 'review_id' => 9600034, 'tone' => 'apologetic', 'owner_instructions' => 'Mention the manager']);
    });

    it('reports a review without text', function (): void {
        fakeSau('ai-draft-422-no-text', 422);

        expect(fn () => gateway()->draftAiReply(920001, 9300198))->toThrow(ReviewHasNoText::class, 'has no text');
    });

    it('reports a review that belongs to another location as a rejected request', function (): void {
        fakeSau('ai-draft-422-wrong-store', 422);

        expect(fn () => gateway()->draftAiReply(985007, 9600034))->toThrow(RequestRejected::class);
    });

    it('reports a used-up AI allowance, which the API sends as 403', function (): void {
        fakeSau('spec/ai-403-quota', 403);

        expect(fn () => gateway()->draftAiReply(920001, 9600034))->toThrow(QuotaExceeded::class, 'Limit reached');
    });

    it('reports the rate limit', function (): void {
        fakeSau('spec/ai-429-rate-limited', 429);

        expect(fn () => gateway()->draftAiReply(920001, 9600034))->toThrow(RateLimited::class);
    });

    it('reports an AI provider outage', function (int $status): void {
        fakeSau('spec/ai-502-provider', $status);

        expect(fn () => gateway()->draftAiReply(920001, 9600034))->toThrow(GatewayUnavailable::class);
    })->with([500, 502, 504]);
});

describe('post reply', function (): void {
    it('queues the reply with the AI draft it came from', function (): void {
        fakeSau('save-200');

        gateway()->postReply(9600034, 'We are sorry about the spill, Paige.', 990036);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://sau.test/api/v3/response/save'
            && $request->data() === ['review_id' => 9600034, 'response' => 'We are sorry about the spill, Paige.', 'ai_response_id' => 990036]);
    });

    it('leaves out the AI draft id for a hand-written reply', function (): void {
        fakeSau('save-200');

        gateway()->postReply(9600034, 'Thank you.');

        Http::assertSent(fn (Request $request): bool => $request->data() === ['review_id' => 9600034, 'response' => 'Thank you.']);
    });

    it('reports text that can be fixed', function (string $fixture, ReplyFault $fault): void {
        fakeSau($fixture, 422);

        $exception = caught(fn () => gateway()->postReply(9600034, 'text'));

        expect($exception)->toBeInstanceOf(ReplyNeedsChanges::class)
            ->and($exception->fault)->toBe($fault)
            ->and($exception->getMessage())->not->toBeEmpty();
    })->with([
        'too long' => ['save-422-too-long', ReplyFault::TooLong],
        'contains a link' => ['save-422-link', ReplyFault::ContainsLink],
    ]);

    it('reports text that is too short', function (): void {
        $body = sauFixture('save-422-too-long');
        $body['errors']['reply_rule']['code'] = 'response_too_short';
        Http::fake(['*' => Http::response($body, 422)]);

        $exception = caught(fn () => gateway()->postReply(9600034, 'Hi'));

        expect($exception)->toBeInstanceOf(ReplyNeedsChanges::class)
            ->and($exception->fault)->toBe(ReplyFault::TooShort);
    });

    it('reports a reply the site no longer accepts', function (string $fixture, BlockReason $reason): void {
        fakeSau($fixture, 422);

        $exception = caught(fn () => gateway()->postReply(9600034, 'text'));

        expect($exception)->toBeInstanceOf(ReplyBlocked::class)
            ->and($exception->reason)->toBe($reason);
    })->with([
        'window closed' => ['save-422-window-closed', BlockReason::ReplyWindowClosed],
        'already sent' => ['save-422-already-sent', BlockReason::ReplyAlreadySent],
    ]);

    it('reports a reply the site rejected', function (): void {
        $body = sauFixture('save-422-already-sent');
        $body['errors']['reply_rule']['code'] = 'reply_rejected';
        Http::fake(['*' => Http::response($body, 422)]);

        $exception = caught(fn () => gateway()->postReply(9600034, 'text'));

        expect($exception)->toBeInstanceOf(ReplyBlocked::class)
            ->and($exception->reason)->toBe(BlockReason::ReplyRejected);
    });

    it('reports the same text as the current reply, where the API sends errors as a plain string', function (): void {
        fakeSau('save-400-same-text', 400);

        expect(fn () => gateway()->postReply(9600034, 'same'))
            ->toThrow(DuplicateReply::class, 'Your response is the same as the current reply.');
    });

    it('reports a site that is not connected for posting', function (string $fixture): void {
        fakeSau($fixture, 422);

        expect(fn () => gateway()->postReply(9600034, 'text'))->toThrow(SiteNotConnected::class);
    })->with(['spec/save-422-not-connected', 'spec/save-422-posting-unavailable']);

    it('reports a used-up reply allowance', function (): void {
        fakeSau('spec/save-402-quota', 402);

        expect(fn () => gateway()->postReply(9600034, 'text'))->toThrow(QuotaExceeded::class, 'Limit reached');
    });

    it('reports a review the key may not answer', function (): void {
        fakeSau('spec/save-403-denied', 403);

        expect(fn () => gateway()->postReply(9600034, 'text'))->toThrow(AccessDenied::class);
    });

    it('reports an empty reply as a rejected request', function (): void {
        fakeSau('save-422-empty', 422);

        $exception = caught(fn () => gateway()->postReply(9600034, ''));

        expect($exception)->toBeInstanceOf(RequestRejected::class)
            ->and($exception->fieldErrors)->toBe(['response' => ['The response field is required.']]);
    });
});

describe('delete reply', function (): void {
    it('removes a reply', function (): void {
        fakeSau('delete-200');

        gateway()->deleteReply(8800039);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://sau.test/api/v3/response/delete?response_id=8800039');
    });

    it('reports a site that does not allow deleting', function (): void {
        fakeSau('delete-422-not-allowed', 422);

        expect(fn () => gateway()->deleteReply(8800038))
            ->toThrow(DeleteNotAllowed::class, "DoorDash doesn't allow a sent reply to be deleted.");
    });

    it('reports an unknown reply', function (): void {
        fakeSau('delete-422-missing', 422);

        expect(fn () => gateway()->deleteReply(1))->toThrow(RequestRejected::class);
    });
});

describe('failures outside the API contract', function (): void {
    it('reports a timeout or refused connection without leaking the request', function (): void {
        Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://sau.test with Bearer '.SAU_TEST_KEY));

        $exception = caught(fn () => gateway()->verifyToken());

        expect($exception)->toBeInstanceOf(GatewayUnavailable::class)
            ->and($exception->getMessage())->not->toContain(SAU_TEST_KEY);
    });

    it('reports a non-JSON error page, such as a Cloudflare block', function (): void {
        Http::fake(['*' => Http::response('<html>error code: 1010</html>', 403, ['Content-Type' => 'text/html'])]);

        expect(fn () => gateway()->listLocations())->toThrow(AccessDenied::class, 'HTTP 403');
    });

    it('reports a successful answer that is not JSON', function (): void {
        Http::fake(['*' => Http::response('<html>maintenance</html>', 200)]);

        expect(fn () => gateway()->verifyToken())->toThrow(GatewayUnavailable::class);
    });

    it('reports an answer with an unknown shape', function (): void {
        Http::fake(['*' => Http::response(['data' => ['unexpected' => true]])]);

        expect(fn () => gateway()->verifyToken())->toThrow(GatewayUnavailable::class, 'response.data.user');
    });

    it('never puts the key into an exception', function (): void {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $exception = caught(fn () => gateway()->verifyToken());

        expect($exception->getMessage().$exception->getTraceAsString())->not->toContain(SAU_TEST_KEY);
    });
});
