# STATUS - 2026-12-nav-categories-bundles

Request: Header nav + EA categories/currency pairs with filtered pages (P1),
Memberships and EA Bundles (P2), Blog/Contact/About (P3). All three apps.
Pipeline: A (feature) with E (content pipeline golden path) for P1 and P2.
Current step: P2 GATE 3 APPROVED 2026-12-02 (into integration branches only). User merges locally, then FU-P2 edits before P3.

## Repos and branches
| Repo | Branch | Head | Content |
|---|---|---|---|
| ea-hub (docs checkout) | feature/2026-12-nav-categories-bundles-pm | see git | spec, contract, handoffs, evidence |
| ea-hub (worktree ..\ea-hub-backend) | feature/2026-12-nav-categories-bundles-backend | 6588af3 | P1-04, P1-05 |
| ea-store | feature/2026-12-nav-categories-bundles-backend | 3082581 | P1-01, P1-02, P1-03 |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-ux | 2b0d411 | P1-06 (+fix 1) |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-frontend | 762dbe7 | P1-06 + P1-07 + P1-08 + toolbar slot + fixes (BUG-6/2/7/8, REV-01/08/09/10) |
| ea-store-frontend | feature/2026-12-nav-categories-bundles-qa | ced1498 | qa Playwright specs only, not part of the P1 merge, not pushed |
Integration branches `feature/2026-12-nav-categories-bundles` exist in all three repos (= main), not yet merged into.
ea-hub-backend worktree: vendor is a real composer install (junction removed), .env copied (points to real DB: never migrate it).

## Gates
- GATE 1: APPROVED 2026-12-01 (Q1-Q18).
- GATE 2: APPROVED 2026-12-01 (sync locks plan; Option A; set_review_data out -> FU-02; /tools + 301; disclosure removed; CLAUDE.md updated by user).
- Test plan P1: pending user approval.
- GATE 3 P1: APPROVED 2026-12-02 into integration branches only (not main). Answers: REV-07/FU-16 ok as-is; FU-24 500 ok as-is; R1/FU-13 accepted for now; hung-store scope ok for now; FU-06 remove disclosure from ea-store + ea-store-frontend CLAUDE.md, docs/WORKFLOW.md and .claude/agents in all 3 repos before P2; /docs gitignore intended.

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
| P1-FIX2 frontend BUG-6 | done 2e8a880 (handoff 15) | diff read (shouldRetry false in SSR, +2 tests); fix2-bug6-store-down.txt all paths <= 0.51 s; store-up check used a stub API -> qa to verify on real throwaway store |
| P1-FIX2 qa re-run 2 | PASS (handoff 16) | checked qa-p1r2-bug6-store-down.txt (all <0.02 s), store-up on real throwaway store 200 with data, ENV-3 counts identical to r1 before (my diff), suites store 93 / hub 64+1 skip / vitest 19. Note: golden log has 2 red steps: S10 login timeout (passed in pw-all:20), final G5 asserted default [1,1,0] but received [0,0,0] = correct post-unpublish state (test-side) |
| P1 review | REQUEST CHANGES (handoff 17): REV-01 major ($.tsx heading ignores parent fallback, verified vs spec line 115); REV-02..14 minor/nit | read handoff; confirmed $.tsx:41/60 at 2e8a880 |
| P1-REV1 frontend REV-01/08/09/10 | done 762dbe7 (handoff 18) | diff read (categoryHeading in seo.ts, 7 files +37/-9); rev1-titles.txt distinct titles (stub API); ports free |
| P1-REV1 qa re-check | PASS (handoff 19) | checked qa-p1rev1-ssr-seed-null.txt (4 distinct titles/h1 on real throwaway store), ENV-3 identical, vitest 22, PW 34 pass + 2 known /cart axe |
| P1-REV1 reviewer re-check | APPROVE (handoff 20) | read handoff; diff stat matches 762dbe7; new REV-15 nit only |
| P1 pm sign-off | SIGN-OFF with deploy notes (handoff 21); FU-06, FU-08..FU-25 in TICKETS.md | read handoff |
| P1-FIX1 qa re-run | FAIL: BUG-6 not fixed; AC27, BUG-1/2/3/4/7/8 PASS, golden path PASS (handoff 14) | checked qa-p1r1-bug6-store-down.txt (/nope 404 7.09 s vs main 0.004 s; / /cart 500 7 s = main parity), qa-p1r1-bug1-max100.txt; ports 9101/8101/3101 free; qa branch 2c86290 on 62f7ae9 |

## Acceptance criteria
P1-AC1..27, P2-AC1..13, P3-AC1..8 in 01-spec.md rev 2. P1-AC1..27 PASS per QA_REPORT-P1.md re-run 2 (AC10-15, 21, 24, 26 carried from first run; AC14/15 with limits). P2/P3 not started.

## Fix cycles: 1 (P1-06 RiskWarning, closed). P1 QA failure cycle: 1 of 3 closed with BUG-6 still open; cycle 2 of 3 closed PASS 2026-12-02.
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

## Fix cycle 2 answers (user, 2026-12-01)
Q1 BUG-6 target: under 3 s on every page with the store down (option B). Q2 BUG-3: keep 200 + ignore array params. Q3 BUG-9: not urgent, no fix now. BUG-5 and BUG-10: separate tickets (FU, outside P1).

