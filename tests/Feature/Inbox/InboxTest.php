<?php

declare(strict_types=1);

use App\Contracts\ReviewGateway;
use App\Domain\Data\Review;
use App\Domain\Data\ReviewSite;
use App\Domain\Data\SiteConnection;
use App\Domain\Enums\AiTone;
use App\Domain\Enums\BlockReason;
use App\Domain\Enums\DraftStatus;
use App\Domain\Enums\ReplyFault;
use App\Domain\Enums\ReplyStatus;
use App\Domain\Enums\ReviewFilter;
use App\Exceptions\Sau\GatewayUnavailable;
use App\Exceptions\Sau\QuotaExceeded;
use App\Exceptions\Sau\ReplyBlocked;
use App\Exceptions\Sau\ReplyNeedsChanges;
use App\Exceptions\Sau\ReviewHasNoText;
use App\Exceptions\Sau\Unauthenticated;
use App\Jobs\CheckReplyStatus;
use App\Jobs\SendApprovedReply;
use App\Models\AuditRecord;
use App\Models\ReplyDraftRecord;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeReviewGateway;
use Tests\Support\Reviews;

/*
 * HTTP through the whole application: routes, FormRequests, controllers, services, repositories
 * on PostgreSQL and the queue jobs. Only the review platform is replaced, by an in-memory one.
 */

const TEXT = 'Sorry about that, Paige. We have changed how we seal soups.';

beforeEach(function (): void {
    config()->set('services.sau.store_id', 985007);

    $this->gateway = (new FakeReviewGateway)->with(
        Reviews::make(id: 100),
        Reviews::blocked(BlockReason::ReplyWindowClosed, id: 101),
        Reviews::make(id: 102, site: 'Google', maxLength: 4096, windowDays: null, text: ''),
    );
    $this->gateway->sites = [
        new SiteConnection(85, 'DoorDash', true, null, null),
        new SiteConnection(44, 'Google', true, null, null),
    ];
    $this->app->instance(ReviewGateway::class, $this->gateway);

    $this->user = User::factory()->create(['name' => 'Dana Approver']);
    $this->draftFor = function (int $reviewId = 100, string $text = TEXT): ReplyDraftRecord {
        $this->actingAs($this->user)->put("/inbox/reviews/{$reviewId}/draft", ['body' => $text]);

        return ReplyDraftRecord::query()->where('review_id', $reviewId)->firstOrFail();
    };
});

describe('access', function (): void {
    it('sends guests to the login page', function (string $method, string $url): void {
        $this->call($method, $url)->assertRedirect(route('login'));
    })->with([
        ['GET', '/inbox'],
        ['GET', '/inbox/reviews/100'],
        ['POST', '/inbox/reviews/100/ai-draft'],
        ['PUT', '/inbox/reviews/100/draft'],
        ['POST', '/inbox/drafts/1/approval'],
        ['POST', '/inbox/drafts/1/status'],
    ]);

    it('posts nothing for a guest', function (): void {
        Queue::fake();

        $this->post('/inbox/drafts/1/approval', ['body' => TEXT]);

        Queue::assertNothingPushed();
        expect($this->gateway->posted)->toBe([]);
    });

    it('requires a verified e-mail address', function (): void {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/inbox')
            ->assertRedirect(route('verification.notice'));
    });
});

