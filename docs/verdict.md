# Verdict: build our review inbox on the Shout About Us API?

Draft for the CEO, 2026-12-08. Based on one working session against their sandbox; details in [FINDINGS.md](../FINDINGS.md).

## Recommendation

**Yes, build on it, with conditions.** Do not build review collection and posting ourselves.

- **It works.** In one session we built a working inbox for one location: list reviews from five sites, AI draft, human approval, posting, and blocked replies explained. Nothing stopped us for more than 15 minutes.
- **It saves the hard part.** They collect reviews from Google, DoorDash, Uber Eats, Grubhub and Tripadvisor, hold the logins, and know each site's rules (length, reply window, one reply only). Building and maintaining that ourselves is the expensive part, and it is not our product.
- **It is not safe to use as it is.** We logged 45 issues on their side, 16 of them serious. We could work around all of them in our own code, but several can put a wrong reply in public under a customer's name. That is why the yes is conditional.

## Conditions before we sign

1. A written commitment, with dates, to fixes 1 and 2 below. These two cannot be fully solved on our side.
2. A paid trial on one real location. The sandbox cannot show rate limits, real rejections by the sites, or how long posting really takes.
3. A service level for posting: how long a reply may stay "pending", and what happens when a site is down.
4. Clear pricing for AI drafts and for posting, including what happens when the allowance runs out.
5. Confirmation that production rejects unknown keys and does not return the key in responses. The sandbox accepts a made-up key.
6. We keep our own safeguards whatever they fix: one reply per review, human approval, our own rule checks, an audit trail.

## Top 5 fixes we ask for, ranked by impact on our customers

1. **A reply can be posted twice, replaced, or posted empty.** There is no protection against a repeated send, a second send overwrites the first, and a reply of spaces is published as an empty answer. On sites that allow one reply, the mistake is public and permanent.
2. **A failed reply gives no usable reason.** The owner sees "failed" with a sentence, not a code; the review still looks answerable; and the same text cannot be sent again. We cannot tell the owner whether to retry, edit, or give up.
3. **"Can I reply to this review?" has no single answer.** It takes three separate fields, and the "awaiting reply" list includes reviews that can no longer be answered. Owners see a to-do list that is too long and replies that fail.
4. **New reviews can be missed.** The collection timestamp is wrong by design of the data, so "what is new since yesterday" returns nothing. A missed review on DoorDash is lost for good after 7 days.
5. **A new location cannot post until an undocumented step is done.** The setup guide ends before the owner's permission step, and their two documents name different servers. Every customer we onboard would hit this on day one.

## What it costs us if they fix nothing

We already carry workarounds for all five in the prototype. They hold for one location; they add support load and risk as we scale, mainly for points 1 and 2.
