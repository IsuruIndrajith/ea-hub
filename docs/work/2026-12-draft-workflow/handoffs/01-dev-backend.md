# Handoff 01 - dev-backend - 2026-12-draft-workflow
Status: done (DW-1 to DW-5, as overridden by GATE 1)
Summary: ea-store gets `products.status` (draft/in_review/published, admin-only transitions, publish gate, slug/counter UI) and `external_id` matching; the sync can no longer publish and never touches in_review/published products. ea-hub statuses are generating/generated/sent, all publish/review actions are gone, and a single "Send to Top10EA" sends the full draft with `external_id`.

Repo / branch / commits:
- ea-store `feature/draft-workflow-backend`: 835d2d8 feat: product status workflow, external_id matching and draft-only sync
- ea-hub `feature/draft-workflow-backend`: 61bf068 feat: hub statuses generating/generated/sent, remove publish actions, Send to Top10EA
- (docs commit with MIGRATION_PLAN.md and this handoff follows in ea-hub)

Files changed
- ea-store: `database/migrations/2026_12_05_100000_add_status_and_external_id_to_products.php`, `app/Models/Product.php` (status constants, TRANSITIONS, `transitionTo()`, `missingForPublish()`, derived is_active), `app/Http/Controllers/Api/ProductSyncController.php`, `app/Filament/Resources/ProductResource.php`, `.../Pages/EditProduct.php`, tests (`DraftWorkflowTest` new; GoldenPath, ProductSyncLock, FilamentTaxonomyLock, SeoIndexability, Checkout, HubImageLocalize adjusted: products created through sync are now draft, so they are published explicitly or created as draft).
- ea-hub: migration `2026_12_05_100000_map_product_page_status_to_generated_sent.php`, `ProductPage` model hook, `GenerateEaContent`, `PublishToStore` (external_id, no is_active, "before sending"), `SyncProductToStore` (sent / generated), `ViewProductPage` (only Edit + Send to Top10EA), `ViewEa` (publish_product_page removed), `ProductPageInfolist`, `EditEa`, `BundleSupport`, tests (`DraftWorkflowTest` new; GoldenPath, ContentPipeline, Bundles* updated, the obsolete "unpublish" test removed).

Criteria covered (spec numbers, through GATE 1 overrides)
- 1: ViewProductPage has only `send_to_top10ea`; `publish_to_store/submit_for_review/reject/unpublish` and ViewEa `publish_product_page` removed. Test for admin and editor. See decision A.
- 2: hub migration maps product_pages (test + MariaDB copy). set_reviews NOT migrated (decision A).
- 3: `generating` during the call, `generated` on success, previous status restored on API or JSON failure; meta_title_1/meta_description come from `rank_math_title/description` (already generated; no change needed, `product_prompt.md` already asks for them). Suggested slug = `Ea::slug`.
- 4: payload has `external_id`=`ea-hub:ea:{id}`, `slug`, `meta_title` (meta_title_1 ?? name), `meta_description`, no is_active/status/published_at; success -> sent, final failure -> generated; form has no is_active. Set review part dropped (A).
- 5: editing a `sent` page -> `generated` (ProductPage hook). Set review hook unchanged (A).
- 6: BundleSupport uses `sent` at the three `product_pages` checks (picker, rule, "all unpublished" badge); test lists only sent EAs. Bundle/membership own `published` status untouched.
- 7: migration, tests incl. rollback/up on seeded rows; MariaDB proof in MIGRATION_PLAN.md. Allowed values are draft|in_review|published (no `approved`).
- 8: `is_active` derived in `saving` (a legacy write of only `is_active` maps to status). Public queries untouched. Draft 404, preview token 200.
- 9: external_id first, then unowned slug (claimed), else create as draft; slug owned by another external_id -> 422 `{"message":"Slug already used by another product."}`. external_id unique (string 191).
- 10: status/is_active/published_at ignored, `Log::warning('product sync: ignored publish fields')`, response `ignored_fields`.
- 11 (as overridden): in_review/published re-import is a no-op (log entry only, response `frozen: true`); draft updates untouched fields, locked fields skipped, slug never changed (`skipped_locked` has `slug`), status unchanged. One addition: a frozen product with `external_id` NULL gets its external_id written (identity link only, no content), otherwise existing live products could never be linked.
- 12: DROPPED by GATE 1 (set reviews follow-up).
- 13/14 (overridden): draft->in_review; in_review->draft or ->published; published->draft; everything else refused. Admin-only in `Product::transitionTo()` (AuthorizationException for non-admin) and the actions are hidden for non-admins. Editor-specific and `approved` ACs dropped. ProductResource `canEdit` also requires admin ("every edit requires admin").
- 15: exact message `Cannot publish. Missing: SEO title, Meta description.` (missing only, order title, description, slug), shown as danger notification, status unchanged.
- 16: Slug input required, regex, unique, disabled once `published_at` is set with the exact helper text; editing adds `slug` to locked_fields.
- 17: `n / 60` and `n / 160` hints, warning colour over the limit, saving allowed.
- 18: Status badge column and status filter replace the Live icon.
- 19/20: QA scope (not run by me). 20: the migration proof shows identical slug/live-slug/published_at hashes.