describe('list', function (): void {
    it('shows the reviews with site, rating, reply state and whether a reply is possible', function (): void {
        $this->actingAs($this->user)->get('/inbox')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Index')
            ->where('reviews.total', 3)
            ->has('reviews.items', 3)
            ->where('reviews.items.0.id', 100)
            ->where('reviews.items.0.site.name', 'DoorDash')
            ->where('reviews.items.0.rating', 2)
            ->where('reviews.items.0.state', 'awaiting')
            ->where('reviews.items.0.blocked_message', null)
            ->where('reviews.items.1.state', 'cannot_reply')
            ->where('reviews.items.1.blocked_message', 'DoorDash accepts replies for 7 days after the review. This review is older than that.')
            ->where('reviews.items.2.excerpt', '')
            ->where('selected', null)
            ->has('sites', 2)
            ->where('tones', array_column(AiTone::cases(), 'value')));
    });

    it('sends only what a list row shows, with a shortened text', function (): void {
        $this->gateway->with(Reviews::make(id: 100, text: str_repeat('Long review. ', 40)));
        ($this->draftFor)(100);

        $this->actingAs($this->user)->get('/inbox')->assertInertia(fn (Assert $page) => $page
            ->where('reviews.items.0', fn ($row) => collect($row)->keys()->sort()->values()->all() === [
                'blocked_message', 'excerpt', 'id', 'rating', 'reviewed_at', 'reviewer', 'site', 'state',
            ] && mb_strlen($row['excerpt']) <= 163));
    });

    it('searches the list without loading the opened review or the sites again', function (): void {
        $version = $this->actingAs($this->user)->get('/inbox/reviews/100')->viewData('page')['version'];
        $this->gateway->getReviewCalls = 0;
        $this->gateway->listSitesCalls = 0;
        $this->gateway->queries = [];

        $this->actingAs($this->user)->get('/inbox/reviews/100?search=soup', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'inbox/Index',
            'X-Inertia-Partial-Data' => 'reviews,filters',
        ])->assertOk()
            ->assertJsonPath('props.filters.search', 'soup')
            ->assertJsonStructure(['props' => ['reviews' => ['items', 'total']]])
            ->assertJsonMissingPath('props.selected')
            ->assertJsonMissingPath('props.sites');

        expect($this->gateway->getReviewCalls)->toBe(0)
            ->and($this->gateway->listSitesCalls)->toBe(0)
            ->and($this->gateway->queries)->toHaveCount(1);
    });

    it('shows our draft state in the list', function (): void {
        ($this->draftFor)(100);

        $this->actingAs($this->user)->get('/inbox')->assertInertia(fn (Assert $page) => $page
            ->where('reviews.items.0.state', 'draft'));
    });

    it('shows a reply that was written on the site itself', function (): void {
        $this->gateway->with(Reviews::make(id: 100, canReply: false, blockReason: BlockReason::ReplyAlreadySent, reply: Reviews::reply(ReplyStatus::Posted, 'Written on DoorDash')));

        $this->actingAs($this->user)->get('/inbox')->assertInertia(fn (Assert $page) => $page
            ->where('reviews.items.0.state', 'replied'));
    });

    it('passes the filters to the review platform for the configured location', function (): void {
        $this->actingAs($this->user)
            ->get('/inbox?state=awaiting_response&site=85&rating=2&search=cold&page=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.state', 'awaiting_response')
                ->where('filters.site', '85')
                ->where('filters.search', 'cold'));

        $query = $this->gateway->queries[0];

        expect($query->locationId)->toBe(985007)
            ->and($query->filter)->toBe(ReviewFilter::AwaitingResponse)
            ->and($query->siteId)->toBe(85)
            ->and($query->ratings)->toBe([2])
            ->and($query->search)->toBe('cold');
    });

    it('filters to reviews that can be answered now, which the platform cannot do itself', function (): void {
        $this->actingAs($this->user)->get('/inbox?answerable=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('reviews.total', 2)
            ->has('reviews.items', 2)
            ->where('reviews.items.0.id', 100)
            ->where('reviews.items.1.id', 102));

        expect($this->gateway->queries[0]->filter)->toBe(ReviewFilter::AwaitingResponse)
            ->and($this->gateway->queries[0]->perPage)->toBe(100);
    });

    it('pages the list', function (): void {
        $this->gateway->with(...array_map(fn (int $id) => Reviews::make(id: $id), range(200, 224)));

        $this->actingAs($this->user)->get('/inbox?page=2')->assertInertia(fn (Assert $page) => $page
            ->where('reviews.total', 28)
            ->where('reviews.page', 2)
            ->where('reviews.last_page', 2)
            ->has('reviews.items', 8));
    });

    it('shows an empty list', function (): void {
        $this->app->instance(ReviewGateway::class, new FakeReviewGateway);

        $this->actingAs($this->user)->get('/inbox')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('reviews.total', 0)
            ->has('reviews.items', 0));
    });

    it('rejects filter values that make no sense', function (array $query, string $field): void {
        $this->actingAs($this->user)->get('/inbox?'.http_build_query($query))->assertSessionHasErrors($field);
    })->with([
        [['state' => 'nope'], 'state'],
        [['rating' => 9], 'rating'],
        [['site' => 'abc'], 'site'],
        [['page' => 0], 'page'],
    ]);

    it('warns when a site is not connected for posting', function (): void {
        $this->gateway->sites = [new SiteConnection(8, 'Tripadvisor', false, 'Tripadvisor is not connected for posting.', 'https://connect.test/x')];

        $this->actingAs($this->user)->get('/inbox')->assertInertia(fn (Assert $page) => $page
            ->where('sites.0.posting_active', false)
            ->where('sites.0.problem', 'Tripadvisor is not connected for posting.')
            ->where('sites.0.connect_url', 'https://connect.test/x'));
    });

    it('explains a rejected API key instead of failing', function (): void {
        $this->gateway->failOn('listReviews', new Unauthenticated('Unauthenticated.', 401));

        $this->actingAs($this->user)->get('/inbox')->assertStatus(503)->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Unavailable')
            ->where('reason', 'key')
            ->where('message', 'The review platform did not accept the API key. Check SAU_API_KEY and SAU_BASE_URL.'));
    });

    it('explains a platform outage instead of failing', function (): void {
        $this->gateway->failOn('listReviews', new GatewayUnavailable('The review platform could not be reached. Try again in a moment.'));

        $this->actingAs($this->user)->get('/inbox')->assertStatus(503)->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Unavailable')
            ->where('reason', 'outage'));
    });

    it('never puts the API key on the page', function (): void {
        config()->set('services.sau.key', 'sau_sandbox_forkline_secret');

        $this->actingAs($this->user)->get('/inbox')->assertDontSee('sau_sandbox_forkline_secret');
    });
});

