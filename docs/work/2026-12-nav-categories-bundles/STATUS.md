# STATUS - 2026-12-nav-categories-bundles

Request: Header nav + EA categories/currency pairs with filtered pages (P1),
Memberships and EA Bundles (P2), Blog/Contact/About (P3). All three apps.
Pipeline: A (feature) with E (content pipeline golden path) for P1 and P2.
Current step: GATE 2 - waiting for user approval of 02-gate2-sync-locks.md (P1-02 sync locks).

## Repos
| Name in request | Folder | State |
|---|---|---|
| ea-hub | ea-hub | clean (README.md stashed: stash@{0}) |
| top10ea-backend | ea-store | main, README.md modified - user said stash (Q18); stash before first agent runs |
| top10ea-web | ea-store-frontend | main, README.md modified + untracked .claude/, CLAUDE.md, docs/WORKFLOW.md - user said stash (Q18); stash -u before first agent runs |

## Branches
| Repo | Branch | Purpose |
|---|---|---|
| ea-hub | feature/2026-12-nav-categories-bundles | integration (from main) |
| ea-hub | feature/2026-12-nav-categories-bundles-pm | spec docs (ab48d0c) |

## Gates
- GATE 1 (spec, all phases): APPROVED 2026-12-01 with answers Q1-Q18 (below).
- GATE 2 (sync locks, P1-02): pending - 02-gate2-sync-locks.md
- GATE 2 (bulk action P1-05, /shop -> /tools 301): pending, to present with P1-02 or before P1-05
- GATE 3 per phase: pending

## GATE 1 answers (user)
1 URL defaults OK. 2 New /tools page + 301 from /shop. 3 Myfxbook/Live Signal manual tags.
4 REMOVE affiliate disclosure site-wide (user decision; conflicts with CLAUDE.md trust rule - CLAUDE.md/DoD need a human edit).
5 Own WooCommerce product IDs, single USD price. 6 Published EAs only in bundles. 7 Low Drawdown manual tag.
8 Keep set reviews at /blog/{slug}; minimal blog in ea-store. 9 Publish from ea-hub. 10 Card unchanged.
11 Remove old header items. 12 https://top10ea.com. 13 Contact details only. 14 No billing period.
15 Alphabetical. 16 Neutral placeholder intro. 17 Bulk assign: admin + editor. 18 Stash all uncommitted.

## Acceptance criteria
P1-AC1..25, P2-AC1..11, P3-AC1..9 in 01-spec.md (spec needs pm update for Q2 /tools and Q4 disclosure removal).

## Fix cycles: 0

## Handoffs
- 01-pm: done; claims about BFX merge and sync overwrite verified by orchestrator.

## Decision log
- 2026-12-01: README.md on ea-hub main stashed at user request.
- 2026-12-01: work folder lives in ea-hub/docs/work (no workspace-root docs/ exists).
- 2026-12-01: "top10ea-backend" = ea-store, "top10ea-web" = ea-store-frontend (assumed).
- 2026-12-01: orchestrator found sync also nulls products.set_review_data (ea-hub never sends it); added to GATE 2 plan.
