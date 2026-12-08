# Review Inbox: build plan (proposal, 2026-12-08, no code written yet)

Goal: an inbox for one restaurant location on the Shout About Us API v3 sandbox. List reviews, draft a reply with AI,
let a person edit it, post only after that person approves, and handle replies the review site's rules block.

## 1. Decisions

1. **Reviews are read live, replies are stored locally.** Reviews, their site and their `reply_rules` come from the API on every page load (no local copy to keep in sync). Our database holds only what the API does not: drafts, approvals and the audit trail.
2. **"Can reply" combines three inputs** (changed 10:31 after FINDINGS F-19): `reply_rules` for the site's rules (length, window, block reason), `response_capabilities.manual` and the site's `posting_status` for the connection. A reply is offered only when all three allow it; a site that is not connected shows its own notice with the connection link.
3. **Nothing reaches the API without approval.** Generating a draft and saving edits only touch our database. The only code path that calls `POST /response/save` starts from the Approve action of a signed-in user.
4. **Posting runs on the Redis queue.** Approve stores the decision and queues `PostApprovedReply`; that job calls save once, then `TrackReplyPosting` polls `GET /response/get/review` every 2 seconds, at most 10 times. The page polls our own endpoint for the draft's state. Still pending after 20 seconds: shown as "still posting, refresh".
5. **Double approval is stopped by us,** because the API has no idempotency key (F-08): one active draft per review (partial unique index), approve is one atomic `UPDATE … WHERE status = 'draft'`, and save is never retried automatically.
6. **Rules are checked twice:** `ReplyPolicy` before sending (trim, empty, length, links, `can_reply`, site connected), and every API refusal is still handled, because the server decides.
7. **AI is optional.** Any AI failure (no review text, quota, rate limit, provider down) leaves the manual editor usable.
8. **One location from config:** `services.sau.store_id` (`SAU_STORE_ID`, now 985007 "Taco Town - Main"). `sail artisan sau:locations` lists the key's locations so the id can be picked.
9. **No new dependencies.**

## 2. Draft states

| State           | Meaning                                                                                            | Next                                            |
| --------------- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| `draft`         | Text exists, editable                                                                              | `approved`                                      |
| `approved`      | A person approved this exact text; queued                                                          | `posting`, `needs_changes`, `blocked`, `failed` |
| `posting`       | The API accepted it; the site has not confirmed                                                    | `posted`, `failed`                              |
| `posted`        | The site confirmed (`complete`)                                                                    | end                                             |
| `needs_changes` | Refused for a fixable reason: too long, too short, contains a link, same text as the current reply | `draft` (on edit)                               |
| `blocked`       | Refused for good: window closed, reply already sent, reply rejected, site not connected            | end                                             |
| `failed`        | Posting error, timeout, quota or API outage; reason kept                                           | `draft` (retry needs a new approval)            |

Every change writes an audit row: who, when, from, to, the text, the AI draft id and whether the text was edited after the AI wrote it.

## 3. Folder structure

```
app/
  Contracts/
    ReviewGateway.php                 # Shout About Us: reviews, sites, AI draft, post, status
    ReplyDraftRepository.php
    AuditLogRepository.php
  Domain/
    Enums/     DraftStatus.php (with allowed transitions), BlockReason.php, PostingStatus.php,
               AiTone.php, AuditEvent.php
    Data/      Review.php, ReplyRules.php, ReviewSite.php, SiteConnection.php, ReviewQuery.php,
               ReviewPage.php, AiDraft.php, PostedReply.php, ReplyDraft.php, PolicyVerdict.php   # all readonly
    Rules/     ReplyPolicy.php, LinkDetector.php                                                # pure, no framework
  Exceptions/Sau/
    SauException.php (base), Unauthenticated.php, ReplyBlocked.php (carries BlockReason),
    ReplyNeedsChanges.php, SiteNotConnected.php, DuplicateReply.php, QuotaExceeded.php,
    AccessDenied.php, ReviewHasNoText.php, RateLimited.php, GatewayUnavailable.php, RequestRejected.php
  Infrastructure/
    Sau/       HttpReviewGateway.php      # the only place with Http::
               SauErrorMapper.php         # status + body → typed exception
               SauResponseMapper.php      # JSON → DTOs
               InMemoryReviewGateway.php  # unit tests and Dusk
    Persistence/ EloquentReplyDraftRepository.php, EloquentAuditLogRepository.php
  Services/
    ReviewInboxService.php      # list, filters, one review with its draft
    ReplyDraftService.php       # AI draft, manual draft, edit
    ReplyApprovalService.php    # policy check, lock, state change, queue
    ReplyPostingService.php     # save, track status, map refusals to states
  Jobs/        PostApprovedReply.php, TrackReplyPosting.php       # each calls one service method
  Models/      ReplyDraft.php, AuditEntry.php                     # casts and relations only
  Http/
    Controllers/Inbox/  InboxController.php (index, show), DraftController.php (store, update),
                        AiDraftController.php (store), ApprovalController.php (store),
                        DraftStatusController.php (show)
    Requests/Inbox/     ListReviewsRequest.php, GenerateAiDraftRequest.php, SaveDraftRequest.php, ApproveDraftRequest.php
    Resources/          ReviewResource.php, ReplyDraftResource.php, AuditEntryResource.php
  Console/Commands/     ListSauLocations.php
  Providers/            SauServiceProvider.php   # binds interfaces; picks HTTP or in-memory gateway from config
config/services.php     # sau: base_url, key, store_id, timeout, driver
database/migrations/    create_reply_drafts_table, create_audit_entries_table
resources/js/
  pages/inbox/          Index.vue (list, filters, paging), Show.vue (review, editor, approve, status, history)
  components/inbox/     ReviewCard.vue, SiteBadge.vue, ReplyRulesNotice.vue, ReplyEditor.vue (live counter),
                        DraftStatusBadge.vue, ApproveDialog.vue, AuditTrail.vue
  types/inbox.ts
routes/web.php          # /inbox routes behind auth
tests/
  Unit/Rules, Unit/Enums, Unit/Services
  Integration/Sau (+ Fixtures/*.json), Integration/Persistence
  Feature/Inbox
  Arch/ArchTest.php
  Browser/InboxFlowTest.php
```

