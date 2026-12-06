# Regeneration drafts: debug report (2026-12-06)

Mode: simple, diagnose only. No application code changed.
Branches: ea-hub `fix/regeneration-drafts-debug`, ea-store `fix/regeneration-drafts-debug` (both equal to `main` code at 5ddea82 / 1ea3bb1).
Data: in-memory SQLite only (phpunit). Generation provider mocked with `tests/fixtures/set_review_generated.json`; store HTTP faked with `Http::fake` on the hub side.
Scratch tests (not committed) kept at
`C:\Users\isuru\AppData\Local\Temp\claude\s\028961852065\scratchpad\RgdStoreScratchTest.php` and `...\RgdHubScratchTest.php`.

## Symptom

- P1: regenerating content in ea-hub for a product that is already published in the store does not produce anything reviewable in the store.
- P2: the store "settings" (set review) editing shows only empty sections; generated set review content never shows up there as a draft.

## Repro steps

Store (ea-store-rgd-debug), run with `APP_KEY=base64:<random> php artisan test <scratch test>`:
1. POST `/api/internal/products/sync` with a wrong token -> 401.
2. Sync product v1 -> 201, status `draft`.
3. Admin `transitionTo(in_review)`, `transitionTo(published)`.
4. Sync again with regenerated `meta_title`, `extended.description_md` and `status=published`.
5. Sync set review (fixture content) -> open `EditSetReview` and `EditProduct` Livewire forms and read their state.
6. Publish the set review, sync again with regenerated content.

Hub (ea-hub-rgd-debug): mocked `DeepSeekClient::chat()` returns the fixture -> `GenerateEaContent::run(set_review)` -> `PublishSetReviewToStore::run` and `PublishToStore::run` with `Http::fake`; dump sent payload keys.

## Evidence

Store output (worktree code; `ReflectionClass(Product)` -> `ea-store-rgd-debug\app\Models\Product.php`):
```
P1 unauthenticated sync status: 401
P1 first sync: 201 status=draft
P1 regenerate on published: HTTP 200 frozen=true ignored=["status"]
P1 before={"meta_title":"Hub title v1","extended":{"description_md":"BODY v1"},"updated_at":"2026-12-06T09:37:03.000000Z","status":"published"}
   after ={"meta_title":"Hub title v1","extended":{"description_md":"BODY v1"},"updated_at":"2026-12-06T09:37:03.000000Z","status":"published"}
P1 rows in products=1 (no second draft row)
P2 sr sync: HTTP 201 status=draft content keys=seo_introduction,final_verdict,specs_table,load_set_steps,requirements_table,risk_disclaimer
P2 SetReview editor seo_introduction="This guide covers the optimal settings f" final_verdict="QA Test EA 001 is a solid choi" set_files=[]
P2 Product editor "Set Review" tab: sr_seo_introduction="" sr_final_verdict="" products.set_review_data=null
P2 switch: products.set_review_data filled -> sr_seo_introduction="LEGACY intro"
P2b regenerate on published set review: HTTP 200 frozen=true intro now="This guide covers the optimal "
```
Log spy confirmed `Log::info('product sync: re-import skipped, product is not a draft', ...)`.

Hub output (worktree code):
```
HUB SetReview after generate: {"status":"generated","seo_introduction":"This guide covers ...","final_verdict":"...","suggested_h1":"...","load_set_steps":[...]}
SENT /api/internal/set-reviews/sync top keys=external_id,product_slug,slug,h1,meta_title,meta_description,focus_keyword,content
     content keys=seo_introduction,specs_table,requirements_table,final_verdict,load_set_steps,set_files,faqs,images
SENT /api/internal/products/sync top keys=external_id,slug,name,...,checkout_variation_id,extended   (no set_review_data)
```

## Hypotheses (ranked) and results

P1
1. Store sync drops the whole payload when the row is not a draft. CONFIRMED: 200 `frozen=true`, row and `updated_at` byte-identical, no second row.
2. Store overwrites live content. REJECTED (see before/after).
3. Payload `status=published` honoured. REJECTED: returned in `ignored_fields`, logged as warning.

