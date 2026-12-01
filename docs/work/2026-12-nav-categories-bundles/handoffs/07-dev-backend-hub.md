# 07 - dev-backend (ea-hub) - NCB-P1-05

Branch: `feature/2026-12-nav-categories-bundles-backend` (worktree `ea-hub-backend`), commit on top of b109844.

## What changed
- `EaStoreClient::syncTaxonomy(slug, categories, pairs)`: POST `/api/internal/products/{slug}/taxonomy`, returns the raw Response (caller classifies).
- `App\Actions\AssignTaxonomy`: per EA, updates pivots (Add = `syncWithoutDetaching`, Replace = `sync`), then if store on posts the EA's full resulting ACTIVE category and pair slugs (same lists and `$ea->slug` that PublishToStore sends). 404 = not in store; 2xx with non-empty `skipped_locked` = kept by editor; other 2xx = updated; other status or exception = failed (reported, loop continues, hub pivots stay updated).
- `EasTable`: bulk action "Assign categories and pairs" (outside the delete group, so no admin check: admin and editor). Modal reuses `EaForm::categoryFields()` (made public) for grouped category checkboxes, pair checkboxes (same options query as the form), mode Add (default)/Replace, "Also update the live store copy" (default on).
- Notification: `N updated / N not in store / N kept by editor / N failed` (warning colour if any failed); store off: `N updated in ea-hub only (store not touched)`. Never deletes EAs.

## Evidence
```
php artisan test (worktree, plain)
Tests: 1 skipped, 64 passed (243 assertions)
./vendor/bin/pint --test
{"tool":"pint","result":"passed"}
git log --oneline feature/2026-12-nav-categories-bundles..HEAD
(see final report / git; P1-04 b109844 + P1-05 commit)
```

## Tests (tests/Feature/AssignTaxonomyBulkTest.php, Livewire ListEas + Http::fake)
- `test_ac13_three_eas_mixed_store_outcomes_as_editor` - P1-AC13: editor role, 3 EAs (unlocked / locked / not in store), Source Code + EURUSD, Add, store on: all 3 have selections in hub, request body asserted, 3 requests, notification text `1 updated / 1 not in store / 1 kept by editor / 0 failed`.
- `test_replace_mode_sends_exactly_the_selection` (admin)
- `test_add_mode_sends_union_of_existing_and_selected`
- `test_store_off_sends_no_http` (+ hub-only notification)
- `test_store_500_counts_failed_and_loop_continues` (2 requests sent, pivots updated, `1 updated ... 1 failed`)

## Not done / not verified
- "Locked in the store" is simulated by the faked `skipped_locked` response; no real ea-store call made.
- No browser check of the modal layout.
- Inactive categories/pairs are not sent to the store; in Replace mode they are dropped from the hub pivot only if not ticked (modal offers active options only, and Replace uses exactly the selection).
- Store failures are logged via `report()`, per-EA reasons are not shown in the notification.

NEEDS: qa verification.
OPEN QUESTIONS: none.
