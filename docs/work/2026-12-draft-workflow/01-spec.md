# 01 - Spec: draft workflow (2026-12-draft-workflow) - MODE: fast, GATE 1

## 1. Goal
ea-hub only generates and drafts; publishing happens only in the Top10EA backend (`ea-store` Filament), by an admin, after review.
Today any hub user can push a product live (`ViewEa.php:49`), the import token sets `is_active`, the backend has no status workflow,
and a hub rename creates a second live product. After this change, nothing reaches the site without an admin publishing it in the backend,
and editor work in the backend is never overwritten by a hub re-import.

## 2. User stories
- Editor (hub): generate content with SEO data and send it to Top10EA as a draft, with no way to publish.
- Editor (backend): edit content, images and SEO (with counters), then submit for review.
- Admin (backend): approve and publish, or send back; publishing is refused while SEO title, meta description or slug is empty.
- Visitor: sees only products an admin published; existing product URLs keep working.

## 3. Scope
IN: backend `products.status` + `external_id`; sync endpoint hardening; backend status actions, publish gate, slug field, counters;
hub statuses, removal of publish actions, "Send to Top10EA"; set-review sync can no longer publish.
OUT: frontend changes (none needed, see 6); automatic redirects on slug change; a draft/review workflow for set reviews (they keep the
existing backend `is_published` toggle); bundles/memberships hub publish (see OPEN QUESTIONS); sending hub meta_title_2/3, focus_keyword,
rank_math_focus_keyword, keywords (backend has no field for them); price editing in the backend.

## 4. Acceptance criteria
Roles: backend admin = `users.is_admin = 1`, editor = any other panel user. Hub roles as today (`admin`, `editor`).

Hub (ea-hub)
1. Given any hub user, when they open an EA view, a product page view or a set review view, then no action labelled or named Publish,
   Unpublish, Reject or Submit for Review exists (`ViewEa` `publish_product_page` and `publish_set_review` are removed; `ViewProductPage`
   and `ViewSetReview` lose `submit_for_review`, `reject`, `publish_to_store`, `unpublish`). Evidence: Pest/feature test asserting the
   actions are absent + screenshot.
2. Given the migration has run, then `product_pages.status` and `set_reviews.status` only contain `generating`, `generated` or `sent`:
   `draft` -> `generated`, `in_review` -> `sent`, `published` -> `sent`; column default `generated`. Evidence: test on seeded rows of each old value.
3. Given an EA, when content generation runs, then the record is `generating` during the call, `generated` on success, and returns to its
   previous status on failure; `meta_title_1` and `meta_description` are filled from the AI response as today (`GenerateEaContent.php:64-65`).
4. Given a product page in `generated` or `sent`, when a hub user (admin or editor) runs "Send to Top10EA" (form: price_cents, sale_price_cents,
   hue; no is_active toggle), then the payload contains `external_id` = `ea-hub:ea:{eas.id}`, `slug` (hub suggestion), `meta_title`
   (= meta_title_1 ?? name), `meta_description`, and contains no `is_active`, `status` or `published_at`; on success the status becomes `sent`,
   on final failure it becomes `generated`. Same for set reviews ("Send to Top10EA" on `ViewSetReview`; payload adds `product_external_id`, no `is_published`).
5. Given a `sent` record, when it is edited in the hub, then its status becomes `generated` (replaces the published -> in_review hook in
   `ProductPage.php:46`, `SetReview.php:47`).
6. Given bundles reference EAs via product page status (`BundleSupport.php:41,89,162`), then those checks use `sent` instead of `published`
   and the bundle EA picker lists the same EAs before and after the migration.

Backend (ea-store)
7. Given the migration has run, then `products.status` exists (string 20, not null, default `draft`, indexed; values `draft|in_review|approved|published`)
   and every row with `is_active=1` has `status=published`, every row with `is_active=0` has `status=draft`; `slug`, `published_at` and
   `is_active` are unchanged. Evidence: migration test + row counts before/after on a copy of the DB, proven on MariaDB.
8. Given any product save, then `is_active` is derived: `is_active = (status === 'published')`. All existing public queries (API list/show,
   sitemap, categories, pairs, bundles, checkout) keep filtering on `is_active`, so only `published` products are public. Given a draft,
   when `GET /api/products/{slug}` is called without preview token, then 404; with a valid preview token, then 200.
9. `products.external_id` exists (string 191, nullable, unique). Given a sync with an `external_id` that matches a product, then that product
   is updated. Given no match, then a product with the payload `slug` and `external_id IS NULL` is claimed (external_id written). Given neither,
   then a new product is created with `status=draft`. Given the payload slug belongs to a product with a different external_id, then 422
   `{"message":"Slug already used by another product."}`.
10. Given a sync payload with `status`, `is_active` or `published_at` (any value), then those keys are ignored, a warning is logged
    (`product sync: ignored publish fields` with external_id and keys) and the response contains `ignored_fields`. A new product is `draft`;
    an existing product keeps its status. Evidence: test with `status=published`, `is_active=true`.
11. Given an existing product, when it is re-imported, then: locked fields (`locked_fields`) are not changed (as today); the backend `slug`
    is never changed by the payload (it is editor-owned after the first import; reported in `skipped_locked` as `slug`); `status`,
    `published_at` and `is_active` are unchanged for every status; untouched fields update as today.
12. Given the set-review sync (`SetReviewSyncController`), when the payload has `is_published`, then it is ignored and logged; new set
    reviews are created with `is_published=false`, existing ones keep their value. If `product_external_id` matches a product, the set review
    links to that product's backend slug.
