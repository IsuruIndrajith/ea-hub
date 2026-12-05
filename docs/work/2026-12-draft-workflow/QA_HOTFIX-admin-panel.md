# QA hotfix smoke: 2026-12-admin-panel-access (ea-store, commit 3a9d9ec), 2026-12-04

| ID | Check | Result | Evidence |
|---|---|---|---|
| 1a | AdminPanelAccessTest on main (temp worktree) | FAIL as expected | `registered customer cannot open admin panel` FAIL: "Expected 403 but received 200" (admin test passes). `Tests: 1 failed, 1 passed` |
| 1b | Same test on hotfix branch | PASS | `Tests: 2 passed (9 assertions)` |
| 2a | Register customer via /api/auth/register | PASS | 201, user id 7, token returned |
| 2b | Customer login to /admin denied | PASS | Livewire authenticate returned no redirect; GET /admin and /admin/products -> 302 to /admin/login |
| 2c | Admin login, /admin/products loads | PASS | authenticate redirect -> /admin; GET /admin 200 (Dashboard), GET /admin/products 200 (EAS) |
| 2d | Customer storefront API | PASS | GET /api/products 200; GET /api/me 200 and /api/me/orders 200 with token; /api/me/orders without token 401 |
| 3a | php artisan test (hotfix) | PASS | 147 passed (702 assertions) |
| 3b | pint --test | PASS | `{"tool":"pint","result":"passed"}` |

## Method notes
- Check 1: temp worktree `ea-store-qa-main` of main. A vendor junction to the hotfix worktree first made the test falsely pass on main (autoloader resolved to hotfix code). Redone with a real copy of vendor; main's `canAccessPanel` was `return true`. Worktree removed with `git worktree remove --force`.
- Check 2: served hotfix worktree with `php artisan serve --port=9100` (4 workers), env-only overrides (DB_DATABASE=ea_store_hf_qa, mysqldump copy of ea_store, own SESSION_COOKIE). No .env edits. Admin password (user 6) was reset IN THE COPY ONLY. Login driven by a Livewire HTTP script (no browser), so no screenshots.
- Observation, out of scope: admin page title still reads "ForexEA360 Content" (brand rule violation, not part of this hotfix).

## Not tested
Browser rendering of the Filament login error message; only HTTP status and redirects were checked.

## Cleanup
Server on 9100 stopped by PID (listener 5564), port confirmed free. DB ea_store_hf_qa dropped. Temp worktree removed. Hotfix worktree git status clean.

## Verdict: PASS
