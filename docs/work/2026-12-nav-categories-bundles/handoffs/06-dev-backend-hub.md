# 06 - dev-backend (ea-hub) - NCB-P1-04

Branch: `feature/2026-12-nav-categories-bundles-backend` (worktree `ea-hub-backend`), commit b109844.

## What changed
- Migration `2026_12_01_120000_create_ea_taxonomy_tables`: `ea_categories`, `currency_pairs`, pivots `ea_ea_category`, `currency_pair_ea`; seed (12 categories, 6 pairs) inside the migration, insert-if-missing by slug, never renames or reactivates. `down()` drops the 4 tables.
- Models `EaCategory`, `CurrencyPair`; `Ea::eaCategories()`, `Ea::currencyPairs()`.
- `EaForm`: section "Categories and pairs" after "EA details" (one CheckboxList per top-level category with active children, "Other" for top-level leaves, "Currency pairs"). Options read from DB (active, sort_order). Virtual `tax_*` fields handled by trait `Pages/SavesTaxonomy` (CreateEa/EditEa). Rows not offered by the form (inactive) keep their attachment on save.
- `PublishToStore`: payload keys `ea_categories` (leaf slugs) and `currency_pairs` (slugs), always present, active rows only, sort_order order. Legacy `categories` / `market` / `platform` / `supported_pairs` untouched.
- Resources "EA Categories" and "Currency Pairs" (Administration group): admin only view/create/edit; delete only for admin AND not attached to any EA (resource `canDelete`, and the edit-page/table delete actions are hidden accordingly); bulk delete off. Slug (and path) validated against `App\Support\ReservedSegments` (copy of the ea-store list, incl. `tools`, `shop`; path checks the first segment), plus slug/path format regex and uniqueness.
- Test fix: `CheckoutFieldsTest::test_publish_does_not_throw_guard_...` made a real HTTP call to localhost:9000 and failed whenever ea-store was not running (also fails on the docs checkout). Added `Http::fake()` there.
- Pint also normalised CRLF to LF in a few touched files (diff noise).

## Evidence
Environment note: `vendor` in the worktree is a junction to `ea-hub\vendor`, so Composer's PSR-4 map points at the OTHER checkout's `app/`. Plain `php artisan test` therefore cannot see new classes. I ran the suite with a prepended autoloader (outside the repo) that registers the worktree's `app/`, `database/`, `tests/` after Composer's: `APP_BASE_PATH=<worktree> php -d auto_prepend_file=<scratch>/prepend.php vendor/bin/phpunit`. Real `php artisan test` in a normal checkout needs no such trick.
```
Tests: 60, Assertions: 203, Skipped: 1.   (OK, but some tests were skipped)
(skipped = pre-existing sqlite-driver guard test; 0 failures, 0 errors)
$ ./vendor/bin/pint --test
{"tool":"pint","result":"passed"}
```
Migrate twice on a throwaway sqlite file (`DB_CONNECTION=sqlite DB_DATABASE=<scratch>/hub_throwaway.sqlite`, deleted afterwards; real DB not touched):
```
1st migrate: ... 2026_12_01_120000_create_ea_taxonomy_tables ... DONE
2nd migrate: INFO  Nothing to migrate.
12 cats, 6 pairs, taxonomy migration rows: 1
```
`git log --oneline feature/2026-12-nav-categories-bundles..HEAD`:
```
b109844 feat: ea-hub taxonomy tables, seed, EA form checkboxes, publish payload, taxonomy resources (NCB-P1-04)
```

## Tests per AC (tests/Feature/EaTaxonomyTest.php)
- P1-AC12 (hub): `test_seed_creates_12_categories_and_6_pairs_once_and_rerun_does_not_rename` (renamed + deactivated row survives two re-runs of the seed step; counts stay 12/6).
- P1-AC1 (hub): `test_publish_payload_contains_ticked_category_and_pair_slugs` (Http::fake; `["forex-ea-mt5"]`, `["xauusd"]`), `test_publish_payload_has_empty_arrays_when_nothing_ticked`.
- P1-AC10 + P1-AC11 (hub): `test_ea_form_saves_and_reloads_multiple_selections_and_new_pair_appears` (Livewire EditEa: saves/reloads several categories across groups + "Other", untick removes, a pair row created in DB shows up as an option and saves, no code change).
- P1-AC24 (hub): `test_reserved_segments_rejected_for_slug_and_path_first_segment` (`tools`, `shop` as slug, as first path segment, and pair slug).
- Delete/admin rules: `test_delete_blocked_while_attached_and_taxonomy_admin_only`.

## Not done / not verified
- No browser check of the Filament UI; only Livewire feature tests. Layout (columns) unreviewed visually.
- Not tested against MySQL (sqlite only). Local real DB has NOT been migrated; run `php artisan migrate` on it deliberately.
- Bulk action and `syncTaxonomy()` = P1-05 (not started). Re-publish of an EA whose categories were never ticked now sends `[]`, which REPLACES the store's pivot unless locked by an editor in the store (contract section 5). Tick categories in the hub before re-publishing existing EAs.
- Reserved list is duplicated from ea-store (`App\Support\ReservedSegments`); keep in sync.
- Slug/path are editable by any admin; renaming a slug in the hub desyncs it from the store (helper text warns).

NEEDS: dev-backend P1-05 (bulk action + `EaStoreClient::syncTaxonomy()`).
OPEN QUESTIONS: none.
