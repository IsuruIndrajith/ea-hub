# REVIEW - 2026-12-slug-version

Reviewer: reviewer agent (independent). Date: 2026-12-04.
Diff: `git diff feature/draft-workflow-backend...fix/slug-version-backend` in ea-hub-slug (8e12779 + merge 86a1902) and ea-store-slug (7aeabc5 + merge 9fd4fa8). Merge hunks from the draft-workflow fix cycles were ignored. Frontend read on `main` (src/lib/redirects.ts, src/server.ts); no frontend diff.

## Verdict: REQUEST CHANGES

There are four Major findings. Two of them break things now (set review re-sync returns a 500 after a rename, and the legacy "same EA" check is missing), and I proved both with probes. The rest of the change is well built: the redirect loop and chain handling works, the command is safe, and the slug-lock removal matches what the user asked for.

## Commands run (worktrees)
```
ea-store-slug  php artisan test       Tests: 218 passed (1076 assertions)
ea-store-slug  ./vendor/bin/pint --test  {"result":"passed"}
ea-hub-slug    php artisan test       Tests: 1 skipped, 115 passed (489 assertions)
ea-hub-slug    ./vendor/bin/pint --test  {"result":"passed"}
diff config/slugs.php + app/Support/SlugVersion.php (hub vs store): IDENTICAL
diff -w vs plain --stat: hub 268/18 vs 267/17 (one whitespace-only line), store identical; 0 CR chars in either diff
ForexEA360 in diff: 0. No .env/secret files in diff.
```
Probes ran against an in-memory SQLite database only. The scripts are in the scratchpad and were not committed:
```
store: 2) new product slug gold-v1 exists, redirect still: YES (shadows new product)
store: 5) hub re-sync with its old slug: Illuminate\Database\UniqueConstraintViolationException ... UNIQUE constraint failed: set_reviews.slug
hub:   legacy EA not detected: created #2 slug=gold-titan   (existing EA "Gold Titan" v10 with legacy slug gold-titan-v10, MT5)
regex: "V2 Trend" => trend | "Pro V8 Engine" => pro-engine | "Gold EA v2 MT5" => gold-ea-mt5
       "Gold EA V 6.16" => gold-ea-v-616 | "Gold EA v6_16" => gold-ea-16 | "Gold EA 2.0" => gold-ea-20
       "Gold Scalper 2000", "MT5", "AI 3 Pairs", "Forex 4 Hour", "1-Minute Scalper" kept intact
ReDoS: 150k-char input stripped in 0.002s (fixed-width lookarounds, no nested quantifiers)
```

## Major

**M1. After any store slug rename, the hub's set review sync returns a 500.**
- Where:
  - ea-store-slug `app/Http/Controllers/Api/SetReviewSyncController.php:34-38`
  - ea-hub-slug `app/Actions/PublishSetReviewToStore.php:68`
  - ea-store-slug `app/Models/Product.php:79`
- What happens: the hub keys the set review by `product_slug = $ea->slug`. When the store renames a product, `Product.php:79` re-points the existing set review to the new slug. The hub still sends the old slug, so `firstOrNew(['product_slug' => old])` builds a second set review. That record has `product_id` null and the same `slug` (`{old}-settings-guide`), which hits the unique index on `set_reviews.slug`. Proven by probe 5.
- Who is hit:
  - Every product renamed by `products:strip-slug-versions`, because legacy hub EAs keep their versioned slug (`Ea.php:162`).
  - Every product whose slug an editor changes in Filament (now allowed in every status).
  - Any legacy EA renamed in the hub ("Gold Titan v10" becomes "Gold Titan v11", which is exactly the flow the hub message recommends): its hub slug changes while the store slug does not.
- Fix (smallest): send `external_id` (`ea-hub:ea:{id}`) in the set review payload. In the store, resolve the product by `external_id` first, then the set review by `product_id`, and fall back to `product_slug` only when neither matches. Add a test: sync the set review, rename the product, sync again, and assert a 200 with one set review.

**M2. The hub's "same EA, new version" check misses every existing EA.**
- Where: ea-hub-slug `app/Models/Ea.php:141`.
- What happens: `slugConflict` compares only `slug = baseSlug(name)`. Every EA created before this change has a versioned slug (`gold-titan-v10`, made by the old generator and the 2026_11_11 migration). So "Gold Titan v11" on MT5 is created as a second Ea with slug `gold-titan` and a new `external_id`. Proven by the hub probe.
- What follows:
  - If the store command has not run yet, the store creates a second product `gold-titan`, and the command then reports the old one as a collision.
  - If the command has run, the store returns the new 422. The guard only works on the store side, after the duplicate already exists in the hub.