## 4. Tests

**Unit (no framework, in-memory gateway and repositories)**

- `ReplyPolicy`: accepts a valid reply; trims before counting; rejects empty and spaces only; rejects over `max_length` and under `min_length`; counts characters, not bytes (emoji, accents); exactly at the limit passes; rejects `http://`, `https://`, `www.` and a bare domain; does not flag "Dr.Smith" or a price like "9.99"; rejects when `can_reply` is false and returns the block reason; rejects when the site is not connected.
- `DraftStatus`: every allowed transition passes, every other one throws; `posted` and `blocked` are final.
- `ReplyDraftService`: AI draft is stored with its id and original text; manual draft works without AI; editing marks the draft as edited; an edit in `needs_changes` returns it to `draft`; editing an approved or posted draft is refused; review without text becomes "write it yourself"; quota, rate limit and outage leave the existing draft untouched.
- `ReplyApprovalService`: approve stores user, time and text and queues one job; a second approve does nothing and queues nothing; a policy failure does not approve; approving when the review can no longer be answered ends in `blocked`.
- `ReplyPostingService`: save accepted → `posting`; status `complete` → `posted`; status `error` → `failed` with the reason; still pending after the last attempt → stays `posting` with a "still posting" flag; each refusal maps to the right state (too long, too short, link, same text → `needs_changes`; window closed, already sent, rejected, not connected → `blocked`; quota, 401, outage → `failed`); the status of a different text than ours is not taken as ours.

**Integration**

- `HttpReviewGateway` with `Http::fake()` and recorded sandbox responses: sends the bearer header, `Accept` and always `limit` and `page`; maps a feed page to DTOs (rating 0, empty message, `null` review date, `null` response); maps site connections; maps the AI draft; save sends `review_id`, `response`, `ai_response_id`; 401 → `Unauthenticated`; 422 with `reply_rule.code` → `ReplyBlocked` or `ReplyNeedsChanges` for each of the six codes; 422 `connection` and `posting` → `SiteNotConnected`; 400 with `errors` as a string → `DuplicateReply`; 402 and AI 403 → `QuotaExceeded`; AI 422 without text → `ReviewHasNoText`; 429 → `RateLimited`; 500, 502, 504, timeout and a non-JSON body (Cloudflare page) → `GatewayUnavailable`; the key never appears in an exception message.
- Eloquent repositories on PostgreSQL: create and find a draft; the atomic "approve if still draft" returns true once and false the second time; a second active draft for the same review violates the unique index; audit rows are returned oldest first.

**Feature (HTTP through the whole app, gateway faked at the HTTP level)**

- Guests are redirected to login from every inbox route.
- Inbox lists reviews with site, rating, text and whether a reply is possible; filters by site, rating and status; paging; empty state; an expired key shows a clear message, not a 500.
- Generate AI draft: happy path; review without text; quota used up; provider down.
- Save draft: valid; too long (422 from our FormRequest); contains a link.
- Approve: queues exactly one job; twice → still one job; not allowed for a blocked review.
- Posting jobs run in sync mode: posted; site refuses with `TEST_FAIL`; window closed; same text.
- Review text containing `<script>` is escaped in the response.

**Arch**

- Controllers do not use models, `DB` or the gateway implementation.
- `Http::` and `Illuminate\Http\Client` only in `App\Infrastructure\Sau`.
- Services depend on `App\Contracts` and `App\Domain`, not on Eloquent, `Illuminate\Http` or `App\Infrastructure`.
- `App\Domain` uses nothing from `Illuminate`.
- Every file declares strict types; DTOs are readonly; `App\Contracts` contains only interfaces.

**Browser (Dusk, in-memory gateway)**

- Main flow: sign in → inbox → open a review → generate AI draft → edit it → counter updates → approve and confirm → "posted" appears.
- A review past its reply window shows the reason and no reply form.
- Text over the limit disables Approve.

## 5. Order of work

1. Config (`services.sau`), enums, DTOs, exceptions, `ReplyPolicy` with its unit tests.
2. `HttpReviewGateway` with fixtures recorded from the sandbox; integration tests; live checks V-01 to V-05 logged in FINDINGS.md.
3. Migrations, models, repositories with integration tests.
4. Services with unit tests; jobs.
5. Controllers, requests, resources, routes; feature tests.
6. Vue pages and components.
7. Live run on the sandbox: checks V-06 to V-16 with `TEST_FAIL`, `TEST_FAIL_WINDOW` and `simulate/new-review`, each logged.
8. Arch tests, Dusk, `sail composer check` green, README.

Out of scope for the MVP: deleting a posted reply, editing a posted reply, webhooks (polling instead), more than one location.

## 6. Answered (2026-12-08 10:30)

1. Base URL: the host from AGENTS.md; saved in `.env`.
2. Location: Taco Town - Main, `store_id` 985007, five sites with the given URLs, posting connected, 20 reviews.
3. Live sandbox calls with the key are allowed, including calls that post replies to the sample data.

Recorded responses for the tests: `tests/Fixtures/sau/feed-taco-town.json`, `tests/Fixtures/sau/review-sites-connected.json`.
