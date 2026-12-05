# 01 - Spec: EA SKU / EA ID (2026-12-ea-sku) - MODE: fast

## 1. Goal and why
Every EA gets one permanent, unique, human-readable ID (`T10EA-0001`) set by an admin in the ea-store backend before publishing. The ID is shown on the page and in structured data, and it never changes after the EA has been public. It gives the catalogue a stable reference for support, comparisons and future integrations. Today the only cross-app key is the slug (AUDIT.md q7).

## 2. User stories
- Admin: I set or suggest the EA ID while the EA is a draft or in review, so that every published EA has one.
- Admin: after publishing, the ID is locked and I can only change it through an explicit action that is logged, so that public IDs stay stable.
- Visitor: I see "EA ID: T10EA-0008" on the product page, so that I can quote it in a support request.

## 3. Scope
IN: ea-store migration, config, model, Filament field, suggest/lock/change action, table column, publish guard, backfill command, sync `sku_suggestion`, API `sku`. ea-store-frontend: the key-details line and JSON-LD.
OUT: ea-hub code (the hub has no SKU field; it sends nothing yet, and the store contract is ready for it); bundles, memberships and set reviews; showing the SKU on cards or listings; search by SKU on the frontend.

## 4. Decisions (settled)
- **Config** `config/sku.php`: `prefix` = `T10EA-`, `pad` = 4, `required_for_publish` = `env('SKU_REQUIRED_FOR_PUBLISH', true)`. Regex derived from config: `^{prefix}(\d{pad}|[1-9]\d{pad,max_digits-1})$` with `max_digits` = 6 (config, default). `T10EA-10000` up to `T10EA-999999` are valid; longer numbers are rejected, and Suggest next ID and the backfill show an error instead of a 500 once the next number would exceed `max_digits`. `T10EA-00001`/`T10EA-001` are invalid, so one number has exactly one spelling.
- **Case:** input is trimmed and uppercased before validation and on save (model mutator). `t10ea-0012` is stored as `T10EA-0012`.
- **Column:** `products.sku` varchar(32), nullable, unique index (well below 191). Products have no soft deletes and no delete action, so "reserved after soft delete" does not apply. A hard-deleted row frees its SKU.
- **Next ID** (`Product::nextSku()`): the highest number among SKUs that match the current format, plus 1, or 1 if there are none, zero-padded. Gaps are not filled. Two admins who save the same number at the same time: the unique rule gives a form error, and the unique index guarantees that no duplicate is stored (a rare raw error in a true same-millisecond race is acceptable).
- **"Was public"** = `published_at !== null` OR the status is `published` (the same rule as slug-version, `Product.php:80`). **Locked** = was public AND the SKU is not empty. In draft/in_review with no public history, the SKU is editable. A legacy published EA without a SKU can still get one.
- **Override:** the header action "Change EA ID" is visible only when the SKU is locked. It opens a confirmation modal with a new-value input (same format and unique rules) and writes `Log::warning('product sku changed after publish', [product_id, old, new, user_id])`. The store has no activity-log package, so the Laravel log is the audit trail. Admin-only, like every store action.
- **Publish guard:** `missingForPublish()` adds `'sku' => 'EA ID (SKU)'` (last in order) when the flag is true. Submit for review is not blocked.
- **Sync:** an optional `sku_suggestion` (nullable string, max 32). It is used only when the product is created or is a draft, its `sku` is null, and the normalized suggestion is valid and free. Otherwise it is silently ignored (sync still succeeds, info log). A direct `sku` key in the payload joins the existing ignored list (`ignored_fields`). Frozen products (in_review/published): nothing changes, as today.
- **JSON-LD:** the page's LD type is `SoftwareApplication`, where schema.org does not define `sku`. So `sku` goes into the `offers` object (valid there) and is omitted when the SKU is null or there is no offer. Output goes through the existing `ldScript` escaping (`seo.ts:21`).
- **Public display:** sequential IDs reveal the catalogue size. The orchestrator judged this acceptable; shown to the user at GATE 1.