- Fix: in `slugConflict`, also match existing slugs whose version-free form equals `$base`. For example, fetch the candidates `where('slug', $base)->orWhere('slug', 'like', $base.'-%')` and keep the ones where `SlugVersion::strip($slug) === $base`. An alternative is a matching hub command that strips the hub slugs. Add a test with a legacy versioned slug.

**M3. An old redirect overrides a product that later takes the old slug.**
- Where:
  - ea-store-slug `app/Models/Product.php:74-77`
  - ea-store-slug `app/Models/Redirect.php:37`
  - ea-store-frontend `src/server.ts:54` (redirects run before rendering)
- What happens: a redirect from `/product/X` is deleted only inside `productMoved`, which runs only for a product with `published_at` that renames into X. If a product that has never been published is created with slug X or renamed to X, the 301 stays. This can happen through a sync, the Filament unique rule (which checks only `products`), or the command (`$taken` at `StripSlugVersions.php:23` checks products only). Once that product is published it can never be reached, and its URL 301s to another EA. Proven by probe 2.
- Fix: in `Product` `saved`, when the record was just created or its slug changed, run `Redirect::where('from_path', '/product/'.$p->slug)->delete()`, whatever `published_at` is. Add a test.

**M4. The version regex strips name tokens that are not at the end ("V2 Trend" becomes `trend`).**
- Where: `config/slugs.php:11` (identical in both repos).
- What happens: the user said "Don't strip numbers that are part of the real name". The pattern matches `vN` anywhere in the slug, so "V2 Trend" gives `trend`, "Pro V8 Engine" gives `pro-engine` and "Gold EA v2 MT5" gives `gold-ea-mt5`. In the hub this happens silently on create. In the store, the command's dry-run would at least show it.
- What it misses (false negatives): "V 6.16" gives `gold-ea-v-616`, and "v6_16" gives `gold-ea-16`, which strips only part of the version and is worse than not stripping. "Version6" is not stripped. A bare "2.0" is not stripped, which is the right call.
- All six real versioned slugs in the dev DB have the version at the end.
- Fix: anchor the patterns to the end and allow repeats, for example `'/(?:-(?:v|ver|version)-?\d+)+$/'`. Optionally add `(?:-\d+)*` for `v6-16`. Then add "V2 Trend" and "Pro V8 Engine" to both data providers.

## Minor

- **m1. No test enforces that the two copies are identical.** `config/slugs.php` and `app/Support/SlugVersion.php` are byte-identical today, but no test checks it, only the comment at `config/slugs.php:3`. Put the same data-provider table in both test suites (hub `tests/Feature/EaManagementTest.php` slugCases, store `tests/Feature/SlugVersionTest.php` test_strip_table), or add a test in each repo that asserts the sha1 of the patterns array.
- **m2. A rename and its redirect are not atomic outside Filament.**
  - The command (`StripSlugVersions.php:37`) and the sync write the slug, then run `productMoved` in a separate transaction (`Product.php:76`).
  - If the process is killed between the two writes, or `productMoved` throws (for example, an old slug longer than 182 chars fails the 191-char `from_path` check), the slug is changed without a redirect. Re-running the command cannot heal this, because the slug no longer has a version.
  - Filament's EditRecord uses its own transaction, so the editor path is fine.
  - Fix: wrap each command rename in `DB::transaction`.
- **m3. Re-pointing only matches exact paths.** `Redirect.php:38` matches only an exact `to_path`. Targets written as absolute site URLs (`https://top10ea.com/product/old`) or with a query string are not re-pointed, which leaves a 2-hop chain. Low likelihood, since product redirects are created relative.
- **m4. Two side effects of the 5-minute frontend cache** (`src/lib/redirects.ts:4`):
  - Right after a rename, the old URL returns 404 for up to 5 minutes. The handoff already notes this.
  - If a slug is renamed A to B and back to B to A within that window, a stale A->B 301 can be served, and browsers may cache it permanently.
  - Accept and document this in the editor warning ("may take up to 5 minutes"), or add a cache-bust hook.