13. Given an editor or admin on a `draft` product, "Submit for review" moves it to `in_review`. From `in_review`, any user can "Back to draft".
14. Given an admin, "Approve" moves `in_review` -> `approved`; "Publish" moves `approved` -> `published`; "Back to draft" moves `approved`
    -> `draft`; "Unpublish" moves `published` -> `draft`. Given an editor, these actions are not visible AND the server-side transition
    refuses them (test calls the transition directly as an editor and gets an exception/403). No other transition exists
    (draft -> published is impossible). The status is not a form field.
15. Given an approved product with empty (null or whitespace) SEO title, meta description or slug, when an admin clicks Publish, then the
    status stays `approved` and a danger notification shows exactly: `Cannot publish. Missing: SEO title, Meta description.` (listing only the
    missing ones, in the order SEO title, Meta description, Slug).
16. Given the product edit form, then the SEO tab shows a Slug input (required, `^[a-z0-9]+(?:-[a-z0-9]+)*$`, unique) editable only while
    `published_at` is null; once a product has ever been published it is disabled with helper text
    `The URL is fixed after first publish. Ask an admin to add a redirect if it must change.` Editing it adds `slug` to `locked_fields`.
17. Given the SEO title and meta description inputs, then each shows a live counter `n / 60` and `n / 160`. Limits are soft: over the limit the
    counter text turns warning colour and saving is allowed (meta_title keeps its hard max 255).
18. Given the product list, then a Status badge column (draft gray, in_review warning, approved info, published success) and a status filter
    replace the "Live" icon column.

End to end (lean checks)
19. Generate an EA in the hub -> no publish option (AC1) -> Send -> backend shows it as `draft` with SEO title and meta description filled ->
    edit SEO title -> Publish with empty meta description is blocked (AC15) -> fill it, review, approve, publish -> visible in API and sitemap ->
    re-send from hub -> the edited SEO title and `published` status are kept -> POST a payload with `status=published` for a new external_id ->
    it is `draft`. Evidence: QA log with seeded data, stated as seeded.
20. Given production-like data, all previously live product URLs return 200 and the sitemap product list is identical before and after (AC for request item 6).

## 5. Affected repos
ea-hub: `app/Filament/Resources/Eas/Pages/ViewEa.php`, `ProductPages/Pages/ViewProductPage.php`, `SetReviews/Pages/ViewSetReview.php`,
infolists/tables status options, `Models/ProductPage.php`, `Models/SetReview.php`, `Actions/GenerateEaContent.php`, `Actions/PublishToStore.php`,
`Actions/PublishSetReviewToStore.php`, `Jobs/Sync*ToStore.php`, `Bundles/BundleSupport.php`, one migration, tests.
ea-store: one migration, `Models/Product.php`, `Api/ProductSyncController.php` (incl. `localizeImages()` lookup by the matched product, not the payload slug),
`Api/SetReviewSyncController.php`, `Filament/Resources/ProductResource.php` + `Pages/EditProduct.php`, tests. top10ea-web: none.

## 6. Data and API
| Hub field | Payload key | Backend field | Owner after first import |
|---|---|---|---|
| meta_title_1 ?? name | meta_title | meta_title ("SEO title") | editor once edited (locked) |
| meta_description | meta_description | meta_description | editor once edited (locked) |
| eas.slug (name+version) | slug | slug | backend, always (suggestion only) |
| eas.id | external_id | external_id | hub, immutable |
| short_description | description / extended.short_description | as today | as today |
Public API response shape is unchanged (`is_active`/`is_purchasable` still present, now derived), so the frontend contract holds.
Hub checkout guard (`PublishToStore.php:27`) stays and still depends on `checkout.enabled` (message text becomes "...before sending");
the backend publish gate does not check checkout IDs.

## 7. UX
Backend only: header actions on Edit Product per AC13-14 with confirmation modals; counters; status badge. No loading/empty states beyond Filament defaults.

## 8. Trust and compliance
No change to risk warning, buy button or claims. No new tracking. Do not add affiliate disclosure.

## 9. Risks
- GATE 2 candidate: AC7 migration rewrites status on live products. Run on a DB copy first; compare live slug lists (AC20).
- Re-sending a hub EA updates untouched fields of a published product live without review (literal reading of request item 5). See OQ1.
- Existing products whose hub slug already changed get no external_id match and are created as a new draft (not public). Editor deletes the duplicate.
- Hub "Preview in Store" uses the hub slug; it misses if an editor changed the backend slug before first publish.
- Hub migration down is lossy (`sent` cannot be split back into in_review/published; down maps `sent` -> `published`).

## 10. Rollout and rollback
Order: merge hub-images fix, then backend (T1-T3) deploy, then hub (T4-T5). Backend first is safe: old hub payloads still work (is_active ignored).
Rollback: revert code + `migrate:rollback` of the two backend columns; visibility is unaffected because `is_active` was kept in sync throughout.

## 11. OPEN QUESTIONS
1. Re-sending to a product that is `in_review`, `approved` or `published`: should untouched content still update (current spec, literal request),
   or should the import change nothing until the product is back in `draft`? The latter is safer but then hub price changes need a backend price field.
2. Bundles and memberships still have a hub Publish action and the bundle sync accepts `is_published` from the token. Bring them under the same rule in a follow-up?
3. Set reviews: is the existing backend `is_published` toggle (any panel user) enough, or should set reviews get the same draft/review/admin-publish workflow?
