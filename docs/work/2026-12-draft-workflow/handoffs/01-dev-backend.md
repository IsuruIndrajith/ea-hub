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