- **m5. Internal links inside content are not rewritten.** Spec item 5 says internal links use the new slug, but stored markdown links to `/product/{old}` are left unchanged and rely on the 301 (one hop). That is acceptable, but it should be noted as a deviation.
- **m6. The conflict message can point to a trashed EA.** `slugConflict` uses `withTrashed()` (`Ea.php:141,146`), so the message can tell the editor to "open that EA" when it is in the trash. Add "(deleted, restore it)" when `$other->trashed()`.

## Nit
- **n1. The hub and store can suggest different `-N` slugs.** The hub suggestion (`Ea.php:146`) checks only hub slugs, and the store's `freeSlug` checks only store slugs.
- **n2. The slug lock is now cosmetic.** `EditProduct.php:188` locks `slug` on any change, but the sync never writes `slug` on an existing product anyway (`ProductSyncController.php:203`). It is harmless.

## Checked and OK
- **Redirect loops and chains:**
  - from == to is impossible, because `wasChanged('slug')` is checked first.
  - A->B->A deletes the A->B row, then creates B->A (`Redirect.php:37-39`).
  - Rows pointing at the old path are re-pointed. The validator in `saving` still runs on each write.
  - `getOriginal` in `updated` is still the old value (Laravel syncs originals after the event), and the tests cover it.
- **Leading slashes and open redirects:** the slug regex (Filament + sync) forbids `/`, `productMoved` builds `/product/{slug}`, and `Redirect` saving normalises and rejects `//`. On the frontend, `applyRedirect` requires `^\/(?![/\\])` and a `//product/x` pathname does not match any row.
- **`from_path` uniqueness:** a DB unique index (191) plus a validator check. `updateOrCreate` keyed on `from_path`.
- **Unpublished-then-renamed:** `published_at` is kept, so a 301 is created. It points to a draft URL (404) until the product is republished, which is the expected behaviour.
- **Mass updates bypassing events:** no `saveQuietly`, `withoutEvents` or query-builder slug updates on products in `app/`.
- **`set_reviews.product_slug` cascade:** a query-builder update at `Product.php:79`. SetReview has no events that depend on it.
- **The command:**
  - Dry-run is the default and `--dry-run` wins over `--apply`.
  - Collisions are skipped (empty result, duplicate proposals, slug already taken).
  - It is idempotent, because renamed rows no longer match `hasVersion`.
  - It is never scheduled.
  - Caveat: the `$taken` check is part of M3, and the missing transaction is m2.
- **Slug lock removal:** the slug is editable in every status, with a live regex and unique check, the `/product/` prefix, a full-URL helper, and a warning hint once a slug of a product with `published_at` set is edited. This matches request item 2, and the replaced test asserts it (DraftWorkflowTest).
- **Sync 422:** it matches API_CONTRACT.md. `suggested_slug` is always present, `errors.slug` is set, nothing is written, and `$owner` is non-null on this path because `match()` returns false only when a slug owner exists.
- **ReDoS:** none.
- **Scope:** no unrelated changes, debug code or TODOs.

## Not reviewed
- No browser or E2E check of the 301, the 200 or the sitemap against a running stack (that is for QA).
- No `--apply` against a MariaDB copy.
- The frontend sitemap and canonical code were taken from the handoff and the API shape, not re-read.
- Hub UI not exercised in a browser.

---

# Re-review - fix cycle 1 (hub 8ec475e, store 2b0bfeb) - 2026-12-04

## Verdict: REQUEST CHANGES

All the findings from the first review are fixed. Re-checking them found one new Blocker, in the rollout path for legacy rows. It must be fixed before `--apply` runs on real data.

## Commands run (worktrees)
```
ea-store-slug  php artisan test           Tests: 229 passed (1100 assertions)
ea-store-slug  ./vendor/bin/pint --test   {"result":"passed"}
ea-hub-slug    php artisan test           Tests: 1 skipped, 126 passed (502 assertions)
ea-hub-slug    ./vendor/bin/pint --test   {"result":"passed"}
diff config/slugs.php + SlugVersion.php hub vs store: IDENTICAL; both suites assert sha1 9bbeb713...3b01
```

