# TICKETS - 2026-12-draft-workflow

Integration branch: `feature/draft-workflow` in ea-hub and ea-store (from fix/2026-12-hub-images-backend: ea-hub 3a841d3, ea-store 09dfabf).
Agent branch for all dev tickets: `feature/draft-workflow-backend` (one per repo). AC numbers refer to 01-spec.md section 4.
Order: data pipeline (backend) -> hub -> QA -> review.

| ID | Goal | AC | Owner | Depends on | Repo / branch | Status |
|---|---|---|---|---|---|---|
| DW-1 | Backend migration: `products.status` (backfill from is_active) and `products.external_id`; Product model derives `is_active` from status | 7, 8 | dev-backend | none | ea-store / feature/draft-workflow-backend | todo |
| DW-2 | Backend sync hardening: match by external_id then slug, ignore + log status/is_active/published_at, slug never overwritten, status untouched on re-import, slug conflict 422; set-review sync ignores is_published and resolves product_external_id | 9, 10, 11, 12 | dev-backend | DW-1 | ea-store / feature/draft-workflow-backend | todo |
| DW-3 | Backend Filament: status actions with server-side role checks, publish gate with exact message, slug input (locked after first publish), SEO counters 60/160 soft, status badge column + filter | 13, 14, 15, 16, 17, 18 | dev-backend | DW-1 | ea-store / feature/draft-workflow-backend | todo |
| DW-4 | Hub statuses: migration to generating/generated/sent, edit of `sent` -> `generated`, generation sets `generating`, BundleSupport uses `sent` | 2, 3, 5, 6 | dev-backend | none | ea-hub / feature/draft-workflow-backend | todo |
| DW-5 | Hub actions: remove all publish/unpublish/review actions; add "Send to Top10EA" for product pages and set reviews; payload adds external_id / product_external_id, drops is_active / is_published | 1, 4 | dev-backend | DW-4 (and DW-2 for end to end) | ea-hub / feature/draft-workflow-backend | todo |
| DW-6 | Lean QA: end-to-end checks with seeded data (say so), migration on MariaDB DB copy, live URL + sitemap diff | 19, 20 (+ re-check 1-18) | qa | DW-1..DW-5 | both / feature/draft-workflow-qa | todo |
| DW-7 | Code review: diff of both repos, no secrets, no unrelated changes | all | reviewer | DW-6 | both | todo |

Notes for dev
- Keep `is_active` and every existing `where('is_active', true)` query; do not rewrite public queries (AC8). Derive `is_active` in the same `saving` hook, before the `published_at` logic.
- Transitions live in one server-side place (for example a `Product` method) that checks `is_admin`; Filament actions only call it.
- Update or delete existing hub tests for the removed actions; do not skip them.
- AC7 must be proven on MariaDB (lesson learned), not only SQLite. Stop any server you start by its own PID.
- GATE 2: DW-1 backfill touches live products; orchestrator asks the user before it runs anywhere but test/copy DBs.
