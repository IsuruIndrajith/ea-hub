# 01 - Spec: set review draft workflow (2026-12-set-review-workflow) - GATE 1

## 1. Goal
Set reviews follow the same rule as products: the hub only generates and drafts; a set review reaches the site only when an
admin publishes it in the ea-store "Setting Reviews" edit page, and admin edits are never overwritten by a hub re-send.
Today the store has only an `is_published` toggle, sync can create unlinked rows (row 4), and editor edits are overwritten.
The product implementation (`Product::TRANSITIONS`, `transitionTo()`, `missingForPublish()`, the derive-on-save hook,
`EditProduct` header actions, `ProductSyncController` lock/freeze logic) is **extracted and reused, not copied**.

## 2. User stories
- Admin (store): edit a drafted set review, submit it for review, publish it; publishing is refused while required SEO fields are empty.
- Hub user: "Send Set Review to Top10EA" creates or updates a draft linked to the EA's product; reports sent / not changed / failed.
- Visitor: sees only published set reviews; existing set review URLs keep working.

## 3. Scope
IN (ea-store): shared workflow trait + shared Filament actions; `set_reviews` columns `status`, `published_at`, `external_id`,
`locked_fields`; sync rewrite; edit page actions, list badge/filter; migration of existing rows.
IN (ea-hub): none in code (it already sends `external_id = ea-hub:ea:{id}`, `PublishSetReviewToStore.php:68`); tests only.
OUT: frontend changes (contract kept, see 6); redirects on set review slug change; hub image localization for set reviews;
bundles/memberships; showing store status in the hub (the hub does not show it for products either).

## 4. Shared implementation (required design)
- `App\Models\Concerns\HasPublishWorkflow` (trait): constants `DRAFT`, `IN_REVIEW`, `PUBLISHED`, `TRANSITIONS`; `transitionTo($to, ?User)`
  (admin check, transition check, publish gate); `missingForPublish()` built from an abstract `publishRequirements(): array<label, closure|field>`;
  a `saving` hook that derives the public flag (`publicFlagColumn()`: `is_active` for Product, `is_published` for SetReview) from `status`,
  defaults `status` to `draft`, sets `published_at` on first publish, and keeps the legacy "new row with only the flag" mapping.
  `Product` uses it with no behaviour change (`Product::DRAFT` etc. still resolve; existing product tests stay green).
- `App\Filament\Concerns\HasWorkflowActions` (trait): the Submit for review / Publish / Back to draft / Unpublish / Release to ea-hub
  actions now in `EditProduct::getHeaderActions()`, used by both `EditProduct` and `EditSetReview`.
- Sync lock/freeze helpers shared where the code is the same (frozen response shape, ignored-fields logging); dev decides the exact split.

## 5. Acceptance criteria
Store model and admin
1. Given the migration, then `set_reviews` has `status` (string 20, not null, default `draft`, indexed), `published_at` (nullable timestamp),
   `external_id` (string 191, nullable, unique), `locked_fields` (json, nullable). Proven on MariaDB and SQLite.
2. Given existing rows, then `is_published=1` -> `status=published`, `published_at=created_at`; `is_published=0` -> `draft`, `published_at` null.
   `slug`, `product_id`, `product_slug` unchanged. Evidence: before/after row dump on a DB copy.
3. Given any save, then `is_published = (status === 'published')`; a direct `is_published` write on an existing row is ignored.
   The `is_published` Toggle is removed from the form.
4. Given an admin, then transitions are exactly draft->in_review, in_review->draft|published, published->draft (Unpublish);
   draft->published throws. Given a non-admin, `transitionTo` throws `AuthorizationException` and no action is visible. Status is not a form field.
5. Given an in_review set review with empty (null/whitespace) required fields, when Publish is clicked, then the form is saved, status stays
   `in_review` and the danger notification reads exactly `Cannot publish. Missing: <list>.` in this order: `SEO title` (meta_title),
   `Meta description`, `Slug`, `Page heading (H1)`, `Linked product` (product_id null). See OQ1 for one more condition.
6. Given the edit form, then Slug is editable while `published_at` is null and disabled after (helper text as on products); SEO title and
   meta description show `n / 60` and `n / 160` counters (soft limits).
7. Given the list, then a Status badge column (draft gray, in_review warning, published success) and a status filter replace the "Live" icon;
   the URL slug column shows `/setting-reviews/{slug}` (today it wrongly shows `/blog/`).
8. Given a form save that changes `slug`, `h1`, `meta_title`, `meta_description`, `focus_keyword`, `thumbnail_url` or a `content.<key>`,
   then that key is added to `locked_fields` (only when the value really changed) and shown in the subheading; "Release to ea-hub" removes keys.

Public visibility (no frontend change)
9. Given a draft or in_review set review, then `GET /api/set-reviews` omits it, `GET /api/set-reviews/{slug}` is 404 without preview token /
   internal key and 200 with one, it is absent from the sitemap, and `ProductResource.set_review_slug` is null. Given published, all four show it.
   The response keeps `is_published` (now derived); no field is removed.