## Previous findings
| # | Status | Evidence |
|---|---|---|
| M1 | Fixed when the product has an `external_id`. Still fails for products without one (see B1). | `probe2`: "5) with external_id: ok, set reviews=1, product_slug=silver". "5b) no external_id (legacy unowned product): UniqueConstraintViolationException" |
| M2 | Fixed | `hub.php`: creating "Gold Titan v11" on MT5 next to the legacy `gold-titan-v10` now throws a ValidationException that names EA #1 |
| M3 | Fixed | `probe`: "2) new product slug gold-v1 exists, redirect still: no" (`Product.php` created/updated hooks) |
| M4 | Fixed | "V2 Trend" gives `v2-trend` and "Pro V8 Engine" gives `pro-v8-engine`. "V 6.16", "v6_16" and "Version6" all give `gold-ea`. "Gold Scalper 2000", "AI 3 Pairs", "Forex 4 Hour", "1-Minute Scalper" and "MT5" are kept. A 150k-char input takes 0.001s, so no ReDoS. Accepted limits: "Volume Viper V3" gives `volume-viper` (a version at the end is treated as a version), and "Gold EA 2.0" gives `gold-ea-20` (bare numbers are left alone, as the handoff says) |
| m1 | Fixed | Both suites assert the same sha1 (hub `tests/Feature/EaManagementTest.php:103`, store `tests/Feature/SlugVersionTest.php:74`) |
| m2 | Fixed | `StripSlugVersions.php:38` uses `DB::transaction`, so the redirect is written in the same transaction |
| m6 | Fixed | `Ea.php` returns a "deleted EA ... Restore that EA" message |

## QA legacy item: redirect when `published_at` is set or the status is or was published (`Product.php:80`)
Probe results (`probe2`):
```
/product/n-draft     -> none          (draft, never public)
/product/n-in_review -> none          (in_review only)
/product/r2          -> none          (in_review -> draft + rename in one save)
/product/u           -> /product/u-x  (published -> draft + rename in one save)
/product/lg          -> /product/lg-x (published, published_at NULL legacy row)
```
All five cases are correct. One limit remains: a legacy row that was unpublished before this change has status `draft` and `published_at` NULL, so renaming it creates no redirect. Accept it, or backfill `published_at`.

## Blocker

**B1. A hub re-sync after `--apply` creates a duplicate product and deletes the 301 when the product has no `external_id`.**
- Where:
  - ea-store-slug `app/Http/Controllers/Api/ProductSyncController.php` `match()` (external_id lookup first, then slug)
  - `app/Http/Controllers/Api/SetReviewSyncController.php:36-42`
  - `app/Models/Product.php` `created` hook
- Why it applies now: the dev store DB has no `external_id` column yet (`php artisan tinker`: "Unknown column 'external_id'"). After the migration, every existing product therefore has a NULL `external_id`. Old hub EAs keep their versioned slug (`Ea.php`, where the slug is recomputed only when the name changes).
- What happens:
  1. The command renames `legacy-mt5-v13` to `legacy-mt5` and creates the 301.
  2. The next hub product sync sends `external_id=ea-hub:ea:5, slug=legacy-mt5-v13`. Neither lookup matches, so the sync creates a new draft product with the old slug.
  3. The `created` hook (M3 fix) then deletes the 301.
  4. The set review sync for that EA throws a UniqueConstraintViolationException (5b above).
- Proven (`probe3`):
  ```
  after apply: ...,legacy-mt5 | redirect: {"/product/legacy-mt5-v13":"/product/legacy-mt5"}
  after hub re-sync: products=4 [... {"slug":"legacy-mt5","status":"published","external_id":null}, {"slug":"legacy-mt5-v13","status":"draft","external_id":"ea-hub:ea:5"}] redirects=0
  ```
- Fix (smallest): in both sync controllers, when neither external_id nor slug matches, follow an active redirect from `/product/{slug}` and match that product. In the product sync, do this only if the product is unowned, then let the existing `frozen()` or update path adopt the `external_id`. Add a test: apply, then re-sync with the old slug, and assert one product, the 301 still in place, and a set review sync that returns 200.
- An alternative is a documented runbook: re-sync every EA from the hub before `--apply`, so that each product gets its `external_id`. Nothing in the code enforces this today, so the redirect fallback is the safer fix.

## Nit
- **n3.** For a legacy match the M2 message says the existing EA "already uses the URL slug gold-titan", but its stored slug is `gold-titan-v10`. This is only a wording issue.

Still open from the first review, accepted as follow-ups: m3, m4, m5, n1, n2.

## Not reviewed
- No E2E check of the 301, the 200 or the sitemap.
- Not re-run on MariaDB (the dev handoff reports a run on a throwaway copy).
- The hub-side REVIEW.md and QA report were committed in 8ec475e. This re-review section is not committed.
