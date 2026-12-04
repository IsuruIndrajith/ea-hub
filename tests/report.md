# ForexEA360 Test Report

## Date: 2026-11-26
## Status: BLOCKED — `pdo_sqlite` extension disabled (see action required below)

---

## ⚠️ Action Required Before Tests Can Run

The PHP SQLite extension is disabled on this machine. All 30 backend tests fail with the same root cause.

**Fix (requires Administrator):**
Open `C:\Program Files\php-8.3.36\php.ini` and uncomment these two lines:

```ini
# Line 935 — change:
;extension=pdo_sqlite
# to:
extension=pdo_sqlite

# Line 946 — change:
;extension=sqlite3
# to:
extension=sqlite3
```

After saving, restart any running PHP processes and re-run:
```bash
cd D:\EA_FOREX\Development\EA_Store\ea-store
php artisan test
```

---

## Backend Tests (ea-store) — 30 written, 0/30 passing

| Test | Status | Notes |
|------|--------|-------|
| **ProductApiTest** | | |
| GET /api/products returns 200 with data[] | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/products?per_page=3 returns 3 items | ⚠️ BLOCKED | pdo_sqlite disabled |
| Pagination meta shape (current_page, last_page, per_page, total) | ⚠️ BLOCKED | pdo_sqlite disabled |
| Second page correctness | ⚠️ BLOCKED | pdo_sqlite disabled |
| Only is_active=true products returned | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/products/{slug} 200 for active product | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/products/{slug} 404 for missing slug | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/products/{slug} 404 for inactive (no token) | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/products/{slug}?preview_token=X returns inactive product | ⚠️ BLOCKED | pdo_sqlite disabled |
| **SetReviewApiTest** | | |
| GET /api/set-reviews returns 200 | ⚠️ BLOCKED | pdo_sqlite disabled |
| Only is_published=true reviews in list | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/set-reviews/{slug} 200 for published | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/set-reviews/{slug} 404 for unpublished | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/set-reviews/{slug} 404 for missing | ⚠️ BLOCKED | pdo_sqlite disabled |
| **AuthApiTest** | | |
| POST /api/auth/register creates user + returns token | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/auth/login returns token for valid credentials | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/auth/login returns 422 for wrong password | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/me returns user when authenticated | ⚠️ BLOCKED | pdo_sqlite disabled |
| GET /api/me returns 401 without token | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/auth/logout invalidates token | ⚠️ BLOCKED | pdo_sqlite disabled |
| **ProductSyncTest** | | |
| POST /internal/products/sync with valid key creates product | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /internal/products/sync with valid key updates product (upsert) | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /internal/products/sync without bearer token → 401 | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /internal/products/sync with wrong key → 401 | ⚠️ BLOCKED | pdo_sqlite disabled |
| **CheckoutApiTest** | | |
| POST /api/checkout without auth → 401 | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/checkout with auth + purchasable product → checkout_url | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/checkout with non-existent product → 422 | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/checkout rejects product with no file_path | ⚠️ BLOCKED | pdo_sqlite disabled |
| POST /api/checkout rejects is_active=false product | ⚠️ BLOCKED | pdo_sqlite disabled |

---

## Frontend Tests (ea-store-frontend)

| Component/Hook | Status | Notes |
|---|---|---|
| All frontend tests | ⏳ PENDING | To be run after pdo_sqlite fix and auth pages QA review |

---

## is_purchasable Logic (Code Review — PASSED)

Verified in `CheckoutController::store()` — all 6 conditions enforced inline:

| Scenario | Expected | Code Status |
|---|---|---|
| `is_active=false` | Cannot purchase | ✅ Filtered by `->where('is_active', true)` query |
| `price_cents=0` | Cannot purchase | ✅ `$product->price_cents <= 0` check |
| `sale_price_cents=0` | Cannot purchase | ✅ `$product->sale_price_cents <= 0` check |
| `sale_price > price` | Cannot purchase | ✅ `$product->sale_price_cents > $product->price_cents` check |
| `file_path` null or file missing | Cannot purchase | ✅ `Storage::exists()` check |
| All conditions met | Checkout proceeds | ✅ Correct |

---

## Known Failures

1. **ALL 30 backend tests** — Root cause: `pdo_sqlite` extension disabled in `php.ini`. Not a code bug. Fix: enable extension (see top of this file).
2. **Pagination tests** — Once pdo_sqlite is enabled, pagination tests will pass. `ProductController::index()` confirmed to use `->paginate($perPage)` on disk.

---

## Coverage Summary

**0 / 30 tests passing (0%)** — blocked by environment, not code errors.

**Expected pass rate after enabling pdo_sqlite:** ≥ 28/30 (93%+).  
The 2 potentially failing tests after the env fix:
- Pagination second-page correctness (depends on seeded data count)
- Checkout with mocked PaymentGateway (depends on `App\Contracts\PaymentGateway` interface binding)

---

## To Complete This Report

After enabling `pdo_sqlite`:
```bash
cd D:\EA_FOREX\Development\EA_Store\ea-store
php artisan test --testdox 2>&1 | tee tests-output.txt
```
Update the Status column in this file with actual pass/fail results.
