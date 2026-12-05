# REVIEW - 2026-12-draft-workflow (DW-7)

Reviewer: independent, read-only. Date: 2026-12-04.
Diffs reviewed (base = unmerged hub-images fix):
- ea-store `git diff fix/2026-12-hub-images-backend...feature/draft-workflow-backend` (835d2d8, 12 files)
- ea-hub `git diff fix/2026-12-hub-images-backend...feature/draft-workflow-backend` (61bf068 + docs, 20 files)
Read: 00-request.md (GATE 1 overrides), 01-spec.md, MIGRATION_PLAN.md, handoffs/01-dev-backend.md. No QA report exists yet (DW-6 not run).

## Verdict: REQUEST CHANGES

The core is sound: the product sync can no longer publish, mass assignment is closed, transitions are admin-only and enforced
in the model, the frozen re-import really skips content, images and localizer downloads, and public queries are unchanged.
Two things block a clean "admin-only, frozen" release: the token can still change taxonomy on published products (GATE 1 freeze),
and the store admin panel accepts any storefront customer account (pre-existing, but it defeats "only admins use the backend").

## Evidence (commands run by the reviewer)
```
ea-store  php artisan test          -> Tests: 181 passed (899 assertions)
ea-store  ./vendor/bin/pint --test  -> {"tool":"pint","result":"passed"}
ea-hub    php artisan test          -> Tests: 1 skipped, 100 passed (450 assertions)
ea-hub    ./vendor/bin/pint --test  -> {"tool":"pint","result":"passed"}
both: diff grep for ForexEA360 = 0, CRLF lines = 0, .env/sqlite/storage files = none, dd/dump/TODO = none
--ignore-all-space stat equals the normal stat (no whitespace churn)
```
Panel probe (throwaway phpunit file in the session scratchpad, in-memory SQLite, run against ea-store, not committed):
a customer registered through `POST /api/auth/register` (is_admin=0), then acting as that user:
```
/admin => 200   /admin/products => 200   /admin/set-reviews => 200   /admin/bundles => 200
/admin/currency-pairs => 200   /admin/products/{id}/edit => 403
```

## Blocker

B1. Storefront customers can log in to the store admin panel (pre-existing, outside the diff).
- `ea-store/app/Models/User.php:16-19` `canAccessPanel()` returns `true`; `AuthController::register` creates `users` rows that
  the `web` guard used by Filament also accepts.
- Effect for this change: products are now safe (`ProductResource::canEdit` -> 403, transitions check `is_admin`), but anyone on the
  internet can register, open `/admin`, see the product list including drafts and in-review items, and reach
  SetReview/Bundle/CurrencyPair resources, which have no admin checks (only `EaCategoryResource`, `RedirectResource`, `ProductResource`
  have them). Set reviews and bundles have an `is_published` toggle there, so "publishing only by an admin" does not hold for them.
- Fix: `return (bool) $this->is_admin;` in `canAccessPanel()` (plus a test). One line; GATE 1 says only admins use the backend.
  It can be its own ticket, but it must ship before or with this one.
- Answer to "does canEdit = admin lock out a legitimate user type": by code, no. The only non-admin panel users are
  customers. Dev DB has 1 admin and 4 non-admin users; I did not identify them. Confirm before deploy that no staff member
  has `is_admin=0`, or they lose product editing.

## Major

M1. The import token still changes published and in-review products through the taxonomy endpoint (GATE 1 freeze).
- `ea-store/app/Http/Controllers/Api/ProductTaxonomyController.php:16-24` looks the product up by slug and applies `TaxonomySync`
  whatever the status. The hub calls it from the EA list bulk action "Also update the live store copy" (default on):
  `ea-hub/app/Filament/Resources/Eas/Tables/EasTable.php:69`, `ea-hub/app/Actions/AssignTaxonomy.php:42`.
- Effect: a hub user can change categories and currency pairs of a live product (category pages, filters) without the backend. Locked
  taxonomy is respected, but unlocked fields change on live pages. It also matches by hub slug, so after a backend slug edit it 404s,
  or hits another product that now has that slug.
- Fix: in the controller, return the same `frozen` response (or 409) when `status !== draft`. Better: resolve by `external_id`
  like the product sync. Add a test.

