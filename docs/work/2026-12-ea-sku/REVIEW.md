# REVIEW - 2026-12-ea-sku (SKU-6)

Reviewer: independent, read-only. Date: 2026-12-05.
Store: `ea-store-sku`, `git diff fix/slug-version-backend...feature/ea-sku-backend` (merge-base 2b0bfeb, 1 commit 8bd89c4).
Frontend: `ea-store-frontend-sku`, `git diff main...feature/ea-sku-frontend` (1 commit ceaf957).
Hub: `ea-hub-sku` 8ec475e..HEAD is docs only (no code), as the spec says.

## Verdict: REQUEST CHANGES

The design is sound and matches the spec and GATE 1. The lock guard, publish gate, sync rules, backfill and API are correct and tested.
Two small store fixes are needed before merge (M1, M2). Nothing is wrong in the frontend.

## Commands run (output)
```
ea-store-sku  php artisan test          -> Tests: 243 passed (1277 assertions)
ea-store-sku  ./vendor/bin/pint --test  -> {"tool":"pint","result":"passed"}
ea-store-sku  git merge-tree --write-tree fix/slug-version-backend feature/ea-sku-backend -> clean (exit 0)
              (slug-version has moved on to 62b7c9a; that commit adds no publish-path tests, so the SKU gate does not break it)
frontend      npx vitest run src/test/ea-sku.test.tsx -> 1 file, 7 passed
frontend      npx tsc --noEmit -> 9 errors. All are in other files or in lines this diff did not change: product.$slug.tsx 439 and 793 are the old 438 and 792, shifted by the new import
frontend      npx prettier --check EaSku.tsx ea-sku.test.tsx -> clean
frontend      git ls-files --eol -> every changed file is i/lf; the diff is 53 lines, so there is no CRLF/LF churn
```

## Blocker
None.

## Major

**M1. The table placeholder is a Windows-1252 byte, not UTF-8: the "EA ID" column shows the replacement character instead of "—".**
`ea-store-sku/app/Filament/Resources/ProductResource.php:236` `->placeholder('<0x97>')`.
- `iconv -f utf-8` fails at 236:96. `file` reports "Non-ISO extended-ASCII text", but the base file was UTF-8.
- Blade's `e()` uses `ENT_SUBSTITUTE`. `htmlspecialchars("\x97", ...)` returns `efbfbd` (U+FFFD), so every product without a SKU shows "�" in the list (AC8).
- The file is now mixed-encoding, and some editors and tools will refuse or re-encode it.
- Fix: replace the byte with the UTF-8 em dash (E2 80 94), or use `'-'`. Add `->assertSee('—')` to `test_ac8`.

**M2. The digit count is unbounded, so one long SKU breaks "Suggest next ID" and the backfill. The hub token can do this with one request.**
- The regex allows any number of digits: `app/Models/Product.php:51` `[1-9]\d{pad,}`. `maxLength(32)` and the sync rule `max:32` (`ProductSyncController.php:47`) allow up to 26 digits.
- `nextSkuNumber()` (`Product.php:62-68`) casts the stored value with `(int) substr(...)`.
- A 20+ digit value saturates to `PHP_INT_MAX`, `+1` turns it into a float, and `formatSku(int $n)` throws a `TypeError`. Proven:
  `TypeError: f(): Argument #1 ($n) must be of type int, float given`.
- The value can come from:
  - `sku_suggestion: "T10EA-99999999999999999999999999"` on a new draft (`ProductSyncController.php:203-205`)
  - an admin typo in the form
- What breaks: every "Suggest next ID" click and `products:assign-skus` return a 500 until someone finds and clears the value.
- A smaller version of the same problem: a valid but large value such as `T10EA-80000` permanently jumps the sequence, because gaps are not filled (by design).
- Fix (one line): cap the digits in `skuPattern()`, for example `[1-9]\d{pad,5}` (up to T10EA-999999). This needs a one-line spec note, because AC2 says "T10EA-10000 and above". Add a test.

## Minor

