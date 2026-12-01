# Handoff 05 - dev-backend - 2026-12-nav-categories-bundles (NCB-P1-03)
Status: done (code + tests). Not browser-verified, no screenshots (see "Not done").
Summary: ea-store Filament now has a "Categories and pairs" tab on the product edit page, locks set only on real value change, a "Locked ..." indicator, a "Release to ea-hub" header action, and EA Categories / Currency Pairs resources.

Repo / branch: ea-store, `feature/2026-12-nav-categories-bundles-backend`
```
fe2005e feat: Filament categories/pairs tab, lock-on-change, release action, taxonomy resources (NCB-P1-03)
73600e0 feat: taxonomy tables, seed, public API and product filters (NCB-P1-01)
```
(`git log --oneline main..HEAD`)

Files (ea-store):
- modified: `app/Filament/Resources/ProductResource.php` (tab, `taxonomyGroups()`, `pairOptions()`), `app/Filament/Resources/ProductResource/Pages/EditProduct.php` (fill, lock detection, pivot sync in `afterSave`, subheading indicator, release action)
- new: `app/Filament/Resources/EaCategoryResource.php`, `CurrencyPairResource.php` + their `Pages/` (List/Create/Edit), `tests/Feature/FilamentTaxonomyLockTest.php`
- untouched: sync controllers, set_review_data handling, legacy Category, public API, frontend, ea-hub code.

How it works:
- Tab: one section per top-level category that has active children (leaf checkboxes), "Other" for top-level leaves, then Currency pairs. Options are active rows ordered by sort_order, read from DB at form build.
- Lock keys (exact): `ea_categories`, `currency_pairs`, `short_description`, `extended.description_md`, `extended.images`, `thumbnail_url`. A key is added only if the submitted value differs from the stored one (text compared trimmed, CRLF normalised; images compared as file/alt/section rows; taxonomy compared on the ids the tab can show). No change = `locked_fields` unchanged (stays null).
- Pivots with ids the tab cannot show (inactive rows) are preserved on save.
- Indicator: page subheading "Locked (ea-hub will not overwrite): a, b" (`data-testid="locked-indicator"`), only when locks exist.
- Release: header action, visible only when locked; modal with checkbox list of locked keys + confirmation; removes selected keys (null when none left).
- Resources: name, parent (top-level only, not self), heading, intro, meta title/description, sort order, active. Slug/path (categories) and slug (pairs) are disabled for non-admins, so not saved by them. Admin = `users.is_admin` (this repo has no roles table). Create/delete admin only. Reserved check is a form rule with message `"tools" is a reserved URL segment (the site itself uses it). Choose a different one.` (path: first segment checked); model-level guard from P1-01 still backs it.

Criteria and tests (all in `tests/Feature/FilamentTaxonomyLockTest.php`):
- R2 save without change adds no lock: `test_save_without_changes_adds_no_lock_and_keeps_taxonomy`; `test_set_review_data_is_saved_as_before_and_never_locked`
- P1-AC2 UI: `test_ac2_adding_mt4_and_changing_short_description_locks_both_and_shows_indicator`; `test_pairs_description_and_gallery_locks_use_exact_keys`; `test_unchecking_all_categories_is_a_real_change`
- P1-AC4: `test_ac4_release_then_sync_overwrites`; `test_release_action_hidden_when_nothing_locked`
- P1-AC11 store: `test_ac11_rename_category_is_served_by_api_and_new_pair_is_listed`
- P1-AC24 form message: `test_ac24_reserved_slug_and_path_show_a_clear_message`
- admin-only: `test_editor_cannot_change_slug_create_or_delete`

Evidence:
```
$ php artisan test
Tests:    88 passed (380 assertions)
Duration: 10.54s
$ ./vendor/bin/pint --test
{"tool":"pint","result":"passed"}
```
Filtered run of the new class: 10 passed (64 assertions).

Not done / not verified:
- No screenshots: I did not serve the app in a browser; the tab and indicator are verified through Livewire tests only (`assertSee` on the indicator markup).
- thumbnail lock only fires when a (new) file is chosen; clearing the upload is not treated as a change (existing code never cleared it).
- Not tested on MySQL.

Risks and follow-ups:
- Existing behaviour: Filament `FileUpload` only hydrates files that exist on the `ea_images` disk. For a product whose stored gallery URLs point at files not on that disk (e.g. hub-imported remote URLs), the first save already drops those rows; that is now also reported as a real change and locks `extended.images`. That is truthful but surprising; worth a QA look.
- Deleting a category sets children's `parent_id` to null (FK nullOnDelete) and removes pivots; no "block while attached" guard in ea-store (spec only asks admin-only).
- Release action works on `locked_fields` only; it does not trigger a sync (next ea-hub publish does).

NEEDS: qa (browser check of tab, indicator, release modal; test on seeded data).
NEEDS: dev-backend P1-04/05 (ea-hub side) unchanged.
OPEN QUESTIONS: none new.