Sync (`POST /api/internal/set-reviews/sync`)
10. `external_id` is required. The product is found by `Product.external_id` only. If none, 422
    `{"message":"Product not found in Top10EA. Send the product page first."}` and nothing is written.
11. Match order: set review with that `external_id`; else the set review linked to the found product (`product_id`) with `external_id`
    null (claimed: external_id written); else a legacy row with `product_slug` = payload `product_slug` and `external_id` null (claimed);
    else create. If the matched-by-product row has a different `external_id`, 422 and nothing written.
12. A new set review is `draft`, linked: `product_id` = found product, `product_slug` = that product's store slug (not the hub slug).
13. Payload keys `status`, `is_published`, `published_at` are ignored, logged (`set review sync: ignored publish fields`, with external_id and keys)
    and returned in `ignored_fields`. Evidence: test sending `is_published=true, status=published` for a new external_id -> `draft`.
14. Re-send to a `draft`: untouched fields update; `locked_fields` keys and the `slug` (store-owned after create) are kept and listed in
    `skipped_locked`; `content` merges per key (locked `content.<key>` keeps the stored value); `product_id`/`product_slug` are re-linked.
15. Re-send to `in_review` or `published`: nothing changes except claiming a null `external_id`; response has `frozen: true`; logged.
16. Hub: on `frozen`, the hub shows "Not changed in Top10EA" and the EA view shows `not changed (in review/published)`; on 422 it shows
    "Set review send failed" with the store message. Evidence: hub feature test with `Http::fake` for both responses; payload contains
    `external_id` and no `is_published`/`status`.

End to end (lean QA, seeded data, say so)
17. Generate set review in hub -> Send -> store shows it `draft`, linked to the EA's product (product column / `product_id`), SEO fields filled ->
    edit H1 -> clear meta description, Publish blocked with the exact message -> fill it -> Submit for review -> Publish -> visible at
    `/setting-reviews/{slug}`, in `/api/set-reviews` and sitemap -> re-send from hub -> "Not changed", edited H1 kept -> Unpublish -> 404 and gone
    from sitemap -> re-send -> draft takes untouched-field updates, H1 kept.
18. Rows 1-3: their URLs return 200 and the sitemap set_review list is identical before and after the migration (row 4: see section 9).

## 6. Data and API
| Payload key | Store field | Owner after create |
|---|---|---|
| external_id (`ea-hub:ea:{id}`) | external_id | hub, immutable |
| product_slug | product_slug (fallback lookup of legacy rows only) | store (product's slug) |
| slug | slug | store, always (set on create only) |
| h1, meta_title, meta_description, focus_keyword, thumbnail_url, content.* | same | hub until edited in store (then locked) |
| - | status, published_at, robots, og_image, locked_fields | store |

`is_published` is **kept as a derived column** (decision): every reader (`SetReviewController`, `SitemapController`, `ProductResource:108`,
`BundleController:96`, frontend `api.ts:203`) keeps working unchanged. Dropping it would touch five readers and the frontend type for no gain.

## 7. Trust and compliance
No change to risk warning, CTA or claims; no new tracking. Do not add affiliate disclosure.

## 8. Risks
- **GATE 2:** AC2 migration rewrites status on live rows. Run on a DB copy first, compare live URL and sitemap lists (AC18).
- Legacy products with `external_id` null: set review send returns 422 until the product page is re-sent (product frozen path claims the id). Hub message says so.
- `published_at=created_at` for migrated rows is an approximation (no earlier data exists); not shown publicly today.
- Refactoring `Product` into the trait can regress products: the full product test suite must pass unchanged.

## 9. Data fix for row 4 (pending DIAGNOSIS.md)
Placeholder. Row 4 (`btx-precision-ai-mt5-v2-4-setfiles-settings`, is_published=1, product_id NULL) is diagnosed by the debugger.
The fix (relink to product #31 and set `draft`, or delete and re-send) is a separate, reviewed step after DIAGNOSIS.md; it is not part of
the migration. Until then AC18 excludes row 4.

## 10. Rollout and rollback
Store first (migration + code), then re-send from hub. Hub needs no deploy. Rollback: revert code, `migrate:rollback` drops the four
columns; visibility is unaffected because `is_published` stayed in sync.

## 11. OPEN QUESTIONS (each has a default the team uses if unanswered)
1. Must the linked product be `published` before its set review can be published (else the page links to a 404 product)?
   **Default: yes**, add `Linked product not published` to the gate message.
2. Should Publish also require a non-empty risk disclaimer (`content.risk_disclaimer`)? **Default: yes**, label `Risk disclaimer`, last in the list.
3. When a product is unpublished, should its published set review be unpublished automatically? **Default: no** (no cascade); the admin unpublishes it by hand.
