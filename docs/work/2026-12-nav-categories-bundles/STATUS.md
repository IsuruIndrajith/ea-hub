# STATUS - 2026-12-nav-categories-bundles

Request: Header nav + EA categories/currency pairs with filtered pages (P1),
Memberships and EA Bundles (P2), Blog/Contact/About (P3). All three apps.
Pipeline: A (feature) with E (content pipeline golden path) for P1 and P2.
Current step: P1-09 qa executing TEST_PLAN-P1.md.

## Repos and branches
| Repo | Branch | Head | Content |
|---|---|---|---|
| ea-hub (docs checkout) | feature/2026-12-nav-categories-bundles-pm | see git | spec, contract, handoffs, evidence |
| ea-hub (worktree ..\ea-hub-backend) | feature/2026-12-nav-categories-bundles-backend | 6588af3 | P1-04, P1-05 |
| ea-store | feature/2026-12-nav-categories-bundles-backend | fe2005e | P1-01, P1-02, P1-03 |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-ux | 2b0d411 | P1-06 (+fix 1) |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-frontend | 343b05e | P1-06 + P1-07 + P1-08 + toolbar slot |
Integration branches `feature/2026-12-nav-categories-bundles` exist in all three repos (= main), not yet merged into.
ea-hub-backend worktree: vendor is a real composer install (junction removed), .env copied (points to real DB: never migrate it).

## Gates
- GATE 1: APPROVED 2026-12-01 (Q1-Q18).
- GATE 2: APPROVED 2026-12-01 (sync locks plan; Option A; set_review_data out -> FU-02; /tools + 301; disclosure removed; CLAUDE.md updated by user).
- Test plan P1: pending user approval.
- GATE 3 P1: pending.

## Tickets P1
| Ticket | State | Orchestrator verification |
|---|---|---|
| P1-01/02 ea-store API, sync locks | done | php artisan test 78 passed, pint passed (re-run) |
| P1-03 ea-store Filament | done | 88 passed (re-run) |
| P1-04 ea-hub taxonomy/form/payload | done | 59 passed 1 skipped with real vendor (re-run) |
| P1-05 ea-hub bulk action | done | 64 passed 1 skipped (re-run) |
| P1-06 uiux header/listing | done, fix cycle 1 (RiskWarning testid) | build ok, 0 disclosure hits |
| P1-07/08 frontend wiring, SEO, sitemap | done | build ok, vitest 14 passed, tsc 9 (pre-existing) |
| P1-09 qa | plan written, awaiting approval | - |

## Acceptance criteria
P1-AC1..27, P2-AC1..13, P3-AC1..8 in 01-spec.md rev 2. None ticked yet (qa pending).

## Fix cycles: 1 (P1-06 RiskWarning, closed)

## Known risks to watch in qa
- ea-store EditProduct drops gallery rows whose files are not on the ea_images disk (hub-remote URLs) on first save (pre-existing), and that now also locks extended.images (05 handoff).
- Re-publishing an EA with no ticks sends [] and clears store taxonomy unless locked (06 handoff, by design).
- ProductCard "buy-unavailable" state fails contrast (pre-existing).

## Decision log
- 2026-12-01: README.md on ea-hub main stashed at user request.
- 2026-12-01: work folder lives in ea-hub/docs/work.
- 2026-12-01: top10ea-backend = ea-store, top10ea-web = ea-store-frontend.
- 2026-12-01: sync also nulls set_review_data; user: leave for FU-02.
- 2026-12-01: ea-hub backend work runs in a separate git worktree so the docs checkout stays on the pm branch.
- 2026-12-01: spec Q15 (bundle click tracking) was not in the user's answer list; default "no" applied.

## QA gate answers (user, 2026-12-01)
Test plan P1 APPROVED. OQ-1 throwaway MySQL DBs allowed (create/drop new schemas only). OQ-2 Playwright specs may be committed on ea-store-frontend `feature/2026-12-nav-categories-bundles-qa`. OQ-3 baseline "no new errors vs main" accepted. OQ-4 AC2 corrected in spec (unlocked pairs follow ea-hub). OQ-5 group product_count distinct accepted. pm defaults N1 (rel=sponsored kept), N4 (price optional), N5 (published = ProductPage status published), N6 (real Contact/About before P3 merge) accepted. User edits docs/WORKFLOW.md line 109 themselves.