## Notes 2026-12-02
- ea-hub .gitignore commit b08b542 (user) ignores /docs: handoffs 14-21 and new evidence exist on disk only; tracked docs (STATUS, QA_REPORT, TICKETS) still show as modified.
- Review fix cycle 1 of 3 (REV-01) closed PASS.

## Phase 2 - Memberships and EA Bundles (SPEED MODE, user rules 2026-12-02)
SPEED MODE: no per-step qa, no QA plan gate; devs self-check only (tests/lint/build), handoffs < 20 lines; one lean qa pass (<= 15 checks, 1 Playwright smoke, 2 screenshots: bundle page 375 + 1280) and one reviewer pass (security + scope) at the end. GATE 2 for risky migrations, GATE 3 before merge unchanged.
Integration branch `feature/2026-12-p2-memberships-bundles` created from `feature/2026-12-nav-categories-bundles` (P1 merged) in all three repos.
| Repo | Branch | Ticket |
|---|---|---|
| ea-store | feature/2026-12-p2-memberships-bundles-backend | NCB-P2-01 |
| ea-hub (worktree ..\ea-hub-backend) | feature/2026-12-p2-memberships-bundles-backend | NCB-P2-02 |
| ea-store-frontend | feature/2026-12-p2-memberships-bundles-ux | NCB-P2-03 |
| ea-store-frontend | feature/2026-12-p2-memberships-bundles-frontend (later, from -ux) | NCB-P2-04 |
ea-hub main checkout switched back to the -pm branch (docs checkout) 2026-12-02.
Decision: NCB-P2-02 runs in parallel with P2-01 using spec P2.4 sync payload as the contract (fields fixed in the approved spec).

| Ticket | State | Orchestrator verification |
|---|---|---|
| NCB-P2-01 ea-store | done 691454b (handoff 22) | handoff read; 9 files +484; BundleApiTest re-run by orchestrator; full suite 100 passed (agent). Decisions: image_url stored as-is, skipped_locked in response, slug clash 422, no Filament create/delete, image_url text field |
| NCB-P2-02 ea-hub | done bd6c466 (handoff 23) | BundlesTest re-run by orchestrator: 10 passed; full suite 74 passed 1 skipped (agent). Sync inline (not queued). Watch: image removed in hub is omitted (not nulled) so store keeps old image; hub soft delete does not unpublish store (spec scope-out) |
| NCB-P2-03 uiux | done e4b6b83 (handoff 24) | handoff read; 3 files +335 confirmed; typecheck clean, build ok, vitest 2 passed (agent-reported). AC9 viewport check deferred to final qa |
| NCB-P2-04 frontend | done ed6bd9e (handoff 25) | offer vitest re-run by orchestrator: 7 passed; full vitest 29 (agent); tsc 9 = P1 baseline; build ok. AC9/AC10 unverified until qa |
| NCB-P2-05 lean qa | FAIL (handoff 26): checks 1-11, 12, 13 PASS; 12b FAIL BUG-P2-1 header lacks Membership/EA Bundle (nav-api.ts:33-34, confirmed by orchestrator) | handoff read; P2 fix cycle 1 of 3 opened |
| P2 reviewer (security + scope) | todo | |
P2 fix cycles: 1 of 3 (BUG-P2-1, dev-frontend).
| BUG-P2-1 fix (frontend) | done f6be0f6 (handoff 27) | diff read: nav-api.ts static hrefs list +1/-1, vitest +8; vitest 30, tsc 9 baseline (agent). qa header re-check + reviewer running in parallel |
| BUG-P2-1 qa re-check | PASS (handoff 28) | evidence qa-p2-nav-recheck.txt read: SSR header has /memberships + /ea-bundles, categories still render; vitest 30. Mobile menu not checked. Fix cycle 1 closed PASS |
| P2 reviewer | REQUEST CHANGES (handoff 29): REV-P2-01 major (hub RichEditor stores HTML, spec says markdown; confirmed BundleSupport.php:46), REV-P2-02 minor (image_url scheme; confirmed), REV-P2-03 minor (hub soft delete leaves store live; spec P2.2 scope-out -> follow-up FU-P2-01). No security blockers | review fix cycle 1 of 3: REV-P2-01 (hub) + REV-P2-02 (store) running in parallel |
| REV-P2-02 fix (store) | done 9f9f12f (handoff 31) | diff read 3 files +7/-2; new test re-run by orchestrator 1 passed; full suite 101 (agent) |
| REV-P2-01 fix (hub) | done 8131caf (handoff 30) | diff read RichEditor -> MarkdownEditor; BundlesTest re-run 11 passed; full suite 75 + 1 skip (agent) |
Review fix cycle 1 closed by orchestrator diff check (SPEED MODE: one reviewer pass only, no reviewer re-run). pm sign-off skipped per SPEED MODE rule 6.
Follow-ups P2: FU-P2-01 hub soft delete of a published bundle leaves it live in the store (REV-P2-03); FU-P2-02 image removed in hub is omitted from payload so store keeps the old image; FU-P2-03 hub-hosted image_url must be reachable from the browser (spec P2.8, not verified); FU-P2-04 uiux handoff claimed `npm run typecheck`, which does not exist (use `npx tsc --noEmit`).
