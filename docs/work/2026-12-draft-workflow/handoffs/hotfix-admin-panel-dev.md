# Handoff: hotfix 2026-12-admin-panel-access (dev-backend)

Worktree: ea-store-hotfix, branch hotfix/2026-12-admin-panel-access (base main 224ce88). Not merged, not pushed.

## Change
- app/Models/User.php: `canAccessPanel()` now returns `(bool) $this->is_admin` (was `true`). There is no is_active column on users, so no extra condition. Same flag the Filament resources use (`auth()->user()?->is_admin`).
- tests/Feature/AdminPanelAccessTest.php (new, 2 tests): user created via POST /api/auth/register gets 403 on /admin, /admin/products, /admin/set-reviews, /admin/bundles; admin (is_admin=true) gets 200 on all four.
- Existing tests relying on non-admin panel access: none failed. FilamentTaxonomyLockTest has a `login(false)` path; it still passes (it uses Livewire directly).

## Results
- `php artisan test`: 147 passed (702 assertions), 0 failed.
- `./vendor/bin/pint --test`: {"tool":"pint","result":"passed"}
- Note: tests need a `.env` in the worktree (some SEO tests file_get_contents .env). I copied .env.example and ran key:generate; .env is gitignored, not committed.
- Not run: the new test against the old code (no stash allowed); the 403 assertions would have been 200 before the fix.

## Data check (local ea_store, SELECT only, no emails/names)
is_admin=1: 1 user. is_admin=0: 4 users.
| id | created_at | orders | API tokens |
|---|---|---|---|
| 1 | 2026-11-08 19:33 | 0 | 0 |
| 2 | 2026-11-08 19:48 | 5 | 3 |
| 4 | 2026-11-13 04:12 | 1 | 3 |
| 5 | 2026-11-14 06:51 | 0 | 0 |
The DB does not record whether a user came from the register flow. Users 2 and 4 have orders and API tokens, so they are certainly storefront customers. Users 1 and 5 have neither; they could be staff or test accounts. With one admin existing, check ids 1 and 5 before deploy; if either is staff, set is_admin=1 first. Production DB not checked.
