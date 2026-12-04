# Handoff 01 - dev-backend - 2026-12-slug-version

Branches: fix/slug-version-backend in ea-hub-slug and ea-store-slug (based on the draft-workflow backend branch).
Contract: docs/work/2026-12-slug-version/API_CONTRACT.md

## Done
- **Hub slug** (`App\Models\Ea::baseSlug`, the single place). Name only, version field no longer part of the slug. Patterns in `config/slugs.php` (`version_patterns`, regexes on the already-slugified string). "One Shoot AI MT5 v616" and "ONE SHOOT AI MT5 v6.16" give `one-shoot-ai-mt5`; "Gold Scalper 2000", "AI 3 Pairs", "MT5" are kept. Title/name generation untouched.
- **Same EA detection (decision)**: same version-free slug AND same platform = "a new version of the same EA". The hub blocks creating a second Ea and tells the editor to open the existing Ea (#id, version) and update version and content; that keeps the same record, `external_id` (`ea-hub:ea:{id}`) and URL. Same slug but different platform (or any other clash) = "different EA": blocked with a message and a suggestion (`gold-titan-2`). Never a silent `-2`, never overwritten. Shown as a form error on the name field in Filament (rule in EaForm) and thrown as ValidationException from the model.
- The Ea slug is recomputed only on create or when the name changes (so editing an old Ea with a versioned slug never fails or silently changes). The store keeps its own slug anyway (editor-owned).
- **Store**: `config/slugs.php` + `App\Support\SlugVersion` (DUPLICATE of the hub files, keep in sync). Slug field editable in every status, live validation (regex, unique, validateOnly), prefix `/product/`, helper text with the full public URL (`services.frontend_url` + /product/{slug}), warning hint when a published product's slug is edited. Draft-workflow rule "slug locked after first publish" removed; test replaced.
- **Redirects** (reused `redirects` table, model, `/api/redirects`): `Product::updated` event, when slug changed and `published_at` is set (has been live; also covers unpublished-again), calls `Redirect::productMoved`: deletes a redirect from the new path (loop), re-points redirects that target the old path (no chains), upserts old -> new 301. Covers editor, command and sync. Also updates `set_reviews.product_slug` (the set review link uses it) on any slug change.
- **422 on sync collision**: clear message, `suggested_slug`, `errors.slug`; nothing written.
- **Command** `php artisan products:strip-slug-versions` (dry-run default; `--dry-run` is accepted and wins; `--apply` writes). Lists id, status, old, proposed, result. Collisions skipped: proposed slug used by another product, two products proposing the same slug, empty result. Idempotent. Never scheduled.

## Verified (commands run)
- Store `php artisan test`: 213 passed (1032 assertions); pint --test: passed.
- Hub `php artisan test`: 1 skipped, 114 passed (484 assertions); `pint --test`: passed.
- Hub worktree needs `STORE_API_URL` in its .env (uncommitted) or CheckoutFieldsTest fails on a missing env var (pre-existing environment need, not related).
- Seeded data: products/EAs/redirects created inside each test (no production data).
- Dry-run on a throwaway copy of the dev store DB (MariaDB 10.4, `tmp_slug_copy`, 22 products, dropped afterwards; the dev DB has no redirects/status columns yet because it is not migrated):
```
6 product(s) with a version token, 0 collision(s), 0 renamed.
gold-breakout-pro-mt5-v17 -> gold-breakout-pro-mt5 | trade-with-pat-mt5-v1142 -> trade-with-pat-mt5
the-invincible-mt5-ea-v122 -> the-invincible-mt5-ea | pink-volume-queen-mt5-v13 -> pink-volume-queen-mt5
3x-combo-ai-mt5-v32 -> 3x-combo-ai-mt5 | qa-hub-images-001-v10 -> qa-hub-images-001
```
- No migration added, so no MariaDB migration proof needed. `--apply` was only run in tests (test DB).

## Not checked / risks
- Image files live under `/images/eas/{old-slug}/`; stored URLs are unchanged, so existing images keep working after a rename. New uploads go to the new slug directory.
- The set review's own slug (`{product}-settings-guide`) is not renamed by the command.
- The `qa-hub-images-001-v10` item is a QA test product; the user should confirm the list before `--apply`.
- No browser/E2E check; frontend redirect + sitemap behaviour is read from code only (`applyRedirect` in src/lib/redirects.ts does a single-hop match on any path from `/api/redirects`; sitemap is built from API products, which expose only the current slug). Redirect cache TTL is 5 minutes (src/lib/redirects.ts), so a renamed URL may take up to 5 minutes to redirect.

## NEEDS: dev-frontend
None for redirects: product paths are handled by the existing generic handling. Lean check "old URL 301, new URL 200, sitemap only new" needs QA against a running stack.