Evidence
- ea-store `php artisan test`: `Tests: 181 passed (899 assertions)`; `./vendor/bin/pint --test`: `{"tool":"pint","result":"passed"}`
- ea-hub `php artisan test`: `Tests: 1 skipped, 100 passed (450 assertions)`; `./vendor/bin/pint --test`: passed (the skip is the pre-existing sqlite-driver guard).
- Test data: in-memory SQLite, RefreshDatabase, rows created inside each test (Product::create, factories, DB::table for the migration test); Http/EaStoreClient/DeepSeekClient mocked.
- MariaDB 10.4.32 throwaway copies (`ea_store_dw_test`, `ea_hub_dw_test`, both dropped): before/after counts and rollback pasted in MIGRATION_PLAN.md (store 22 total / 20 live / 2 inactive -> 20 published / 2 draft, hashes identical, 0 mismatches).

Not done / not verified
- Not run in a browser: counter colours, button confirmation modals, Filament layout (tested through Livewire only). Hub-to-store end to end (AC19) is for QA.
- Dev and production DBs not migrated (GATE 2).
- `docs/work/.../API_CONTRACT.md` not written: the public API shape is unchanged; the internal sync contract changes are listed above (`external_id` in, `ignored_fields` and `frozen` out, 422 on slug conflict).

Decisions to confirm
- A. Set reviews, bundles, memberships: left as they are, per GATE 1 scope (EA products only). `ViewSetReview` still has Submit/Reject/Publish/Unpublish and `set_reviews.status` is unmigrated; the SetReview sync can still send `is_published`. Only the ViewEa "Publish Set Review" label was renamed to "Send Set Review to Top10EA" (it already syncs with is_published=false). AC1/AC12 for set reviews are therefore not met until the follow-up.
- B. Frozen products still receive `external_id` (see AC11).
- C. A product page can only be sent from `generated` or `sent`; not while `generating`.

Risks and follow-ups
- Existing live products have no external_id until the first re-send; a renamed hub slug before that creates a new draft (editor deletes it).
- Hub "Preview in Store" uses the hub slug; it misses if the slug was changed in the backend.
- Hub price changes no longer reach published or in-review products (frozen); there is no price field in the backend.
- Follow-up ticket: set reviews, bundles, memberships under the same draft rule.

NEEDS: qa: DW-6 end to end (AC19/20) with the store served from this branch; sync a payload with status=published for a new external_id and check draft.
OPEN QUESTIONS: 1. Should set reviews/bundles/memberships follow-up block the release of this change? 2. Is leaving the hub-side set review publish path active until the follow-up acceptable?

## Fix cycle 1

Branches: ea-store `feature/draft-workflow-backend` (db50ff2), ea-hub `feature/draft-workflow-backend`. `canAccessPanel` (reviewer B1) deliberately NOT changed here; it is the separate hotfix.

| Finding | Fix | Test (ea-store `DraftWorkflowTest` unless noted) |
|---|---|---|
| M1 taxonomy | `ProductTaxonomyController` resolves by `external_id` (request body), slug fallback only for a product with `external_id` NULL; a non-draft returns `{data:{slug},skipped_locked:[],created_inactive:[],frozen:true}` and writes nothing. Validation still runs first. Hub `syncTaxonomy` now sends `external_id` (`ea-hub:ea:{id}`). | test_m1_* (3) + hub AssignTaxonomyBulkTest asserts external_id |
| M2 set review / bundle | Both controllers ignore `is_published`/`status`/`published_at` (bundle no longer requires `is_published`), log `set review sync: ignored publish fields` / `bundle sync: ignored publish fields`. New row = unpublished, existing keeps the store value, so "Send Set Review" no longer unpublishes. | SetReviewContractTest (new + updated), test_m2_bundle_* (2). Bundle test helpers now publish in the DB themselves (the token cannot). |
| m1 is_active | On an existing row a direct `is_active` write is ignored; status is the only source. A NEW row without status keeps the legacy mapping (factories/tests only; no app code creates rows that way). | test_m1_is_active_alone_cannot_publish... ; HomepageRedesignApiTest moved to `status` |
| m2 identity | No `external_id` + slug owned by an existing draft -> 422 (was a match). Unowned live product claimed by slug: only `external_id` is set (as before) and `product sync: unowned live product claimed by slug` is logged. | test_m2_payload_without..., test_m2_claiming... |
| m3 publish | Publish action saves the form first (validation errors stop it), so the gate sees what the admin sees. | test_m3_publish_validates_the_current_form... |
| m4 slug | Sync rule is `regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/`, same as the form. Dev DB read-only check: 22 products, 22 match the rule, 0 offenders. | test_m4_sync_slug_rule... |
| m7 | Frozen test with thumbnail, extended images/markdown, categories, taxonomy; `Http::assertNothingSent()`, row equality, no new category. | test_m7_frozen_reimport... |
| QA B1 + n1 + n2 (hub) | Wording changed in EaForm (2), EasTable, BundleSupport (3 strings); action renamed `send_set_review`. (`ViewSetReview` keeps its own `publish_set_review`: set review flow, follow-up.) | DraftWorkflowTest (hub) asserts `send_set_review` exists, `publish_set_review` does not; BundlesFollowUpTest string |
| QA B3 | `back_to_draft` and `unpublish` visible only for admins, plus status. | test_b3_... |