P2
1. Hub does not send set review content. REJECTED: payload has 8 content keys.
2. Store saves it somewhere the editor does not read. CONFIRMED for the Product edit screen: its "Set Review" tab reads only the legacy column `products.set_review_data`, which nothing writes since the hub moved to `/internal/set-reviews/sync`. Switched on by filling that column (tab shows text), off by leaving it null (empty).
3. Set Review editor does not map `content`. REJECTED: `EditSetReview` shows `seo_introduction` and `final_verdict` from `set_reviews.content`.
4. Set review already published -> frozen. CONFIRMED (P2b): the same problem as P1, so a regenerated set review for a live page never arrives either.

## Confirmed root cause

P1. `ea-store/app/Http/Controllers/Api/ProductSyncController.php:76-78` sends any non-draft match to `frozen()` (`:119-129`). That only writes `external_id` and returns 200 `frozen:true`. The regenerated content is thrown away and stored nowhere. The hub then reports "move it back to draft to update it" (`ea-hub/app/Filament/Resources/Eas/Pages/SendsToStore.php:98-99`). That is the only way to get the new content in, and it takes the live page offline. The set review endpoint does the same (`SetReviewSyncController.php:52-59`). The store has no "pending draft beside a live row" concept.

P2. The store has two "set review" screens:
- `SetReviewResource` edit reads `set_reviews.content` correctly (`EditSetReview.php:22-51`).
- The Product edit "Set Review" tab (`ProductResource.php:210-228`, filled at `EditProduct.php:74` and saved at `:229-239`) reads and writes only `products.set_review_data`. Hub sends since the set-review workflow go to the `set_reviews` table, and `PublishToStore` never sends `set_review_data`. So that tab is always empty for new or regenerated content. Edits made there are also invisible publicly whenever a `set_reviews` row exists, because `Http/Resources/ProductResource.php:93-111` prefers the table.

On a published set review, regenerated content is frozen as in P1.

Secondary: the `SetReviewResource` form has no fields for `specs_table`, `requirements_table`, `set_comparison_table`, `detailed_parameter_analysis`, `product_page_cta` or `review_methodology`. They arrive and are kept, but an editor cannot see them.

Review and guide content types do not exist. Hub `GeneratedContent` has only `TYPE_PRODUCT_PAGE` and `TYPE_SET_REVIEW` (`app/Models/GeneratedContent.php:13,15`). The store has no review or guide model, and the frontend blog route is static. The "settings guide" is the set review.

## Inventory

ea-hub publish/send entry points (no API routes, no artisan commands):
- `SendsToStore::send_product_page` (EA View and Edit header) calls `PublishToStore`, which POSTs `/api/internal/products/sync` with external_id, slug, name, version, platform, market, categories, ea_categories, currency_pairs, prices, hue, growth, description, meta_title, meta_description, features, vendor_url, myfxbook_link, checkout_product_id/variation_id and extended {description_md, short_description, faqs, telegram_support_line, images}. It sends no status and no set_review_data.
- `SendsToStore::send_set_review` calls `PublishSetReviewToStore`, which POSTs `/api/internal/set-reviews/sync` with external_id, product_slug, slug, h1, meta_title, meta_description, focus_keyword and content{...}. The `$isPublished` argument is unused.
- `BundleSupport` "Send to Top10EA" and save hook call `SyncBundleToStore`, which POSTs `/api/internal/bundles/sync`. On existing bundles this overwrites live content except locked fields, and keeps `is_published`.
- `EasTable` bulk "Assign categories and pairs" calls `AssignTaxonomy`, which POSTs `/api/internal/products/{slug}/taxonomy`.

Store import endpoints (`routes/api.php:24-29`):
- Authenticated by a bearer key (`InternalApiKey`, 401 shown).
- Synchronous, not queued.
- Idempotent on `external_id`, then on an unowned slug or a claimable redirect.
- Logged: warnings for ignored fields, info for frozen.
- `status`, `is_active`, `published_at` and `sku` are dropped and logged. `sku_suggestion` is used only when the SKU is empty.

Statuses:
- Store: `draft`, `in_review`, `published` only (`app/Models/Concerns/HasPublishWorkflow.php:14-25`). Not used by bundles, which have only `is_published`.
- The "draft cannot go straight to published" rule is `TRANSITIONS` (`:20-25`), enforced in `transitionTo()` (`:42-54`), admin only. The publish gate is `publishRequirements()`:
  - Product: SEO title, meta description, slug, and SKU if `sku.required_for_publish`.
  - SetReview: SEO title, meta description, slug, H1, a linked and published product, and the risk disclaimer.
- Hub `ProductPage` uses `generating` / `generated` / `sent`. Editing a sent page sets it back to `generated`. `generated` and `approved` do not exist in the store.

