# STATUS - 2026-12-nav-categories-bundles

Request: Header nav + EA categories/currency pairs with filtered pages (P1),
Memberships and EA Bundles (P2), Blog/Contact/About (P3). All three apps.
Pipeline: A (feature) with E (content pipeline golden path) for P1 and P2.
Current step: GATE 1 - waiting for user approval of 01-spec.md and answers to open questions.

## Repos
| Name in request | Folder | State at intake |
|---|---|---|
| ea-hub | ea-hub | clean (README.md stashed: stash@{0}) |
| top10ea-backend | ea-store | main, README.md modified - ASKED USER |
| top10ea-web | ea-store-frontend | main, README.md modified + untracked .claude/, CLAUDE.md, docs/WORKFLOW.md - ASKED USER |

## Branches
| Repo | Branch | Purpose |
|---|---|---|
| ea-hub | feature/2026-12-nav-categories-bundles | integration (from main) |
| ea-hub | feature/2026-12-nav-categories-bundles-pm | spec docs |

## Gates
- GATE 1 (spec, all phases): pending
- GATE 2 (migrations/bulk action plan): pending
- GATE 3 per phase: pending

## Acceptance criteria
(filled after spec)

## Fix cycles: 0

## Handoffs
- 01-pm: done; claims about BFX merge and sync overwrite verified by orchestrator.

## Open questions (orchestrator, raised at intake)
1. Affiliate disclosure removal contradicts CLAUDE.md trust rule and DoD.
2. Uncommitted changes in ea-store and ea-store-frontend.
3. RESOLVED: BFX checkout is already in main in all 3 repos (verified with git merge-base --is-ancestor).
4. Existing sync overwrites editor fields (ProductSyncController.php:44-79) - field locks needed, GATE 2.
5. pm open questions Q1-Q18: see handoffs/01-pm.md.

## Decision log
- 2026-12-01: README.md on ea-hub main stashed at user request.
- 2026-12-01: work folder lives in ea-hub/docs/work (no workspace-root docs/ exists).
- 2026-12-01: "top10ea-backend" = ea-store, "top10ea-web" = ea-store-frontend (assumed).
