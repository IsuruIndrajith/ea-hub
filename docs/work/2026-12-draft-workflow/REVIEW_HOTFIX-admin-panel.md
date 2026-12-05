# Review: hotfix 2026-12-admin-panel-access (ea-store)

Reviewer: reviewer agent (independent). Date: 2026-12-04.
Worktree: `ea-store-hotfix`, branch `hotfix/2026-12-admin-panel-access`, commit 3a9d9ec. Read-only review; no branch switch, no code edits.

## Verdict: APPROVE

No Blocker or Major findings. The fix closes the hole; the Minor items can wait for later tickets.

## Evidence (commands run in the worktree)

- `git diff --stat main...hotfix/2026-12-admin-panel-access`: 2 files, `app/Models/User.php` (+1/-1) and `tests/Feature/AdminPanelAccessTest.php` (new, 39 lines).
- `php artisan test`: **147 passed (702 assertions)**, 0 failed (in-memory SQLite, from `phpunit.xml:26-27`).
- `php artisan test --filter AdminPanelAccessTest`: 2 passed (9 assertions).
- `php artisan route:list --path=admin` / `--path=livewire` / `--except-vendor`: the full route map is listed below.
- `git ls-files | grep -i .env`: only `.env.example` is tracked. The worktree `.env` is not committed.

## Checklist results

### 1. Completeness: no bypass of `canAccessPanel`
- There is only one panel. `bootstrap/providers.php` registers only `AdminPanelProvider`, and `app/Providers/Filament/` contains only `AdminPanelProvider.php` (id `admin`, path `admin`, `AdminPanelProvider.php:27-28`).
- All `/admin/*` routes are `filament.admin.*`. There are no custom `/admin` routes, and `routes/web.php` only has `/`.
- `Filament\Http\Middleware\Authenticate` aborts with 403 when `! $user->canAccessPanel($panel)` (`vendor/filament/filament/src/Http/Middleware/Authenticate.php:32-36`). It is in `authMiddleware` (`AdminPanelProvider.php:55-57`).
- Livewire: `POST /livewire/update` is not in the panel route group. However, Filament v3.3.57 globally registers `Authenticate` as Livewire persistent middleware (`vendor/filament/filament/src/FilamentServiceProvider.php:83-89`), so component updates from panel pages run the same `canAccessPanel` check. `livewire/upload-file` and `livewire/preview-file` need signed URLs that are only issued to a rendered component.
- Filament v3 `Login::authenticate()` rejects a `FilamentUser` that fails `canAccessPanel`, so a customer cannot sign in through `/admin/login`.

### 2. Mass assignment of `is_admin`
- `User::$fillable` is only `name`, `email`, `password` (`app/Models/User.php:29-33`). `is_admin` is not fillable.
- `AuthController::register` passes `$request->validate([...])` output (name/email/password only) to `User::create` (`app/Http/Controllers/Api/AuthController.php:16-22`), so an extra `is_admin` key is dropped twice.
- No profile-update endpoint exists. The `auth:sanctum` group has only logout, me, orders, license download and checkout (`routes/api.php`). There is no Filament User resource.

### 3. Cast and null handling
- `'is_admin' => 'boolean'` (`app/Models/User.php:55`). The column is `boolean()->default(false)`, not nullable (`database/migrations/2026_11_07_105818_add_is_admin_to_users_table.php:15`). `(bool) null === false`, so a null value denies access.

### 4. Dependencies on non-admin panel access
- There is no `app/Policies` directory and no `Gate::`/`authorize(` usage in `app/`. The only other `is_admin` read is `EaCategoryResource.php:30` (admin-only delete), which is consistent with the fix.
- `FilamentTaxonomyLockTest` `login(false)` (`tests/Feature/FilamentTaxonomyLockTest.php:31-34`) uses `Livewire::test` (no HTTP middleware) and still passes. The full suite is green.

### 5. Scope
- The diff contains only the one-line fix and its test. It has no secrets, no `.env`, no debug code and no TODOs. The removed comment `// or restrict by email/role later` is resolved by this change.

## Findings

### Blocker
None.

### Major
None.

### Minor
- M1 `tests/Feature/AdminPanelAccessTest.php:17-20`: no test sends `is_admin: true` to `/api/auth/register` and then asserts that `is_admin` is false or that `/admin` returns 403. The code is safe today, but a future `$fillable` or `$request->all()` change would reopen the hole silently. Fix: add `'is_admin' => true` to the register payload in the existing customer test. The current 403 assertions then cover it.
- M2 `tests/Feature/AdminPanelAccessTest.php`: the test does not cover the `/admin/login` form path or a `livewire/update` call from a non-admin. These paths are covered by Filament internals (see 1 above), so the risk is low. Optional: add a test where a non-admin posts the Filament login form and is not authenticated.
- M3 (deploy, not code): the handoff data check shows users 1 and 5 with `is_admin=0` and no orders or tokens. If either is staff, they lose panel access when this deploys. Set `is_admin=1` for real staff on production before or with the deploy. Production has not been checked.

### Nit / out of scope (pre-existing, not in this diff)
- N1 `app/Providers/Filament/AdminPanelProvider.php:30`: `->brandName('ForexEA360 — Content')`. The forbidden former brand name is still in the store backend. Open a separate ticket; do not fix it in this hotfix.
- N2 `app/Http/Controllers/Api/AuthController.php:54,59`: `/api/me` and the register/login responses serialize the full user, including `is_admin`. This is not exploitable, but it exposes the role flag to the storefront. Consider an API resource later.

## Not reviewed
- Production database contents and the actual staff accounts.
- Filament internals beyond the `Authenticate` middleware, persistent-middleware registration and login check named above.
- A live HTTP test against a running server. The test was not run against the pre-fix code (`main`) to show it fails there.
- The `ea-hub` and frontend repos (not touched by this hotfix).
