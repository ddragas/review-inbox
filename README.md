# Review Inbox

[![tests](https://github.com/ddragas/review-inbox/actions/workflows/tests.yml/badge.svg)](https://github.com/ddragas/review-inbox/actions/workflows/tests.yml)

An inbox for the reviews of one restaurant location, built on the Shout About Us API v3 sandbox.
A person lists the reviews, drafts a reply with AI or by hand, edits it, and posts it only after an
explicit approval. Replies that a site's rules do not allow are stopped before they are sent, with
the reason shown.

Start with the one-page verdict for the CEO: [docs/verdict.md](docs/verdict.md). Everything that went
wrong or was unclear on the way, each item with a command to reproduce it, is in [FINDINGS.md](FINDINGS.md).
The build plan the agent followed is in [docs/plan.md](docs/plan.md).

**Preparation, in the open.** The day before the session, my AI agent and I read the public docs (the
welcome page, AGENTS.md, llms.txt, openapi.json) and tried the sandbox with a separate key. Those notes
are in [docs/prep-notes.md](docs/prep-notes.md), in Croatian, unedited. The code, every call against this
session's key and every finding in FINDINGS.md came from the recorded session; each suspicion from the
notes was run again on the recording before it was logged, and the ones that did not reproduce were dropped.

## Run it

Needs Docker. Put `SAU_BASE_URL`, `SAU_API_KEY` and `SAU_STORE_ID` in `.env` (copy `.env.example`), then:

```sh
./vendor/bin/sail up -d
./vendor/bin/sail composer setup     # installs, migrates, builds the frontend
```

Open http://localhost/inbox and register a user. To post approved replies a worker must run:
`./vendor/bin/sail artisan queue:work redis --tries=1` (restart it after any change to `.env` or code).

Checks: `./vendor/bin/sail composer check` (Pint, PHPStan level 8, Pest unit, integration, feature
and architecture tests) and `./vendor/bin/sail composer dusk` (browser tests; copy
`.env.dusk.example` to `.env.dusk.local` and set `APP_KEY` first).

## Architecture

- **Stack:** PHP 8.5, Laravel 13, PostgreSQL, Redis queue, Inertia with Vue 3 and TypeScript, Tailwind.
- **Controllers** are thin: a FormRequest validates, one service call, a Resource shapes the answer.
- **Services** hold the logic and depend on interfaces only: `ReviewInboxService` (list, filters),
  `ReplyDraftService` (AI or manual draft), `ReplyApprovalService` (approve, send, confirm, retry).
- **`ReplyPolicy`** is the one place for reply rules: window, one reply per review, connection,
  length (2 to 1000 characters, or the site's lower limit), links.
- **Gateway:** `ReviewGateway` interface, `HttpReviewGateway` implementation. `Http::` is used
  nowhere else; API errors become typed exceptions.
- **Repositories:** drafts and the audit trail, each an interface with an Eloquent implementation.
  No queries outside them.
- **Data** crosses layers as readonly DTOs and enums. `DraftStatus` allows only these moves:
  draft → approved → posting → posted, or needs changes, blocked, failed.
- **Posting** is a queue job that sends once and never retries by itself. The app then asks the
  platform every 2 seconds, up to 10 times, and shows the site's reason if it failed.
- **Safety:** one draft per review (database constraint), atomic state changes, a location check
  on every read and write, rate limits, an audit entry for every step.
- **Tests:** 421 Pest tests and 6 browser tests; architecture tests enforce the layer rules.

## Not done

- Roles: any signed-in user can approve.
- Webhooks: the reply status is polled; the platform's webhooks are not used.
- "Can reply now" is filtered in the app (up to 500 awaiting reviews), because the API has no such filter.
- A failed reply has only a sentence from the site, so the app cannot tell whether a retry makes sense.
- Deleting or editing a reply that is already posted.
- More than one location per installation.
- Production setup: deployment, a supervised queue worker, monitoring.
