# Handoff 03 - dev-backend - 2026-12-nav-categories-bundles (NCB-P1-01 + NCB-P1-02)
Status: done (store/API side). Filament UI (P1-03) not started.
Summary: ea-store now has `ea_categories`, `currency_pairs`, pivots and `products.locked_fields`, seeded inside the migration (insert-if-missing). New public endpoints `/api/ea-categories` and `/api/currency-pairs`; `/api/products` gets filters, sort and opt-in pagination, and `ea_categories` / `currency_pairs` fields. Sync honours editor-field locks (GATE 2 decision 3 scope: set_review_data untouched), the taxonomy endpoint exists, and reserved slugs (incl. `tools`) are rejected at model level.

Repo / branch / commits: ea-store, `feature/2026-12-nav-categories-bundles-backend`
```
73600e0 feat: taxonomy tables, seed, public API and product filters (NCB-P1-01)
```
(one commit covers P1-01 and P1-02; `git log --oneline main..HEAD` shows only this). API_CONTRACT.md is written in ea-hub docs, NOT committed (orchestrator commits).

Files changed (ea-store):
- new: `database/migrations/2026_12_01_100000_create_ea_taxonomy_tables.php`, `app/Models/EaCategory.php`, `app/Models/CurrencyPair.php`, `app/Support/ReservedSegments.php`, `app/Support/TaxonomySeed.php`, `app/Services/TaxonomySync.php`, `app/Http/Controllers/Api/{EaCategory,CurrencyPair,ProductTaxonomy}Controller.php`, `tests/Feature/TaxonomyApiTest.php`, `tests/Feature/ProductSyncLockTest.php`
- modified: `app/Models/Product.php` (relations, `locked_fields` cast), `app/Http/Resources/ProductResource.php`, `app/Http/Controllers/Api/ProductController.php`, `app/Http/Controllers/Api/ProductSyncController.php`, `routes/api.php`
- docs: `docs/work/2026-12-nav-categories-bundles/API_CONTRACT.md` (ea-hub repo, uncommitted)
- untouched: Filament resources/pages, legacy `categories`, SetReviewSyncController, set_review_data handling, frontend, ea-hub code.

Criteria covered (test names, file `TaxonomyApiTest` = T, `ProductSyncLockTest` = S):
- P1-AC12 store: T `test_ac12_migration_seeds_12_categories_and_6_pairs_once_and_does_not_rename_back` (also ran migrate:fresh twice, below)
- P1-AC14 API: T `test_ac14_products_without_taxonomy_are_unchanged_in_list_and_detail`; legacy `categories` untouched (existing suite still green)
- P1-AC15: S `test_ac15_payload_without_taxonomy_keys_leaves_pivots_untouched`, `test_ac15_payload_without_thumbnail_and_short_description_leaves_them_untouched`, `test_present_thumbnail_and_short_description_are_written_when_unlocked_and_explicit_null_clears`
- P1-AC16: S `test_ac16_same_payload_twice_gives_identical_state`
- P1-AC17: T `test_ac17_pagination_is_opt_in_and_per_page_is_clamped` (60 products: no params = 60, `per_page=2` = 2 + meta, `per_page=1000` = 48)
- P1-AC18 API: T `test_ac18_inactive_product_is_hidden_everywhere_and_not_counted` (404 on detail kept; existing PublishedOnlyFilterTest green)
- P1-AC24 store: T `test_ac24_reserved_slug_or_first_path_segment_is_rejected_at_model_level`; S `test_reserved_unknown_slug_is_422`
- P1-AC2 store: S `test_ac2_locked_taxonomy_and_text_are_kept_and_reported`, `test_ac2_locked_extended_subkeys_kept_rest_replaced`, `test_locked_short_description_also_keeps_extended_short_description`, `test_locked_extended_key_is_not_nulled_when_payload_has_no_extended`
- P1-AC3: S `test_ac3_unlocked_taxonomy_is_overwritten_by_hub`
- P1-AC4 store: S `test_ac4_released_key_is_overwritten_on_next_sync`
- Spec P1.4 rules 1-7: S `test_present_list_replaces_pivots_and_empty_list_clears`, `test_unknown_slug_creates_inactive_row_and_is_reported`, `test_group_slug_is_422_and_nothing_is_written`, `test_sync_never_modifies_locked_fields_and_hub_owned_fields_are_never_locked`, `test_requires_internal_token`
- Taxonomy endpoint: S `test_taxonomy_endpoint_replaces_and_leaves_absent_keys`, `test_taxonomy_endpoint_respects_locks_unknown_group_and_404`, `test_taxonomy_endpoint_rejects_malformed_input`
- Endpoints/filters: T `test_filters_and_sort`, `test_ea_categories_endpoint_shape_order_and_inactive_hidden`, `test_currency_pairs_endpoint_shape`, `test_inactive_taxonomy_row_is_not_in_product_fields_or_filter`