Fields per type:
- Product:
  - SEO: slug, meta_title, meta_description, robots, og_image.
  - Other: sku; checkout_product_id and checkout_variation_id (bestforextool); legacy `categories`; ea_categories and currency_pairs (TaxonomySync).
  - Images: thumbnail_url, extended.images and og_image.
  - Editor locks: `locked_fields`.
- SetReview:
  - SEO: slug, h1, meta_title, meta_description, focus_keyword, robots, og_image.
  - Images: thumbnail_url, content.images.
  - Editor locks: `locked_fields`.
- Bundle: slug, meta_title, meta_description, checkout IDs, image_url, plans.

History and redirects:
- Versioning: none in the store (no activitylog, revisions or pending table). The hub has Spatie activitylog on `Ea` only.
- 301 redirects: `redirects` table (`2026_12_03_200100_create_redirects_table.php`). `Product` boot writes one when a published product's slug changes (`Product.php:138-146`).
- Sitemap `lastmod` comes from `products.updated_at`, `set_reviews.updated_at` and bundles `updated_at` (`SitemapController.php:24-35`). Any write to the live row bumps it.

Frontend: no change needed if pending drafts never reach `/api/products` or `/api/set-reviews`. It only reads the public API.

## Minimal fix (proposed design, not applied)

Use one shared pending-draft mechanism in the store, with a new reversible table:

`content_drafts`: id, `draftable_type`, `draftable_id` (morph: Product or SetReview), `external_id` (191), `payload` json (the validated sync payload, images already localized), `source` ('ea-hub'), `received_at`, `applied_at` null, `applied_by` null, `discarded_at` null, timestamps. Add a unique index on (draftable_type, draftable_id) where open, or keep only the latest open draft by upsert. `down()` drops the table.

1. In both sync controllers, replace the `frozen()` branch. For a non-draft match, upsert the open `content_drafts` row instead of discarding, return 200 `{pending_draft: true, draft_id}` and log it. Draft rows keep today's behaviour of writing directly to the row.
2. Add a Filament action on Product and SetReview edit: "Review regenerated draft" shows a field-level diff against live. "Apply to editor" runs the existing `store()` merge logic, respecting `locked_fields`, against the record, and moves the record to `draft` or `in_review`. Re-publishing then goes through the normal gate. "Discard" is the other option. Extract the merge code once and share it between the controller and the action.
3. Hub: treat `pending_draft` as success ("Saved as a draft beside the live page in Top10EA").
4. P2: remove the legacy "Set Review" tab from Product edit, or replace it with a link to the SetReview record.

Agent: dev-backend (store: migration, controllers, Filament action; hub: response message). Optional uiux for the diff view.

## Regression tests to add

- Store: a published product receives a sync with new content. The live row and `updated_at` stay unchanged, one `content_drafts` row holds the new payload, applying it moves the record to draft or in_review with the new content, and `transitionTo(published)` still enforces the gate.
- Store: the same for a published SetReview.
- Store: after a set review sync, the Product edit form has no empty legacy Set Review tab, or the tab shows `set_reviews.content`.
- Hub: a `pending_draft` response shows the right notification and sets `last_send_ok=true`.

## Risk of the fix

- Applying a draft must not clear `locked_fields` edits. Reuse the existing merge.
- Image localization for drafts still writes files to the product's folder. They are harmless but orphaned if the draft is discarded.
- Sitemap `lastmod` must not change on draft receipt. Drafts live in their own table, so it does not.
- Bundles stay outside the shared mechanism. They overwrite live today.

## NEEDS

dev-backend (store and hub), then qa and reviewer.

## Open questions

1. When a draft is applied, should the live page stay online until re-publish (shadow draft, recommended) or go offline (`published -> draft`)? Today's workflow has no way to edit a published row in place.
2. Should bundles join the same mechanism? They have no status workflow and overwrite live today.
3. Should the legacy `products.set_review_data` column and Product "Set Review" tab be removed? Data migration: copy into `set_reviews` where no row exists.
4. Should the SetReview editor show the hidden content keys (specs_table, requirements_table, set_comparison_table, detailed_parameter_analysis, product_page_cta, review_methodology)?
5. Should a second regeneration while a draft is open replace that draft (proposed) or be rejected?

## Leftovers

`vendor/` copied (gitignored, untracked) into both worktrees for running tests. Delete with the worktrees. No servers started.