describe('detail', function (): void {
    it('opens a review next to the list, with its rules, draft and history', function (): void {
        ($this->draftFor)(100);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Index')
            ->has('reviews.items', 3)
            ->where('selected.id', 100)
            ->where('selected.rules.max_length', 280)
            ->where('selected.rules.reply_window_days', 7)
            ->where('selected.draft.body', TEXT)
            ->where('selected.draft.status', 'draft')
            ->where('selected.draft.is_editable', true)
            ->has('selected.history', 1)
            ->where('selected.history.0.event', 'manually_drafted')
            ->where('selected.history.0.by', 'Dana Approver'));
    });

    it('opens a blocked review with the reason', function (): void {
        $this->actingAs($this->user)->get('/inbox/reviews/101')->assertInertia(fn (Assert $page) => $page
            ->where('selected.can_reply.allowed', false)
            ->where('selected.can_reply.code', 'reply_window_closed')
            ->where('selected.draft', null));
    });

    it('sends review text as data, so the page escapes it', function (): void {
        $this->gateway->with(Reviews::make(id: 100, text: '<script>alert(1)</script><img src=x onerror=alert(2)>'));

        $response = $this->actingAs($this->user)->get('/inbox/reviews/100');

        $response->assertInertia(fn (Assert $page) => $page->where('selected.text', '<script>alert(1)</script><img src=x onerror=alert(2)>'));
        expect($response->getContent())->not->toContain('<script>alert(1)</script>')
            ->and($response->getContent())->not->toContain('<img src=x onerror');
    });

    it('answers 404 for a review that does not exist', function (): void {
        $this->actingAs($this->user)->get('/inbox/reviews/999')->assertNotFound();
    });

    it('answers 404 for a review of another location the key can also reach', function (): void {
        config()->set('services.sau.store_id', 920001);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertNotFound();
    });

    it('answers 404 for an id that is not a number', function (): void {
        $this->actingAs($this->user)->get('/inbox/reviews/abc')->assertNotFound();
    });
});