**m1. Sync suggestion squatting (asked in the brief).**
- A token holder can claim any free, valid SKU on a new draft (`ProductSyncController.php:203-205`). An admin who then types that SKU on another EA gets the clean "This EA ID is already used by another EA." message.
- To take the number back, the admin clears it on the draft, which is editable because a draft is never locked.
- Acceptable: the token is internal, the hub sends nothing today, and the editor's value wins.
- The real harm is M2 (crash, and sequence inflation). With M2 capped, this is fine.

**m2. Races give a raw 500, not a validation message.**
- Validation checks uniqueness before the write, so the normal duplicate case gets the clean form error (AC3, tested).
- A true same-moment race hits the unique index and gives a raw `QueryException` in three places:
  - two admins saving the same suggested number
  - the sync suggestion check-then-write (`ProductSyncController.php:204`, inside the transaction, so it rolls back)
  - a race between `changeSku` and another save
- The spec accepts this, and no duplicate is ever stored. Optional fix: catch `UniqueConstraintViolationException` in the sync and drop the suggestion.

**m3. The model guard can be bypassed by paths that skip Eloquent events (asked in the brief).**
`saving` (`Product.php:144-146`) does not fire for:
- `Product::where(...)->update([...])` and `DB::table('products')`
- `saveQuietly` / `updateQuietly` / `withoutEvents`

I grepped `app`, `database/seeders` and `routes`: no such path writes products today. The backfill uses `$p->update()` and only touches rows with no SKU, so the guard never fires there. The sync writes `sku` only when the stored value is null, through `update()`/`create()`.
The one-shot flag is reset in `finally` (`Product.php:109-113`), so an exception does not leave it set. It is a per-instance private property, so it cannot leak to other instances.
`changeSku()` is the only override path (one caller, `EditProduct.php:125`). The log line is written after a successful update, and `test_ac6` asserts it.
Fix: none needed now. Note in the spec §10 that query-builder and quiet saves bypass the guard; §10 still says "There is no model-level guard", which GATE 1 changed.

