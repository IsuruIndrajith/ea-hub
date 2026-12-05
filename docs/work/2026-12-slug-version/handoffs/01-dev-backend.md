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

## Fix cycle 1
- M1: hub set-review payload now sends `external_id`; store resolves the product by external_id (fallback slug), then the set review by `product_id` (fallback `product_slug`), and always writes the current `product_slug`. Test: sync, rename, sync again gives 200, same record, no duplicate.
- M2: `Ea::slugConflict` also matches legacy slugs whose version-free form equals the new slug (same platform = same EA). Test with `gold-titan-v10`.
- M3: `Product` `created`/`updated` delete any redirect from `/product/{slug}`. The command treats redirect paths as available. Tests added.
- M4: one end-anchored pattern (`config/slugs.php`, identical in both repos); only trailing mt4/mt5 may follow the version. Same table in both suites (V2 Trend, V3 Killer, Pro V8 Engine, v6_16, V 6.16, Gold EA v6 MT5, Forex 4 Hour). "Pro EA 2.0" -> `pro-ea-20` is NOT stripped (bare numbers are left alone; config follow-up for the user).
- m1: both repos assert the same sha1 of the pattern list. m2: command wraps rename+redirect in `DB::transaction` (sync and Filament are already transactional). m6: soft-deleted EA gives a "deleted EA, restore it" message.
- QA item: redirect is created when `published_at` is set OR current/original status is `published` (legacy rows have NULL `published_at`). No migration/backfill. Test: NULL published_at product renamed by command and by editor gets a 301.
- Counts: store 229 passed (1100 assertions), pint passed. Hub 126 passed, 1 skipped (502 assertions), pint passed.
- Throwaway copy of dev store DB (MariaDB 10.4, migrated; 22 products, 20 published, 17 with NULL published_at), dropped afterwards. Dry-run and apply list (0 collisions, 6 renamed; re-run finds none):
  gold-breakout-pro-mt5-v17 -> gold-breakout-pro-mt5, trade-with-pat-mt5-v1142 -> trade-with-pat-mt5, the-invincible-mt5-ea-v122 -> the-invincible-mt5-ea, pink-volume-queen-mt5-v13 -> pink-volume-queen-mt5, 3x-combo-ai-mt5-v32 -> 3x-combo-ai-mt5, qa-hub-images-001-v10 -> qa-hub-images-001.
  Redirects created: 6 rows, `/product/{old}` -> `/product/{new}`, 301 each, for those six paths.
- Follow-ups left: m3 (re-point absolute/query targets), m4 (5-minute frontend redirect cache warning), m5 (stored markdown links not rewritten), n1, n2.

## Fix cycle 2
- B1: when neither external_id nor slug matches, the product sync and the set-review sync resolve the active redirect `/product/{payload slug}` to its target product (`Redirect::productBehind`). The product sync accepts it only when that product has no external_id or the same one, then claims it (external_id written, slug and 301 untouched). Test: legacy product (external_id NULL), `--apply`, hub re-sync with the old slug gives one product, 301 still present, external_id set; set-review sync with the old slug twice gives 200 and one set review on the same product. probe3 result: `after hub re-sync: products=3 [gold, gold-v1, legacy-mt5 (external_id ea-hub:ea:5)] redirects=1` (no duplicate, redirect kept).
- m-A: the command table shows the original slug in "old slug"; asserted in a test on the output.
- m-B/n3: the legacy-block message names the stored slug (`gold-titan-v10`); asserted.
- Counts: store 231 passed (1112 assertions), hub 126 passed + 1 skipped (503 assertions); pint --test passed in both.
- Follow-ups left: m-C, m-D, plus m3, m4, m5, n1, n2 from cycle 1.

## Fix cycle 3
- R2: one shared guard `Redirect::claimableBehind($slug, $ext)`, used by the product sync and the set-review sync. A redirect hands over a product only when `SlugVersion::strip(payload slug) === product slug` (the version-strip rename) AND the product's external_id is null or equal to the payload's.
- R1: the set-review sync uses the same guard, so another external_id can never attach to an owned product (its set review stays untouched; the payload gets no product).
- R3: when the old slug is held by a 301 to a product owned by another external_id, the product sync returns 422 with `suggested_slug` (owner named in the message); nothing is created and the 301 stays.
- Tests (store SlugVersionTest): R3, R1 and R2 scenarios, plus the cycle 2 legacy rollout test, all pass.
- The original probe3/probe4 files were no longer in the scratchpad; I wrote `probe34.php` there with the same scenarios. Result: P3 (legacy rollout re-sync) 200, 1 product, external_id set, 301 kept. P4A (other ext, old slug of an owned product) 422, still 1 product, 301 kept. P4C (manual redirect to an unrelated product) 200, unrelated product's external_id stays NULL, the hub EA gets its own product.
- Counts: store 234 passed (1124 assertions), hub 126 passed + 1 skipped (503 assertions); pint --test passed in both.
- Follow-ups left: m-C, m-D, m3, m4, m5, n1, n2.