describe('AI draft', function (): void {
    it('creates a draft from the AI and posts nothing', function (): void {
        Queue::fake();

        $this->actingAs($this->user)
            ->from('/inbox/reviews/100')
            ->post('/inbox/reviews/100/ai-draft', ['tone' => 'apologetic', 'instructions' => 'Mention Marco'])
            ->assertRedirect('/inbox/reviews/100')
            ->assertSessionHasNoErrors();

        $draft = ReplyDraftRecord::query()->where('review_id', 100)->firstOrFail();

        expect($draft->status)->toBe(DraftStatus::Draft)
            ->and($draft->body)->toBe('Thank you for your feedback. We will do better.')
            ->and($draft->ai_draft_id)->toBe(7001)
            ->and($this->gateway->aiRequests[0]['tone'])->toBe(AiTone::Apologetic)
            ->and($this->gateway->aiRequests[0]['instructions'])->toBe('Mention Marco')
            ->and($this->gateway->posted)->toBe([]);
        Queue::assertNothingPushed();
    });

    it('uses the professional tone when none is given', function (): void {
        $this->actingAs($this->user)->post('/inbox/reviews/100/ai-draft');

        expect($this->gateway->aiRequests[0]['tone'])->toBe(AiTone::Professional);
    });

    it('rejects an unknown tone, which the platform itself would accept', function (): void {
        $this->actingAs($this->user)->post('/inbox/reviews/100/ai-draft', ['tone' => 'angry'])->assertSessionHasErrors('tone');

        expect($this->gateway->aiRequests)->toBe([]);
    });

    it('tells the person why there is no AI draft and leaves the manual way open', function (Throwable $failure, string $message): void {
        $this->gateway->failOn('draftAiReply', $failure);

        $this->actingAs($this->user)
            ->from('/inbox/reviews/100')
            ->post('/inbox/reviews/100/ai-draft')
            ->assertRedirect('/inbox/reviews/100')
            ->assertSessionHasErrors(['reply' => $message]);

        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => 'Written by hand.'])->assertSessionHasNoErrors();

        expect(ReplyDraftRecord::query()->where('review_id', 100)->value('body'))->toBe('Written by hand.');
    })->with([
        'review without text' => [new ReviewHasNoText('This DoorDash review has no text, so no AI draft can be written. Write the reply by hand.', 422), 'This DoorDash review has no text, so no AI draft can be written. Write the reply by hand.'],
        'allowance used up' => [new QuotaExceeded("Limit reached for 'AI Responses': 50 of 50 units consumed this period.", 403), "Limit reached for 'AI Responses': 50 of 50 units consumed this period."],
        'provider down' => [new GatewayUnavailable('AI response provider is currently unreachable.', 504), 'AI response provider is currently unreachable.'],
    ]);

    it('refuses an AI draft for a review past its window', function (): void {
        $this->actingAs($this->user)->post('/inbox/reviews/101/ai-draft')->assertSessionHasErrors('reply');

        expect($this->gateway->aiRequests)->toBe([])
            ->and(ReplyDraftRecord::query()->count())->toBe(0);
    });
});

describe('save draft', function (): void {
    it('saves text and records who wrote it', function (): void {
        $this->actingAs($this->user)
            ->from('/inbox/reviews/100')
            ->put('/inbox/reviews/100/draft', ['body' => '  '.TEXT.'  '])
            ->assertRedirect('/inbox/reviews/100')
            ->assertSessionHasNoErrors();

        $draft = ReplyDraftRecord::query()->where('review_id', 100)->firstOrFail();

        expect($draft->body)->toBe(TEXT)
            ->and(AuditRecord::query()->where('reply_draft_id', $draft->id)->value('user_id'))->toBe($this->user->id);
    });

    it('refuses empty and whitespace-only text', function (mixed $body): void {
        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => $body])->assertSessionHasErrors(['body' => 'The reply is empty. Write something before saving.']);

        expect(ReplyDraftRecord::query()->count())->toBe(0);
    })->with(['', '   ', "\n\t ", null]);

    it('refuses text far beyond any site limit', function (): void {
        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
    });

    it('saves text that is too long for the site as work in progress', function (): void {
        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => str_repeat('a', 300)])->assertSessionHasNoErrors();
    });

    it('refuses a draft for a review past its window, with the reason', function (): void {
        $this->actingAs($this->user)->put('/inbox/reviews/101/draft', ['body' => TEXT])
            ->assertSessionHasErrors(['reply' => 'DoorDash accepts replies for 7 days after the review. This review is older than that.']);
    });

    it('refuses to change a reply after it was approved', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();
        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => 'Changed my mind'])
            ->assertSessionHasErrors(['reply' => 'This reply is approved and is being posted. It can no longer be changed.']);

        expect($draft->refresh()->body)->toBe(TEXT);
    });
});