## 5. Acceptance criteria
1. Given a MariaDB copy, when `php artisan migrate` runs, then `products.sku` is varchar(32) NULL with a UNIQUE index (`SHOW INDEX` output), existing rows have NULL, and `migrate:rollback --step=1` drops it.
2. Given the edit form, when the admin saves `t10ea-0012 `, then the DB stores `T10EA-0012`. `T10EA-12345` is accepted. `T10EA-001`, `T10EA-00001`, `EA-0001` and `T10EA-0001x` are rejected with "Use the format T10EA-0001." (the example is built from config).
3. Given product A has `T10EA-0005`, when the admin saves product B with `t10ea-0005`, then B shows "This EA ID is already used by another EA." and B is unchanged. A test proves that a direct DB insert of a duplicate throws.
4. Given the SKUs `T10EA-0001` and `T10EA-0007` (plus a product without one), when "Suggest next ID" is clicked, then the field shows `T10EA-0008` and nothing is saved until Save. With no SKUs it shows `T10EA-0001`. After `T10EA-9999` it shows `T10EA-10000`.
5. Given a product with a SKU that was public, when the edit form opens, then the field is disabled with the hint "Locked: this EA has been published.", the suggest button is hidden, and a Livewire save with a different `sku` state leaves the DB value unchanged. Given a draft/in_review product that was never public, or a public one with an empty SKU, the field is editable.
6. Given a locked SKU, when the admin uses "Change EA ID", enters a valid free value and confirms, then it is saved and `storage/logs` contains `product sku changed after publish` with product_id, old, new and user_id. An invalid or duplicate value shows the AC2/AC3 errors. Cancel changes nothing.
7. Given an in_review product with no SKU and the flag on, when Publish is clicked, then "Cannot publish. Missing: EA ID (SKU)." appears and the status stays in_review. With an empty SEO title too: "Cannot publish. Missing: SEO title, EA ID (SKU).". With `SKU_REQUIRED_FOR_PUBLISH=false` it publishes. "Submit for review" works without a SKU.
8. Given the EA list, then an "EA ID" column shows the SKU (or "—"), is sortable, and searching `0008` or `T10EA-0008` finds that EA.
9. Given the edit form, then the helper text reads: "Public EA ID shown on the product page and in search data. Format T10EA-0001. Not the ea-hub link (external_id) and not the bestforextool checkout product/variation ID. Locked once the EA has been published."
10. Given 3 products without a SKU (one draft, one in_review, one published, with one `created_at` tie broken by `id`) and one with `T10EA-0004`, when `php artisan products:assign-skus` runs (dry-run is the default; `--dry-run` is accepted), then it prints id, name, status, created_at and proposed SKU as `T10EA-0005..0007` in creation order, all unique, plus "Dry run: 3 SKUs proposed, nothing written. Re-run with --apply.". The DB is unchanged and the exit code is 0.
11. Given the same data, when `--apply` runs, then exactly the dry-run list is written (in one transaction), and a second run proposes 0.
12. Given sync payloads: a new product with `sku_suggestion: "t10ea-0020"` (free) gets `T10EA-0020`. An invalid or taken suggestion leaves `sku` null and the sync still returns success. A draft with `T10EA-0003` re-imported with or without a different suggestion keeps `T10EA-0003`. A payload key `sku` is listed in `ignored_fields` and has no effect. In_review/published products are unchanged (`frozen: true`).
13. Given a published product with a SKU, when `GET /api/products/{slug}` and `GET /api/products` are called, then each product object has `"sku": "T10EA-0008"`, and a product without one has `"sku": null`.
14. Given the product page with `sku` set (mocked API or seeded; say which), then `[data-testid="ea-sku"]` shows "EA ID: T10EA-0008" in the hero under the rating line, also when `growth` is 0. With `sku` null the element is absent and the page has no "EA ID" text.
15. Given `productLd` with a SKU and an offer, then `offers.sku` equals the SKU. Without a SKU or without an offer, there is no `sku` key. A unit test in `seo.test.ts` covers this, and a page check shows it inside the escaped `application/ld+json` script.
16. Then `php artisan test`, `pint --test`, `npm run typecheck`, `npm run lint`, `npm run build` and the existing publish-gate tests pass (output pasted). The risk warning near the buy button is unchanged.

## 6. Affected repos
ea-store (`ProductResource.php` field and column, `EditProduct.php` action, `Product.php`, `ProductSyncController.php`, `Http/Resources/ProductResource.php`, new migration, config and command). ea-store-frontend (`lib/api.ts` type, `routes/product.$slug.tsx`, `lib/seo.ts`). ea-hub: none.

## 7. Data and API
`products.sku` is store-owned. The hub may only suggest a value, and a re-import never overwrites it. API: `sku: string|null` on the product resource. Sync contract: `sku_suggestion?: string|null`. Update the API contract doc.

## 8. UX notes
The field sits in the SEO tab under the slug, with a suffix action "Suggest next ID". Locked state: disabled input plus the hint. On the frontend: one muted text line, nothing for null. No new loading, error or 404 states.

## 9. Trust and compliance
No affiliate disclosure. The risk warning near the buy button stays untouched. There are no claims or urgency, and the SKU is not personal data, so there is no tracking impact.

## 10. Risks and edge cases
- **GATE 2:** `--apply` on live data. Run the dry-run on prod, the user approves the list, then apply. Agents run it only on test or copy DBs.
- Changing `prefix`/`pad` after the backfill makes old SKUs fail the regex on draft saves, and they are no longer counted by nextSku. Fix the format before the backfill.
- Deleting the product with the highest SKU lets nextSku reuse that number (there is no delete action today).
- The lock is enforced in the form (disabled, not dehydrated) and the sync never writes `sku`. GATE 1 added a model-level guard: `Product` throws on a locked SKU change unless it goes through `changeSku()`, so tinker or a command cannot bypass the lock.

## 11. Rollout and rollback
Merge after slug-version. Migrate, deploy the API, deploy the frontend (null-safe in either order), run the dry-run on prod, wait for GATE 2 approval, then `--apply`. Rollback: revert the frontend (it ignores the field), then `migrate:rollback --step=1` (this loses the assigned SKUs, so export them first with `SELECT id, sku`).

## 12. Open questions
1. JSON-LD: is `offers.sku` acceptable, which means no SKU in the structured data of EAs without a buy URL or price? The alternative is typing the page as `["SoftwareApplication","Product"]`, which changes which Google rich results apply.
2. Is `T10EA-` with 4 digits the final format? It must be fixed before the backfill runs.