M2. Set reviews and bundles can still be published by the import token (out of scope per GATE 1, so flagged and not blocking).
- `ea-store/app/Http/Controllers/Api/SetReviewSyncController.php:24,42` takes `is_published` from the payload. The hub still sends
  `true` from `ViewSetReview` Publish (`ea-hub/app/Filament/Resources/SetReviews/Pages/ViewSetReview.php:53`,
  `ea-hub/app/Jobs/SyncSetReviewToStore.php:34`).
- `ea-store/app/Http/Controllers/Api/BundleSyncController.php:26,55` does the same with `is_published` for bundles.
- Side effect of the rename: the ViewEa "Send Set Review to Top10EA" action (`ea-hub/app/Filament/Resources/Eas/Pages/ViewEa.php:46-55`)
  sends `is_published=false`. `SetReviewSyncController:42` overwrites the stored value, so sending **unpublishes a live set review**.
  This is pre-existing, but the new "Send" label makes it look harmless. Either keep the stored value when it is not a create,
  or warn in the modal.
- Needs the user's explicit OK to release with this open (handoff OQ1/OQ2).

## Minor

m1. Legacy `is_active` writes still publish and skip every gate. `ea-store/app/Models/Product.php:51-53`: a save that only sets
  `is_active=true` sets `status=published`, with no admin check, no SEO gate and no draft -> in_review step. No app code writes
  `is_active` on products today. I checked the sync, Filament, seeders, factories and the console command. Only tests use it.
  It is a trap for later code. Suggest restricting it to tests, or throwing/logging when `is_active` is dirty without `status`.

m2. A token holder can claim identity or block the hub. `ProductSyncController.php:71-82, 86-89`: any payload with a new
  `external_id` and the slug of a product whose `external_id` is NULL claims it, even when it is published (frozen path, `:89`). Content
  does not change, but the genuine hub then gets 422 forever for that slug. A payload without `external_id` matches any draft by slug,
  including drafts owned by another `external_id` (`:82`, the `$ext !== null` guard). Acceptable for the one-time link-up. Consider
  refusing the slug match when `external_id` is missing and the product is already owned, and make `external_id` required once the
  old hub is gone.

m3. The publish gate reads the saved record, not the form. `EditProduct.php:43`: an admin who fills the meta description and
  clicks Publish without saving gets "Missing: Meta description". The reverse is worse: an admin who clears a field without
  saving publishes with the old value. Save before transitioning, or say in the confirmation modal that unsaved changes are not used.

m4. Sync slug validation is looser than the backend slug rule. `ProductSyncController.php:22` `alpha_dash:ascii` allows `_` and
  uppercase. The form regex (`ProductResource.php` slug input) does not. A draft created with such a slug cannot be saved in Filament
  until the slug is fixed, yet it can still be published, because the gate only checks for empty. The hub sends `Str::slug` today
  (`ea-hub/app/Models/Ea.php:129`), so this is latent. Use the same regex in the sync.

m5. Concurrent first syncs of one `external_id` race between `match()` (outside the transaction) and `create`. The unique index
  turns the race into a 500 rather than a duplicate. Low impact; retry on `UniqueConstraintViolationException`.

m6. Hub `generating` can stick. `ea-hub/app/Actions/GenerateEaContent.php:30-54` restores the previous status only on a chat or JSON
  failure. A failure in `GeneratedContent::updateOrCreate` or `applyDraft`, or a PHP timeout or kill, leaves `generating`, and
  "Send to Top10EA" is hidden (`ViewProductPage.php:29`). Running Generate again recovers it. Wrap the whole run in the try, or reset in `finally`.

m7. Test gaps on the core security claims: the frozen test (`ea-store/tests/Feature/DraftWorkflowTest.php:177-186`) sends no
  `thumbnail_url`, `extended.images`, `categories` or taxonomy. Code reading confirms the frozen path returns before
  `localizeImages`, `categories()->sync` and `TaxonomySync::apply` (`ProductSyncController.php:61-65`). Add those keys plus
  `Http::assertNothingSent()` so a refactor cannot regress silently.

## Nit