describe('approve', function (): void {
    it('queues exactly one send and records who approved', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)
            ->from('/inbox/reviews/100')
            ->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])
            ->assertRedirect('/inbox/reviews/100')
            ->assertSessionHasNoErrors();

        $draft->refresh();

        expect($draft->status)->toBe(DraftStatus::Approved)
            ->and($draft->approved_by)->toBe($this->user->id)
            ->and($draft->approved_at)->not->toBeNull()
            ->and($this->gateway->posted)->toBe([]);
        Queue::assertPushed(SendApprovedReply::class, 1);
        Queue::assertPushed(fn (SendApprovedReply $job): bool => $job->draftId === $draft->id && $job->tries === 1);
    });

    it('queues one send when Approve is clicked twice', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])->assertSessionHasNoErrors();

        Queue::assertPushed(SendApprovedReply::class, 1);
        expect(AuditRecord::query()->where('event', 'approved')->count())->toBe(1);
    });

    it('posts the reply and shows it as posted once the site confirms', function (): void {
        $this->gateway->repliesBecome = ReplyStatus::Posted;
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        expect($this->gateway->posted)->toBe([['reviewId' => 100, 'text' => TEXT, 'aiDraftId' => null]])
            ->and($draft->refresh()->status)->toBe(DraftStatus::Posted)
            ->and($draft->remote_reply_id)->toBe(8800038);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.state', 'posted')
            ->where('selected.draft.status', 'posted')
            ->where('selected.draft.is_editable', false)
            ->where('selected.history.3.event', 'posted')
            ->where('selected.history.1.event', 'approved')
            ->where('selected.history.1.by', 'Dana Approver')
            ->where('selected.history.2.by', 'System'));
    });

    it('shows the site\'s reason when it rejects the reply after accepting it (TEST_FAIL)', function (): void {
        $this->gateway->repliesBecome = ReplyStatus::Failed;
        $draft = ($this->draftFor)(100, 'TEST_FAIL thank you');

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => 'TEST_FAIL thank you']);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'failed')
            ->where('selected.draft.is_editable', true)
            ->where('selected.draft.problem_message', 'Google rejected the reply. (Sandbox test value.)'));
    });

    it('hands the text back when the site refuses it for a rule', function (): void {
        $this->gateway->failOn('postReply', ReplyNeedsChanges::because(ReplyFault::ContainsLink, "Replies can't include links.", 422));
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'needs_changes')
            ->where('selected.draft.problem_code', 'response_contains_link')
            ->where('selected.draft.problem_message', "Replies can't include links.")
            ->where('selected.draft.is_editable', true));
    });

    it('blocks the draft when the window closed between writing and the site receiving it', function (): void {
        $this->gateway->failOn('postReply', ReplyBlocked::because(BlockReason::ReplyWindowClosed, 'DoorDash accepts replies for 7 days after the review. This review is older than that.', 422));
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'blocked')
            ->where('selected.draft.is_final', true)
            ->where('selected.draft.is_editable', false)
            ->where('selected.draft.problem_code', 'reply_window_closed'));
    });

    it('blocks without sending when the window closed after the draft was written', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();
        $this->gateway->with(Reviews::blocked(BlockReason::ReplyWindowClosed, id: 100));

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])->assertSessionHasNoErrors();

        expect($draft->refresh()->status)->toBe(DraftStatus::Blocked);
        Queue::assertNothingPushed();
    });

    it('refuses text that breaks a rule, with the reason, and sends nothing', function (string $text, string $message): void {
        Queue::fake();
        $draft = ($this->draftFor)(100, $text);

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => $text])
            ->assertSessionHasErrors(['reply' => $message]);

        expect($draft->refresh()->status)->toBe(DraftStatus::Draft);
        Queue::assertNothingPushed();
    })->with([
        'too long' => [str_repeat('a', 281), 'DoorDash allows up to 280 characters. This reply has 281.'],
        'link' => ['See www.tacotown.com for a refund', 'Replies can\'t include links. Remove "www.tacotown.com".'],
    ]);

    it('refuses when the text on the screen is not the saved text', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => 'Something else entirely'])
            ->assertSessionHasErrors(['reply' => 'The text was changed after you opened it. Read the current text and approve again.']);

        Queue::assertNothingPushed();
    });

    it('refuses an approval without text', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => '   '])->assertSessionHasErrors('body');

        Queue::assertNothingPushed();
    });

    it('answers 404 for a draft that does not exist', function (): void {
        $this->actingAs($this->user)->post('/inbox/drafts/999/approval', ['body' => TEXT])->assertNotFound();
    });

    it('approves nothing while the platform is down, and says so', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();
        $this->gateway->failOn('getReview', new GatewayUnavailable('The review platform could not be reached. Try again in a moment.'));

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])
            ->assertSessionHasErrors(['reply' => 'The review platform could not be reached. Try again in a moment.']);

        expect($draft->refresh()->status)->toBe(DraftStatus::Draft);
        Queue::assertNothingPushed();
    });
});

