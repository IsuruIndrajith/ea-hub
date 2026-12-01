# STATUS - 2026-12-nav-categories-bundles

Request: Header nav + EA categories/currency pairs with filtered pages (P1),
Memberships and EA Bundles (P2), Blog/Contact/About (P3). All three apps.
Pipeline: A (feature) with E (content pipeline golden path) for P1 and P2.
Current step: P1 qa re-run 1 = FAIL (BUG-6 only). Waiting on user answers (BUG-6 target, BUG-3 200 vs 422, BUG-5/9/10) before fix cycle 2.

## Repos and branches
| Repo | Branch | Head | Content |
|---|---|---|---|
| ea-hub (docs checkout) | feature/2026-12-nav-categories-bundles-pm | see git | spec, contract, handoffs, evidence |
| ea-hub (worktree ..\ea-hub-backend) | feature/2026-12-nav-categories-bundles-backend | 6588af3 | P1-04, P1-05 |
| ea-store | feature/2026-12-nav-categories-bundles-backend | 3082581 | P1-01, P1-02, P1-03 |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-ux | 2b0d411 | P1-06 (+fix 1) |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-frontend | 62f7ae9 | P1-06 + P1-07 + P1-08 + toolbar slot |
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
| P1-09 qa | executed: FAIL (AC27; major BUG-3/4/6/7/8; minor BUG-1/2/5/9/10) | read QA_REPORT-P1.md + handoff 10 |
| P1-FIX1 backend BUG-3/1/4 | done 3082581 (handoff 11) | php artisan test 93 passed, pint passed (re-run) |
| P1-FIX1 frontend BUG-6/2/7 | done e4bb189 (handoff 12) | vitest 17 passed, tsc 9 (baseline) (re-run); leftover node servers 3198/3199/9998 stopped |
| P1-FIX1 uiux BUG-8 | done 62f7ae9 (handoff 13) | screenshot fix1-bug8-375.png checked: footer visible |
| P1-FIX1 qa re-run | FAIL: BUG-6 not fixed; AC27, BUG-1/2/3/4/7/8 PASS, golden path PASS (handoff 14) | checked qa-p1r1-bug6-store-down.txt (/nope 404 7.09 s vs main 0.004 s; / /cart 500 7 s = main parity), qa-p1r1-bug1-max100.txt; ports 9101/8101/3101 free; qa branch 2c86290 on 62f7ae9 |

## Acceptance criteria
P1-AC1..27, P2-AC1..13, P3-AC1..8 in 01-spec.md rev 2. None ticked yet (qa pending).

## Fix cycles: 1 (P1-06 RiskWarning, closed). P1 QA failure cycle: 1 of 3 closed with BUG-6 still open; cycle 2 of 3 pending user answers.
ACs: AC1-AC26 PASS per QA_REPORT-P1.md (AC14/AC15 with limits); AC27 FAIL (BUG-7).
Out of fix cycle pending user: BUG-5 (mql5 widget, pre-existing), BUG-9 (store admin brand, pre-existing), BUG-10 (two-editor lost update, pre-existing).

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