n1. Stale wording in the hub bundle UI. `ea-hub/app/Filament/Resources/Bundles/BundleSupport.php:90` says "Only EAs with a published
  product page" and `:162-163` says "All EAs unpublished", but the check is now `sent`, which does not mean live in the store.
  The store already filters bundle items on `is_active`, so behaviour is correct; only the text is wrong.
n2. The ViewEa action name is still `publish_set_review` (`ViewEa.php:46`), so the AC1 test that looks for "publish" names would
  have to exempt it once set reviews come into scope.
n3. `CheckoutClickController.php:15` records buy-clicks for drafts (no `is_active` filter). Pre-existing; harmless counter.

## Checklist results
- Can the import token publish an EA product? No. `status`, `is_active` and `published_at` are no longer validated, so they are
  not in `$data`. `$updateData` is an explicit allow-list (`ProductSyncController.php:129-183`). New rows are forced to `draft`
  (`:193-195`). The ignored keys are logged without PII (`:52-55`). Indirect paths: taxonomy (M1) and set reviews and bundles (M2).
- Slug hijack of a live product: not possible for content. A frozen product only gets its NULL `external_id` set (m2). Slug is never
  overwritten (`:187-190`).
- Transitions: server-side in `Product::transitionTo()` (`Product.php:35-45`): admin check, allowed-moves map, SEO gate. The Filament
  actions are only the UI layer. draft -> published is impossible. No `approved` status (GATE 1).
- Migration (store): additive. NOT NULL with a default plus an index; `external_id` varchar(191) nullable unique (MariaDB allows
  many NULLs). The backfill writes only `status`. `down()` drops the index then the column; visibility is unaffected because
  `is_active` never stops being written. The MariaDB proof in MIGRATION_PLAN.md shows identical slug and published_at hashes.
  I did not re-run it.
- Migration (hub): `product_pages.status` was a plain `string` with default `draft` (`2026_11_11_102914...:58`). The updates run
  before `->change()`, and nullability is kept (it was NOT NULL). `down()` is lossy by design and documented.
- Public visibility: API list/show, sitemap, checkout and bundle items still filter `is_active`. `is_active` is derived on every
  save (`Product.php:49-55`). The only product `is_active` writer outside tests is that hook.
- Frozen re-import: returns before image localization, DB writes, category sync and TaxonomySync. Verified by code and by the
  `toArray()` equality test.