describe('security', function (): void {
    it('does not draft, save or post for a review of another location the key can also reach', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();
        config()->set('services.sau.store_id', 920001);

        $this->actingAs($this->user)->post('/inbox/reviews/102/ai-draft')->assertSessionHasErrors(['reply' => 'This review does not belong to this location.']);
        $this->actingAs($this->user)->put('/inbox/reviews/102/draft', ['body' => TEXT])->assertSessionHasErrors(['reply' => 'This review does not belong to this location.']);
        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT])->assertSessionHasErrors(['reply' => 'This review does not belong to this location.']);

        expect(ReplyDraftRecord::query()->count())->toBe(1)
            ->and($draft->refresh()->status)->toBe(DraftStatus::Draft)
            ->and($this->gateway->aiRequests)->toBe([])
            ->and($this->gateway->posted)->toBe([]);
        Queue::assertNothingPushed();
    });

    it('drops links from the platform that are not plain web links, and colours that are not colours', function (): void {
        $review = Reviews::make(id: 100);
        $this->gateway->with(new Review(...[
            ...get_object_vars($review),
            'url' => 'javascript:alert(document.cookie)',
            'site' => new ReviewSite(85, 'DoorDash', 'doordash', 'red;background:url(//evil.example)'),
        ]));
        $this->gateway->sites = [new SiteConnection(85, 'DoorDash', false, 'Not connected.', 'javascript:alert(1)')];

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.url', null)
            ->where('selected.site.color', null)
            ->where('reviews.items.0.site.color', null)
            ->where('sites.0.connect_url', null));
    });

    it('keeps a normal web link and a hex colour', function (): void {
        $review = Reviews::make(id: 100);
        $this->gateway->with(new Review(...[...get_object_vars($review), 'url' => 'https://www.doordash.com/store/taco-town?review=1']));

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.url', 'https://www.doordash.com/store/taco-town?review=1')
            ->where('selected.site.color', '#FF3008'));
    });

    it('sends review text as plain text, never as HTML', function (): void {
        $this->gateway->with(Reviews::make(id: 100, text: '<script>alert(1)</script><img src=x onerror=alert(2)>'));

        $this->actingAs($this->user)->get('/inbox/reviews/100')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertInertia(fn (Assert $page) => $page->where('selected.text', '<script>alert(1)</script><img src=x onerror=alert(2)>'));
    });

    it('passes a search with SQL in it on as plain text', function (): void {
        $this->actingAs($this->user)->get('/inbox?search='.urlencode("' OR 1=1; DROP TABLE reply_drafts;--"))->assertOk();

        expect($this->gateway->queries[0]->search)->toBe("' OR 1=1; DROP TABLE reply_drafts;--");
    });

    it('forbids showing the inbox inside a frame of another site', function (): void {
        $this->actingAs($this->user)->get('/inbox')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    });

    it('limits how many AI drafts one user can ask for in a minute', function (): void {
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->user)->post('/inbox/reviews/100/ai-draft')->assertRedirect();
        }

        $this->actingAs($this->user)->post('/inbox/reviews/100/ai-draft')->assertTooManyRequests();
        expect($this->gateway->aiRequests)->toHaveCount(10);
    });

    it('sends every signed-out request to the login page', function (string $method, string $url): void {
        $this->call($method, $url)->assertRedirect('/login');
    })->with([
        ['GET', '/inbox'],
        ['GET', '/inbox/reviews/100'],
        ['POST', '/inbox/reviews/100/ai-draft'],
        ['PUT', '/inbox/reviews/100/draft'],
        ['POST', '/inbox/drafts/1/approval'],
        ['POST', '/inbox/drafts/1/status'],
    ]);
});