## Nit
- `Product::changeSku()` (`Product.php:106`) does not check the format or that the product is locked. It relies on the Filament rule. A programmatic `changeSku('')` stores null on a public EA and logs it as a "change". Consider calling `skuRule` or rejecting empty values.
- Changing the SKU to the same value (`EditProduct.php:121`, the rule ignores the record's own id) logs a no-op "changed" line with old = new.
- `AssignProductSkus.php:20-23`: `nextSkuNumber()` is read before the `lockForUpdate` select. The dry run also takes row locks. Both are harmless at this size, and a collision rolls back the whole apply.
- `.env.example` does not document `SKU_REQUIRED_FOR_PUBLISH`.
- Frontend `src/routes/product.$slug.tsx:1`: the new import sits above the third-party imports, while the other `@/components` imports are at lines 11-14.

## Focus items checked (no finding)
- **Migration** (`2026_12_06_100000_add_sku_to_products.php:13-21`):
  - `string('sku', 32)->nullable()->unique()`: 32 chars is far under the 191 limit.
  - `down()` drops the unique index, then the column.
  - Dev proved it on MariaDB 10.4.32 (handoff 01). I did not rerun it.
- **Normalisation** (`Product.php:43-46`):
  - trim and uppercase, and empty becomes null
  - the regex is built from config with `preg_quote` (`Product.php:48-53`)
  - the validation message is built from config (`Product.php:84`)
  - "Suggest next ID" ignores gaps by design, ignores other formats (tested with `LEGACY-9`), saves nothing until Save, and hides when locked
- **Lock:**
  - The rule matches slug-version: `wasPublic(true)` = original `published_at` not null OR original status published (`Product.php:92-98`). The `Product.php:169` slug rule also counts a status that was published before this save, so the two are equivalent for the lock.
  - The form field is disabled and not dehydrated when locked (`ProductResource.php:79-80`). `test_ac5` proves a Livewire save with a changed state leaves the DB value unchanged.
- **Publish:**
  - The guard is behind the config flag and added last (`Product.php:34-39`).
  - The message comes from the existing `transitionTo` path (`Product.php:135-136`), and it is the only publish path (`EditProduct.php:49`).
  - The publish action saves the form first, and the locked SKU is not dehydrated, so the gate sees the stored SKU.
- **Sync:**
  - The suggestion is used only for a new product or a non-frozen draft whose SKU is null, and only when it is valid and free (`ProductSyncController.php:203`).
  - A raw `sku` goes to `ignored_fields` and the warning log (`ProductSyncController.php:53`).
  - Frozen products return before `store()` (`:70-71`).
  - All of this is tested.
- **Backfill** (`AssignProductSkus.php`):
  - Dry run is the default. `--apply --dry-run` is a dry run.
  - Order is `created_at`, then `id`. Products that already have a SKU are skipped.
  - It writes in one transaction, a second run proposes 0, and the exit code is 0. All tested.
- **API** (`Http/Resources/ProductResource.php:62`):
  - `sku` comes from the one resource used by the list (paginated and plain), the detail and the sync response (`ProductController.php:50,53,80`). The list endpoints change in the same way, as the contract says. `test_ac13` covers both.
  - Unpublished SKUs are exposed only through the existing preview-token path.
- **DraftWorkflowTest:** the edits only give the publish-path products a SKU and add ", EA ID (SKU)" to the expected gate messages. No assertion was weakened.
- **Frontend:**
  - `offers.sku` is only inside the offers spread, which exists only when `buy_url` is set (`seo.ts:179`). It is omitted when the SKU is falsy, it is never top level, and it goes through `ldScript`. The test proves `<` is escaped.
  - `EaSku` returns null for null, undefined and "".
  - Types: `sku?: string | null` (`data/products.ts:124`) works with `exactOptionalPropertyTypes`, and no new tsc errors.
  - No new dependencies, and the risk warning is not touched.
- **SSR question:** nothing in the code makes the line client-only.
  - The loader awaits `ensureQueryData(productQuery)` (`product.$slug.tsx:23-27`).
  - `ProductPage` reads `Route.useLoaderData()` synchronously.
  - `EaSku` is a plain component with no effect, `ClientOnly`, `Suspense` or `typeof window`.
  - So the line is in the SSR HTML. React SSR writes it as `EA ID: <!-- -->T10EA-0008` (proven with `renderToString`). A grep for `EA ID: T10EA-0008` on raw HTML therefore fails. Grep `data-testid="ea-sku"` instead.
  - Other possible causes of the dev's empty result are the mock API failing during SSR or a truncated stream. QA should confirm with `curl -s <url> | grep -o 'data-testid="ea-sku"[^<]*<!-- -->T10EA-[0-9]*'` against a seeded or mocked API.
  - Optional nit: render ``{`EA ID: ${sku}`}`` to get one text node.
- **Scope and hygiene:**
  - No debug code, TODOs, secrets or generated files. `routeTree.gen.ts` was not committed, and `.env` is git-ignored.
  - No "ForexEA360", guarantee or urgency text in either diff.
  - I did not run `git stash`.

## Not reviewed / not run
- No QA report (SKU-5) exists in this folder yet. This review does not replace QA.
- MariaDB migrate/rollback was not rerun; I relied on the dev handoff output.
- The full frontend vitest suite, `npm run build` and `npm run lint` were not run. Lint fails repo-wide on CRLF ("Delete ␍"), and that is not caused by this diff.
- No live SSR or browser check of the product page.
- The merged result (sku branch on top of slug-version 62b7c9a) was checked for conflicts only. Its test suite was not run.
- Production backfill (GATE 2) is out of scope.

## Re-review - fix cycle 1 (2026-12-05)

Scope: the fix commit `34a582c` in ea-store-sku, a sanity check of the merge `bd70acc`, and hub docs `812d6af`. Read-only.

### Verdict: APPROVE

### Commands (output)
```
ea-store-sku @34a582c  php artisan test                        -> Tests: 252 passed (1369 assertions)
                       php artisan test --filter ProductSkuTest -> 17 passed (207 assertions)
                       ./vendor/bin/pint --test                 -> {"tool":"pint","result":"passed"}
iconv -f utf-8 on every file changed in 34a582c                 -> all valid UTF-8
placeholder bytes (ProductResource.php:243)                     -> 27 e2 80 94 27  ('—', UTF-8)
```

### Merge sanity check (bd70acc)
- `git diff c186742 bd70acc --stat` matches the original SKU diff exactly (10 files, +483/-10).
- `git diff 8bd89c4 bd70acc --stat` contains only the slug-version changes (7 files, +153/-6).
- The merge resolved nothing by hand. `git grep` finds no conflict markers in app, tests, config, database or routes.
- `fix/slug-version-backend` (c186742) is an ancestor of HEAD.

### Findings
- **M1 fixed.** `app/Filament/Resources/ProductResource.php:243` now has the UTF-8 em dash. The whole file is valid UTF-8 again.
  - The "×" in "800×600px" is intact. Because of the new `use` line it is now at line 168 (it was at 161). The count of "×" in the file is the same as in the base.
  - `test_fc1_table_shows_dash_for_empty_sku` asserts the dash.
- **M2 fixed.** `config/sku.php:8` adds `max_digits` = 6, and `Product::skuPattern()` (`Product.php:48-54`) builds `[1-9]\d{pad,max_digits-1}` from config. I checked every overflow path:
  - **Form and table:** input goes through `skuRule`, which uses the capped regex.
  - **`nextSkuNumber`:** it only counts SKUs that match the capped regex, so a value is at most 6 digits and can never overflow an int.
  - **`formatSku`** (`Product.php:57-63`): a number with more than `max(pad, max_digits)` digits throws a `DomainException`.
  - **"Suggest next ID":** it catches that exception and shows a notification (`ProductResource.php:119-125`).
  - **Backfill:** `formatSku` throws inside `DB::transaction`, so everything rolls back. The command catches the exception, prints "... Nothing was written." and exits with code 1 (`AssignProductSkus.php:20-41`).
  - **Sync:** it uses only `skuPattern()`, so a 20-digit suggestion is ignored (tested).
  - **`changeSku`:** it validates against the capped rule (tested with 20 digits).
  - Tests: `test_fc1_digits_are_capped_and_suggest_does_not_500`.
- **Nits fixed:**
  - `changeSku` (`Product.php:112-127`) now normalizes, runs `required` plus `skuRule`, and throws `InvalidArgumentException` for an empty, invalid or taken value. A same-value change returns early, with no update and no log line. Tested.
  - `.env.example` now documents `SKU_REQUIRED_FOR_PUBLISH`.
  - Spec §4 and §10 are updated.

### Remaining nits (non-blocking, no action needed for merge)
- With a misconfiguration where `max_digits <= pad`, `skuPattern()` still allows `pad+1` digits (`max($pad + 1, ...)`, `Product.php:51`), but `formatSku` caps at `pad`. This cannot happen with the shipped config (pad 4, max 6).
- `tests/Feature/ProductSkuTest.php:284-285`: the same `assertNull` line appears twice.
- Spec §10 (`01-spec.md:61`) says "tinker or a command cannot bypass the lock". Query-builder updates and `saveQuietly`/`withoutEvents` still bypass it (m3). No code path does this today.
- The `change_sku` action (`EditProduct.php:124-129`) does not catch the new `InvalidArgumentException`. It is only reachable in a race after the form rule has passed, which is the same accepted risk as m2.
- From the first review, still open and accepted: the frontend import order (`product.$slug.tsx:1`), and the backfill reading `nextSkuNumber()` before taking the lock.

### Not re-reviewed
- The frontend: it is unchanged since ceaf957, which was already approved above.
- MariaDB migrate/rollback (unchanged).
- The slug-version content itself, beyond confirming the merge is clean.
- `REVIEW.md` was committed in hub `812d6af` by someone else. This appended section is uncommitted.