- Hub grep for `published` and `in_review`: what remains is only in set reviews (`ViewSetReview`, `SetReviewInfolist`,
  `SyncSetReviewToStore`, `SetReview` model) and bundles (`SyncBundleToStore:27`, the bundle's own status). All of it is in the
  GATE 1 follow-up scope. The `product_pages` paths are all on generating/generated/sent.
- Scope creep: none found. Tests were adjusted, not weakened. Store tests now publish explicitly after a sync. One hub test was
  removed (`test_unpublish_action_sets_draft_without_calling_store`) because its action is gone.
- Brand and trust: no ForexEA360, no buy button, risk warning or claims touched. No secrets.

## Not reviewed
- No browser check of the Filament UI (counter colours, modals, badges). No end-to-end hub -> store run (DW-6 QA has not run).
- Migrations were not re-run on MariaDB. I relied on MIGRATION_PLAN.md. The dev DB was not touched; I only ran a read-only user count.
- Frontend repo (no changes in scope).
- Set review, bundle and membership flows beyond flagging the token risk.
- Pre-existing code from the base branch `fix/2026-12-hub-images-backend`, including the `LocalizeHubImages` command, which
  rewrites image URLs on products of any status.

---

# Re-review after fix cycle 1 (2026-12-04)

Commits: ea-store db50ff2, ea-hub c97aa7a (both `feature/draft-workflow-backend`). Read-only.
Out of this branch by user decision: B1 panel access (it ships as `hotfix/2026-12-admin-panel-access`).
Accepted follow-ups: m5, m6, QA B2.

## Verdict: REQUEST CHANGES (one blocker: R1, a regression from the M2 fix)

## Evidence (run by the reviewer at those commits)
```
ea-store db50ff2  php artisan test         -> Tests: 194 passed (984 assertions)
ea-store          ./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
ea-hub   c97aa7a  php artisan test         -> Tests: 1 skipped, 100 passed (456 assertions)
ea-hub            ./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
Line endings, full branch diff vs fix/2026-12-hub-images-backend:
  ea-store numstat 821/58 plain = 821/58 with --ignore-cr-at-eol, 0 lines ending in CR
  ea-hub   689/195 = 689/195, 0 CR lines
  ForexEA360 in either diff: 0
```
There is no CRLF churn, even though the handoff says Pint normalised line endings. The touched files were already LF on the base.

## Blocker

R1. Bundles and memberships can no longer be published or unpublished by anyone.
- `ea-store/app/Http/Controllers/Api/BundleSyncController.php:41-56` now ignores `is_published`, and new bundles land unpublished.
  The store admin has no other control for it. `BundleResource.php` only reads `is_published` (`:67` makes fields required when
  published, `:119` is a list column), and `BundleResource/Pages/*` have no publish action.
- The public endpoints and the sitemap filter on it: `BundleController.php:36,44` and `SitemapController.php:30`.
- Result: every new bundle or membership stays 404 forever. The hub "Unpublish" can no longer take a live bundle down. That
  matters for a withdrawn membership, and the only way left is a manual DB edit.
- The hub still shows Publish and Unpublish for bundles (`ea-hub/app/Filament/Resources/Bundles/Pages/EditBundle.php:16-17`),
  and the tooltip says "Publishing is still allowed" (`BundleSupport.php:163`). Both are now silent no-ops in the store.
- The test change hides this break. The `sync()` helpers in `tests/Feature/BundleApiTest.php` and `BundleFollowUpTest.php` now
  run `Bundle::where(...)->update(['is_published' => ...])` themselves. No code path in the app does that, so the suite stays
  green while the feature is gone.
- Set reviews are fine. The store has an `is_published` Toggle (`SetReviewResource.php:70`), and new set reviews land
  unpublished (`SetReviewSyncController.php:38-39`).
- Fix, either one:
  - (a) Add admin-only Publish and Unpublish actions, or an `is_published` toggle, to the store `BundleResource`. Gate them
    on `is_admin` so they stay admin-only even before the panel hotfix. Point the test helpers at that action instead of the DB.
    Change the hub bundle Publish and Unpublish to "Send".
  - (b) Revert the bundle part of M2 and keep it in the bundles follow-up ticket. GATE 1 put bundles out of scope, so
    their existing flow had to keep working.

## Verified fixed
- M1. `ProductTaxonomyController.php:17-28` resolves by `external_id`, and falls back to slug only when `external_id` is NULL.
  For a non-draft it returns `frozen: true` before `TaxonomySync::apply`. `TaxonomySync::validate` only reads. The hub sends
  `external_id` (`AssignTaxonomy.php:42`, `EaStoreClient::syncTaxonomy`).
- M2 for set reviews. `is_published`, `status` and `published_at` are dropped and logged. An existing value is kept, so
  "Send Set Review" no longer unpublishes. Test: `SetReviewContractTest::test_set_review_sync_ignores_is_published_and_keeps_the_live_value`.
  The bundle half is fixed in the same way but causes R1.
- m1. `Product.php:52` applies the legacy `is_active` mapping only on new rows. On existing rows `is_active` is recomputed from `status`.
  The only creator in app code, the product sync, passes `status=draft` explicitly.
- m2. `ProductSyncController.php:82-90`: with no `external_id`, an owned draft returns 422. An owned non-draft is matched, then
  frozen, so nothing changes. Claiming a live product by slug is logged. The claim itself remains (accepted).
- m4. The sync uses the same slug regex as the form (`ProductSyncController.php:22`).
- m7. The frozen test now covers images, categories and taxonomy, with `Http::assertNothingSent()`.
- Nits n1 and n2, and QA B1: the hub wording is updated and the action is renamed `send_set_review`.
  QA B3: `back_to_draft` and `unpublish` are admin-gated (`EditProduct.php:37,62-64`).

## m3: save first, then transition
- Only Publish saves first (`EditProduct.php:44-47`). Publish is visible only from `in_review`, so the save never touches a
  live row.
- If the form fails validation, `save()` throws before anything is written. The errors show, and the status is unchanged.
- If validation passes but the gate refuses, the form is saved and the status stays `in_review`. The danger notification
  names what is missing, and the saved notification is suppressed. Effect: the admin's edits (including a cleared field)
  are stored and locked against hub overwrites, without a visible "Saved". This is not public and not data loss, so it
  is not confusing enough to block.
- Nit R2: add "Your changes were saved." to the danger notification body (`EditProduct.php:49`).

## Minor (new)
- R3. Every hub bundle sync and every set-review Publish now logs a `... ignored publish fields` warning, because the hub
  still sends `is_published` (`ea-hub/app/Actions/SyncBundleToStore.php:27`, `SyncSetReviewToStore`). The log noise is
  harmless. Stop sending the key in the follow-up.

## Not reviewed in this cycle
Browser and Filament UI, the hotfix branch (B1), the frontend (QA B2), and a MariaDB re-run (there are no new migrations).

---

# Re-review 2 after fix cycle 2 (2026-12-04), final

Commits: ea-store 9823e6f, ea-hub 389f29b (both `feature/draft-workflow-backend`). Read-only.
B1 (panel access) ships in the separate hotfix and is not counted here.

## Verdict: APPROVE

No blockers remain. Merge only after the B1 hotfix (`hotfix/2026-12-admin-panel-access`). Until that lands, the store
`SetReviewResource` `is_published` toggle is reachable by any registered customer.

## Evidence (run by the reviewer at 9823e6f / 389f29b)
```
ea-store  php artisan test         -> Tests: 199 passed (1028 assertions)
ea-store  ./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
ea-hub    php artisan test         -> Tests: 1 skipped, 101 passed (461 assertions)
ea-hub    ./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
Full branch diff vs fix/2026-12-hub-images-backend: ea-store 944/58, ea-hub 746/229, identical with --ignore-cr-at-eol
(no CRLF churn); ForexEA360: 0. Fix commits contain 0 CR lines.
```

## Verified fixed
- R1. Store `Bundle::setPublished()` (`app/Models/Bundle.php:21-27`) throws `AuthorizationException` for a non-admin. It is
  the only writer of `is_published` in app code: the bundle sync ignores the key and new bundles land unpublished.
  The `EditBundle` Publish and Unpublish actions (`BundleResource/Pages/EditBundle.php:51-76`) are visible only to admins and
  go through it. Bundles and memberships share this page.
  The test helpers (`BundleApiTest`, `BundleFollowUpTest`) now call `setPublished()` with an admin instead of writing the DB,
  so the suite exercises the real path. `test_r1_*` covers non-admin refused, the actions hidden, and API 404 -> 200 -> 404.
- QA M1. `SetReviewSyncController.php:39-44` returns `frozen: true` and writes nothing when the store row is `is_published`.
  This is the store-side flag, so it is the right check: the hub status is not consulted.
- R2. The product publish refusal now has the body "Your changes were saved." (`EditProduct.php:50-51`). The bundle refusal does too.
- QA M2. Hub `AssignTaxonomy.php:46-47` counts `frozen` as `skipped_live`, and the notification shows it (`EasTable.php:83`).
- R3. `is_published` is removed from the hub bundle and set-review payloads (`SyncBundleToStore.php`, `PublishSetReviewToStore.php`).
- QA M3. `csv_published` is labelled "CSV status" (`ProductPageForm.php:43`).

## Regression checks
- Bundle Publish saves first. `save()` runs `afterSave`, which syncs the pending items, before
  `record->refresh()` and the ID/EA check (`EditBundle.php:57-60`). A validation error stops the action before any write.
  A refused publish leaves the form saved and unpublished, and says so. Not public, no data loss. OK.
- The hub bundle "Send" no longer changes the hub status (`BundleSupport.php:194-208`). OK as intended. See F1 and F2 for what remains.
- The set-review freeze uses the store `is_published`. Unpublished set reviews still update. OK.

## Follow-ups (not blocking; for the bundles/set-reviews ticket)
- F1. Hub bundle and membership forms still have a `status` Select "Draft / Published" with "Only admins can publish or
  unpublish." (`ea-hub/app/Filament/Resources/Bundles/BundleSupport.php:62-64`). `afterSave` auto-syncs only when the
  hub status is `published` (`:189`), and `saveAllowed` checks it (`:139`). It no longer controls visibility, so the wording
  is misleading. Rename it, or drop it in favour of the send/sent model.
- F2. Published bundles are not frozen against a re-sync. `BundleSyncController` still writes the unlocked name, slug,
  price and items of a live bundle. A hub slug change therefore moves a live bundle URL. This is pre-existing (hub Publish and
  the save auto-sync did it before). `sendAction` is now visible to hub editors as well as admins (`BundleSupport.php:197`),
  but editors could already trigger it through the save auto-sync. Apply the product/set-review freeze to published bundles.
- F3. Hub `ViewSetReview` still has Submit, Reject, Publish and Unpublish. `SyncSetReviewToStore.php:34` sets the hub status to
  `published` after a send, but the store ignores it. This is cosmetic and part of the set-review follow-up.
- Accepted earlier: m5 (concurrent first-sync 500), m6 (hub `generating` can stick), QA B2 (frontend).

## Not reviewed
Browser and Filament UI, the hotfix branch, the frontend, and a MariaDB re-run (no new migrations in cycles 1-2).
The untracked `ea-hub/docs/work/2026-12-draft-workflow/qa-evidence/` belongs to QA and was not reviewed.

---

# Re-review 3 after fix cycle 3 (2026-12-05), final

Commit: ea-store ff30bf3 (`feature/draft-workflow-backend`). Read-only.

## Verdict: APPROVE

The merge condition from Re-review 2 still applies: merge after the B1 hotfix (`hotfix/2026-12-admin-panel-access`).

## Evidence (run by the reviewer)
```
ea-store ff30bf3  php artisan test         -> Tests: 200 passed (1066 assertions)
ea-store          ./vendor/bin/pint --test -> {"tool":"pint","result":"passed"}
Branch diff vs base: 974/60 lines, identical with --ignore-cr-at-eol (no CRLF churn); commit has 0 CR lines.
```
**The test fails without the fix.** I exported ff30bf3 to a scratch copy (`git archive`, no branch switch, no repo write) and
reverse-applied only the `BundleResource.php` hunk. A prepended autoloader made `App\` and `Tests\` load from the copy, and I
checked with Reflection that `BundleResource` came from the scratch path. Result:
```
without fix: ERRORS! test_r1_edit_page_renders_with_included_eas_for_bundles_and_memberships_and_actions_work
  BindingResolutionException: An attempt was made to evaluate a closure for [Filament\Forms\Components\Select], but [$v] was unresolvable.
  (DraftWorkflowTest.php:588)
with fix re-applied in the same copy: OK (1 test, 38 assertions)
```
I removed the scratch `vendor` junction afterwards. The real `ea-store/vendor` is intact.

## Checks
- **The fix is correct.** `BundleResource.php:94,96`: Filament resolves closure arguments by name. `$search` and `$value` are
  the injected names for `getSearchResultsUsing` and `getOptionLabelUsing`. The old `$s` and `$v` could not be resolved, which
  is the 500.
- **The fix is complete.** I listed every closure passed to a Filament method in `app/Filament`. Each uses an injectable name
  (`$record`, `$state`, `$data`, `$value`, `$search`, `$query`) or a typed model `$record`. The other closures with short
  parameter names are Collection callbacks (`map`, `filter`, `mapWithKeys`) or local helpers called directly (`$norm`, `$lock`,
  `$ids`, `$rows`, `$ro`, `$move`). Filament never evaluates those. The only local closure handed to Filament is `$published`
  (`BundleResource.php:67`, `?Bundle $record`), which is correct.
- **Nothing else changed.** ff30bf3 touches only `BundleResource.php` (2 lines) and adds one test (+28) to `DraftWorkflowTest.php`.
- **The test is meaningful.** It renders the edit page over HTTP for a bundle and for a membership, each with an included EA.
  It calls the real Livewire select label and search endpoints (where the 500 came from), then runs Publish and Unpublish.
  It asserts the label text, non-empty search results and the `is_published` flips.

## Not reviewed
Browser UI (QA re-checked it), and ea-hub, which this cycle did not touch.
Follow-ups F1-F3, m5, m6 and QA B2 are unchanged from Re-review 2.