describe('our own length rule', function (): void {
    it('does not save a reply of one character', function (): void {
        $this->actingAs($this->user)->put('/inbox/reviews/100/draft', ['body' => ' a '])
            ->assertSessionHasErrors(['reply' => 'A reply needs at least 2 characters. This reply has 1.']);

        expect(ReplyDraftRecord::query()->count())->toBe(0);
    });

    it('shows 2 to 1000 characters for a site that allows more, and the site limit when it is lower', function (): void {
        $this->actingAs($this->user)->get('/inbox/reviews/102')->assertInertia(fn (Assert $page) => $page
            ->where('selected.rules.min_length', 2)
            ->where('selected.rules.max_length', 1000));

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.rules.max_length', 280));
    });
});

describe('status check', function (): void {
    it('stops the spinner when the queue worker has not picked up an approved reply', function (): void {
        Queue::fake();
        $draft = ($this->draftFor)();
        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'approved')
            ->where('selected.draft.waiting_for_worker', false));

        $this->travel(21)->seconds();

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'approved')
            ->where('selected.draft.waiting_for_worker', true));
    });

    it('keeps a reply as "still posting" when the site never confirms, then finishes on "check again"', function (): void {
        $this->gateway->repliesBecome = ReplyStatus::Pending;
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        $this->actingAs($this->user)->get('/inbox/reviews/100')->assertInertia(fn (Assert $page) => $page
            ->where('selected.draft.status', 'posting')
            ->where('selected.draft.still_posting', true));
        expect($this->gateway->posted)->toHaveCount(1);

        $this->gateway->with(Reviews::make(id: 100, reply: Reviews::reply(ReplyStatus::Posted, TEXT)));

        $this->actingAs($this->user)
            ->from('/inbox/reviews/100')
            ->post("/inbox/drafts/{$draft->id}/status")
            ->assertRedirect('/inbox/reviews/100');

        expect($draft->refresh()->status)->toBe(DraftStatus::Posted)
            ->and($this->gateway->posted)->toHaveCount(1);
    });

    it('schedules the status check with a delay on a real queue', function (): void {
        Queue::fake([CheckReplyStatus::class]);
        $draft = ($this->draftFor)();

        $this->actingAs($this->user)->post("/inbox/drafts/{$draft->id}/approval", ['body' => TEXT]);

        Queue::assertPushed(fn (CheckReplyStatus $job): bool => $job->draftId === $draft->id && $job->delay === 2);
        expect($draft->refresh()->status)->toBe(DraftStatus::Posting);
    });
});