Evidence:
```
$ php artisan test            (in-memory sqlite via phpunit.xml)
Tests:    78 passed (316 assertions)
Duration: 6.37s
$ ./vendor/bin/pint --test
{"tool":"pint","result":"passed"}
```
(before this: 77 passed / 1 failed on my own assertSame ordering in a new test; fixed to assertEquals and re-run green.)

migrate:fresh twice: DB = a throwaway sqlite file `ea-store/storage/ncb_local.sqlite` set via `DB_CONNECTION=sqlite DB_DATABASE=<file>` env override (the local `.env` points to MySQL `ea_store`, which I did NOT touch; file deleted afterwards). Both runs finished `2026_12_01_100000_create_ea_taxonomy_tables ... DONE`; afterwards `12 cats, 6 pairs`.

curl against `php artisan serve --port=9001` on that sqlite file (3 products, product 1 tagged forex-ea-mt5), truncated:
- `GET /api/products` -> `{"data":[{"id":1,"slug":"ea-1",...,"categories":[],"ea_categories":["forex-ea-mt5"],"currency_pairs":[],"price":99,...,"is_purchasable":false},{"id":2,...},{"id":3,...}]}` (no links/meta; id order)
- `GET /api/products?per_page=2` -> `{"data":[{"id":3,"slug":"ea-3",...},{"id":2,"slug":"ea-2",...}],"links":{"first":".../api/products?page=1","last":".../api/products?page=2",...}` (popular order: reviews desc; meta present, truncated in my capture)
- `GET /api/ea-categories` -> `{"data":[{"slug":"forex-ea","path":"forex-ea","name":"Forex EA","parent_slug":null,...,"sort_order":10,"product_count":1},{"slug":"forex-ea-mt4",...,"product_count":0},{"slug":"forex-ea-mt5","path":"forex-ea\/mt5",...,"product_count":1},...`

Not done / not verified:
- Filament UI, lock-setting from the edit form, "Release to ea-hub", taxonomy resources: P1-03 (locks are set directly in tests). The existing EditProduct page was not edited; I did not open it in a browser (only the full test suite ran). Note EditProduct's `mutateFormDataBeforeSave` still sends whole `extended`; it does not set locks yet.
- No test on MySQL (sqlite only). `json` column and `foreignId` constraints are standard.
- Taxonomy sync of a product while it is `is_active=false` works (internal endpoint).

Risks and follow-ups:
- Behaviour change on live data (approved GATE 2): after deploy, sync no longer nulls `thumbnail_url`/`short_description` when keys are absent; editor edits made before deploy are not locked (Option A), so the first re-publish still overwrites `extended`.
- `short_description` lock also freezes `extended.short_description` (per GATE 2 plan); `skipped_locked` reports a key only when the payload contained it.
- `product_count` of a group = distinct active products across its children (spec said "sum"; distinct avoids double counting an EA tagged MT4 and MT5). Say if you want the literal sum.
- `GET /api/products` default order: no param at all = id order (strictly unchanged); any new param without `sort` = popular (reviews desc, id asc). A group slug in `?ea_category=` matches nothing (groups are never assigned).
- A `page` beyond `last_page` returns 200 with empty data; the frontend must render the 404.
- Sync returns 201 on create (as before) and 200 on update; `skipped_locked` / `created_inactive` are top-level siblings of `data`.
- Unknown slug creation of an inactive pair/category uses `path=slug`; if that collides with an existing `path` (unique) the sync would 500. Unlikely; not guarded.
- Sync wraps writes in a DB transaction; group/reserved slugs are rejected before any write.
- `/shop` -> `/tools` is a frontend job; `tools` is already in the reserved list.
- `docs/api-contract.md` in ea-hub is still the stale one (FU-01); the new file is API_CONTRACT.md in the work folder.

NEEDS: dev-backend (P1-03): Filament tab, lock indicator, lock-on-real-change in `EditProduct::mutateFormDataBeforeSave`, release action, taxonomy resources (reuse `App\Support\ReservedSegments`).
NEEDS: dev-backend (P1-04/05): ea-hub payload keys and `syncTaxonomy()` per API_CONTRACT.md sections 5-6.
NEEDS: dev-frontend: use API_CONTRACT.md for `/api/ea-categories`, `/api/currency-pairs`, product filters and pagination.
OPEN QUESTIONS: 1. Group `product_count`: distinct (current) or literal sum? 2. Should `?ea_category=<group slug>` include its children's products? (Currently empty; frontend uses leaf slugs only.)
