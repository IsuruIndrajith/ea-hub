# Handoff 01 - dev-backend - 2026-12-ea-sku (SKU-1, SKU-2, SKU-3)

Status: DONE, ready for dev-frontend and QA. Repo ea-store, worktree ea-store-sku, branch feature/ea-sku-backend, commit 8bd89c4 (base 2b0bfeb).
ea-hub: no change needed (confirmed).

## What changed
- Migration `2026_12_06_100000_add_sku_to_products`: `products.sku` varchar(32) NULL, unique index `products_sku_unique`; down() drops index and column.
- `config/sku.php`: prefix `T10EA-`, pad 4, `required_for_publish` = env `SKU_REQUIRED_FOR_PUBLISH` (default true).
- `Product`: normalizing mutator (trim, uppercase, empty to null), `skuPattern()`, `formatSku()`, `nextSku()`, `skuRule()` (format + unique closure for forms), `wasPublic()`, `skuLocked()`, `changeSku()` (the only override path: one-shot flag, then Log::warning `product sku changed after publish` with product_id, old, new, user_id), `missingForPublish()` adds "EA ID (SKU)" last behind the flag.
- Model lock guard (GATE 1): `saving` throws `DomainException` when the SKU changes on a locked product (was public = published_at set or status published, and a non-empty stored SKU) unless inside `changeSku()`. Tinker `$p->sku='X'; $p->save()` fails (tested).
- Filament: "EA ID (SKU)" field in the SEO tab (helper text exact per AC9, validation messages, "Suggest next ID" suffix action, disabled + not dehydrated + hint "Locked: this EA has been published." when locked); header action "Change EA ID" (admin, visible only when locked, confirmation, same rules); table column "EA ID" (searchable, sortable, "—").
- Sync: optional `sku_suggestion`; `sku` joins `ignored_fields`. API `ProductResource` returns `sku`.
- Command `products:assign-skus` (dry-run default, `--dry-run` accepted, `--apply` in one transaction, creation order created_at then id, continues after the current max, skips products that have a SKU).
- Existing tests in DraftWorkflowTest adjusted: publish-path tests now give the product a SKU; the gate-message tests expect "EA ID (SKU)".
- API_CONTRACT.md written (this folder).

## Tests (data: products created inside each test on the sqlite test DB; no production data)
`tests/Feature/ProductSkuTest.php`, 15 tests covering AC1-AC13 (AC5 includes the tinker guard; AC6 asserts the log line).
```
php artisan test   -> Tests: 243 passed (1277 assertions)
./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
```

## Migration and backfill proof on MariaDB 10.4.32 (throwaway copy `ea_store_sku_qa`, mysqldump of dev `ea_store`, dropped afterwards)
Copy was behind: 4 pending migrations (robots/og, redirects, status/external_id, mine) ran cleanly.
```
sku  varchar(32)  YES  UNI  NULL
products 0 products_sku_unique 1 sku A ... BTREE        (Non_unique=0)
status counts: draft 2, published 20; all sku NULL
```
Dry-run (nothing written, `assigned = 0` afterwards): 22 SKUs proposed, in created_at/id order:
```
 9 OilVector X MT5 published 2026-11-13 04:22:34 T10EA-0001
10 Gold Breakout PRO MT5 published 11-13 04:24:11 T10EA-0002
11 Trade With Pat MT5 published 11-13 04:28:54 T10EA-0003
12 AI Golden Life MT5 published 11-13 04:37:20 T10EA-0004
13 The Invincible MT5 EA published 11-13 05:35:42 T10EA-0005
14 Pink Volume Queen MT5 published 11-13 08:58:02 T10EA-0006
15 Hedgehog MT5 published 11-13 10:13:16 T10EA-0007
16 Osloma FlipPro MT5 published 11-29 20:09:23 T10EA-0008
17 voluptatem consectetur consequatur published 11-30 11:46:01 T10EA-0009
18 nesciunt rem sunt published 11-30 11:46:18 T10EA-0010
19 illo quia adipisci published 11-30 11:47:09 T10EA-0011
20 asperiores odio omnis published 11-30 17:44:51 T10EA-0012
21 dolore perferendis impedit published 11-30 18:13:20 T10EA-0013
22 natus autem nam published 11-30 18:38:02 T10EA-0014
23 3X COMBO AI MT5 published 11-30 18:52:20 T10EA-0015
24 QA P2FU EA A published 12-02 08:45:17 T10EA-0016
25 QA P2FU EA B draft 12-02 08:45:41 T10EA-0017
26 QA P2FU EA C published 12-02 08:45:41 T10EA-0018
27 QA Hub Images 001 published 12-04 11:33:56 T10EA-0019
28 QA Backfill 001 published 12-04 11:40:05 T10EA-0020
29 QA FC1 draft 12-04 11:44:35 T10EA-0021
30 X published 12-04 11:45:08 T10EA-0022
```
Apply on the copy: "22 SKUs written."; counts total 22, assigned 22, distinct 22, T10EA-0001..T10EA-0022. Re-run: "Dry run: 0 SKUs proposed". `migrate:rollback --step=1`: column gone, 22 rows intact.
Note for GATE 2: this list comes from a dev DB copy with QA rows (ids 24-30). Production will differ; run the dry-run there and show the list. `--apply` was never run on the dev or production DB.

## Notes / risks
- Only admins exist, so "admin override" = the explicit "Change EA ID" action with confirmation (as in the spec).
- Concurrent saves of the same SKU: unique index protects; a same-millisecond race gives a raw DB error.
- The model guard throws DomainException (not a validation error) for programmatic changes; the form never triggers it (disabled, not dehydrated).
- A local uncommitted `.env` (from .env.example) and `vendor/` exist in the ea-store-sku worktree; not committed. Test runs used the default sqlite config.

NEEDS: dev-frontend: `sku` on the Product type, "EA ID: <sku>" line, `offers.sku` in JSON-LD (see API_CONTRACT.md).
Leftover processes: none started.

## Fix cycle 1 (review M1, M2, nits; m1-m3 left accepted)
Merge of final slug-version: clean, no conflicts.
- M1: lone 0x97 byte in `ProductResource.php` `->placeholder()` replaced with UTF-8 "—" (the valid UTF-8 "×" at line 161 is untouched). `iconv -f utf-8 -t utf-8` over every php file in app, config, database, tests: no bad files. Test `fc1 table shows dash for empty sku` (assertSee "—").
- M2: `config/sku.php` `max_digits` = 6. Regex `^T10EA-(\d{pad}|[1-9]\d{pad,max-1})$` from config (`T10EA-10000` and `T10EA-999999` valid; 7+ digits invalid). `formatSku()` throws DomainException past max_digits; "Suggest next ID" shows a danger notification (no 500); the backfill prints the error, writes nothing, exits 1. Test `fc1 digits are capped...`: 20-digit form value rejected, 7-digit rejected, `T10EA-999999` accepted, 20-digit `sku_suggestion` ignored with 200, suggest at max notifies, backfill exit 1. Spec 01-spec.md format line updated.
- Nits: `changeSku()` validates with `skuRule` and refuses empty (InvalidArgumentException); same value is a no-op with no log line (test `fc1 change sku validates empty and noop`). `SKU_REQUIRED_FOR_PUBLISH=true` added to .env.example. Spec section 10 now describes the model-level guard.
- Counts: `php artisan test` 252 passed (1369 assertions); `./vendor/bin/pint --test` {"result":"passed"}.