### Results
```
ea-store  php artisan test           -> Tests: 194 passed (984 assertions)
ea-store  ./vendor/bin/pint --test   -> {"tool":"pint","result":"passed"}
ea-hub    php artisan test           -> Tests: 1 skipped, 100 passed (456 assertions)
ea-hub    ./vendor/bin/pint --test   -> {"tool":"pint","result":"passed"}
```

### Left as follow-ups
- m5 (concurrent first sync of one external_id returns 500 instead of retrying), m6 (hub `generating` can stick on a late failure), QA B2 (frontend `<figure>` inside `<p>` hydration errors; frontend repo).
- Full draft workflow for set reviews and bundles (this cycle only blocks the token from changing visibility).
- Reviewer B1 (panel access) is in the hotfix repo.
- Note: ea-store Pint normalised line endings on touched files (CRLF -> LF), visible in the diff.
- Deploy note: the store must be deployed before or with the hub, since the hub now sends `external_id` to the taxonomy endpoint (an old store ignores it, so order is not breaking).

## Fix cycle 2

| Item | Fix |
|---|---|
| R1 (blocker) | ea-store `BundleResource` (bundles and memberships share `EditBundle`) now has admin-only `Publish` and `Unpublish` header actions: visible only when `is_admin`, and the write goes through `Bundle::setPublished($bool, $user)`, which throws `AuthorizationException` for non-admins (server-side). Bundles have no `published_at` column, so only `is_published` is written. Publish saves the form first and refuses without a product ID or EAs ("Cannot publish. ..." plus "Your changes were saved."). `BundleApiTest`/`BundleFollowUpTest` helpers now call `setPublished` with an admin instead of writing the DB. Tests: `test_r1_*` in DraftWorkflowTest (non-admin refused and action hidden, admin publishes, `/api/memberships/mem` 404 -> 200 -> 404, refusal message). Hub: `EditBundle` and `EditMembership` show one `Send to Top10EA` action (no status change; hub status field unchanged). |
| QA M1 | `SetReviewSyncController`: a set review that is published in the store returns `frozen:true`, changes nothing (slug, content), logs `set review sync: re-import skipped, set review is published`. Unpublished ones update as before. Test: live URL 200 after a send, new slug 404. |
| R2 | A refused Publish (product, after save-first) notifies with body "Your changes were saved." |
| QA M2 | Hub `AssignTaxonomy` counts `frozen:true` as `skipped_live`; notification reads "... / N skipped (live) / ...". Test added. |
| R3 | Hub no longer sends `is_published` in bundle and set-review payloads. |
| QA M3 | `csv_published` field on the product page form is now labelled "CSV status" (hub UI label only; data column unchanged). |

Hub tests updated for the new bundle action (`send_to_top10ea`), the payload and the notification text.

```
ea-store  php artisan test           -> Tests: 199 passed (1028 assertions)
ea-store  ./vendor/bin/pint --test   -> {"tool":"pint","result":"passed"}
ea-hub    php artisan test           -> Tests: 1 skipped, 101 passed (461 assertions)
ea-hub    ./vendor/bin/pint --test   -> {"tool":"pint","result":"passed"}
```
Notes: set reviews sent from the hub for the first time land unpublished and are published in the store toggle (unchanged). Deploy the store before the hub (hub no longer sends `is_published`; the old store would treat a missing value on bundles as a validation error).

## Fix cycle 3

- Bug: the store bundle/membership edit page returned 500 for any record with included EAs (Filament 3.3 cannot resolve `fn ($v)` in `getOptionLabelUsing`). Fixed in `BundleResource.php`: `getOptionLabelUsing(fn ($value) ...)` and also `getSearchResultsUsing(fn (string $search) ...)` (it had `$s`, same bug on search). Audit of all closures in `app/Filament`: the other non-standard parameter names are plain collection/query callbacks, not Filament-injected, so nothing else needed changing.
- Why the old tests missed it: the label and search are fetched by the browser through the Livewire calls `getFormSelectOptionLabel` / `getFormSelectSearchResults`, not at render time. `test_r1_edit_page_renders_with_included_eas...` (bundle and membership, one page class) now loads the page over HTTP, calls both Livewire methods, then clicks Publish and Unpublish and asserts `is_published` changes. Verified it fails with the old `$v` (BindingResolutionException) and passes with the fix.
- ea-store: `php artisan test` -> Tests: 200 passed (1066 assertions); `./vendor/bin/pint --test` -> passed. Commit: ff30bf3 fix: bundle edit page 500, Select closures use Filament parameter names.
