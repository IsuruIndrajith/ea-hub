# TICKETS - 2026-12-ea-sku

Integration branch: `feature/ea-sku` (ea-store from fix/slug-version-backend 2b0bfeb; ea-store-frontend from main 41597b0).
Agent branches: ea-store `feature/ea-sku-backend` (worktree ea-store-sku), ea-store-frontend `feature/ea-sku-frontend` (worktree ea-store-frontend-sku).
AC numbers refer to 01-spec.md section 5. Order: data -> admin UI -> backfill -> frontend -> QA -> review. ea-hub: no code tickets.

| ID | Goal | AC | Owner | Depends on | Repo / branch | Status |
|---|---|---|---|---|---|---|
| SKU-1 | Store core: migration `products.sku` varchar(32) nullable unique; `config/sku.php` (prefix, pad, required_for_publish); Product: normalize mutator, format regex from config, `nextSku()`, `wasPublic()`/`skuLocked()`, `missingForPublish()` adds "EA ID (SKU)" behind the flag; API resource `sku`; sync `sku_suggestion` rules and `sku` in ignored list; tests | 1, 2 (model part), 3 (DB part), 7, 12, 13 | dev-backend | none | ea-store / feature/ea-sku-backend | todo |
| SKU-2 | Store Filament: "EA ID (SKU)" field in the SEO tab with exact helper text, format and unique validation messages, "Suggest next ID" suffix action, lock (disabled, not dehydrated, hint), header action "Change EA ID" with confirmation and log line, table column (searchable, sortable, "—"); tests | 2, 3, 4, 5, 6, 8, 9 | dev-backend | SKU-1 | ea-store / feature/ea-sku-backend | todo |
| SKU-3 | Backfill command `products:assign-skus`: dry-run default (`--dry-run` accepted), `--apply` in one transaction, creation order (created_at, id), skips existing SKUs, continues after the max; tests | 10, 11 | dev-backend | SKU-1 | ea-store / feature/ea-sku-backend | todo |
| SKU-4 | Frontend: `sku?: string \| null` on the Product type; "EA ID: <sku>" line (`data-testid="ea-sku"`) in the hero under the rating, independent of growth; `productLd` puts `offers.sku` when present; seo.test.ts cases | 14, 15 | dev-frontend | SKU-1 (contract only; can start in parallel with a mock) | ea-store-frontend / feature/ea-sku-frontend | todo |
| SKU-5 | Lean QA: migration on a MariaDB copy, admin UI checks, command dry-run/apply on a test DB, sync payload checks, API + page + JSON-LD with seeded or mocked data (say which), full test/lint/build output | 1-16 | qa | SKU-1..SKU-4 | both / feature/ea-sku-qa | todo |
| SKU-6 | Code review: both diffs, no secrets, no unrelated changes, lessons respected (191-char index, LD escaping, no `git stash`) | all | reviewer | SKU-5 | both | todo |
| SKU-7 | GATE 2: run the dry-run on prod and show the list to the user; `--apply` only after the user approves | 10, 11 (prod) | orchestrator + user | SKU-6, merge | ea-store prod | blocked (needs user approval) |

Notes for dev
- Reuse the existing gate: extend `missingForPublish()`; do not add a second message path. The existing message format is `Cannot publish. Missing: ...`.
- Use the same "was public" expression as `Product.php:80`. Put it in one helper and use it in both places if you touch that line.
- Sync: never write `sku` in `frozen()`. In `store()`, set it only when `sku` is null and the suggestion is valid and free.
- Stop any server you start by its own PID. Prove the migration on MariaDB, not only on SQLite.
- Open questions 1-2 in 01-spec.md: build the stated defaults (offers.sku, T10EA- with 4 digits). Both are one-line changes if the user decides otherwise.
