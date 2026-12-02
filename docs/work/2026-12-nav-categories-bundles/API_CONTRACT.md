# API_CONTRACT - 2026-12-nav-categories-bundles (Phase 1, ea-store)

Base URL (dev): `http://127.0.0.1:9000`. All responses are JSON, including errors (send `Accept: application/json`).
Public endpoints: no auth. Internal endpoints: `Authorization: Bearer <STORE_API_TOKEN>` (middleware `internal.api`); wrong/missing token -> `401 {"message":"Unauthorized."}`.
Everything below is additive. Existing clients keep working unchanged.

Reserved first path segments / slugs (rejected for category and pair slugs/paths, both repos):
`shop, tools, cart, account, product, category, blog, setting-reviews, pairs, memberships, ea-bundles, contact-us, about-us, sitemap.xml, robots.txt, api, admin`.

---

## 1. GET /api/ea-categories (public)

Active categories (groups and leaves), ordered by `sort_order`, then `id`. Inactive rows never appear.
`product_count` = number of ACTIVE products (`is_active=true`) attached to the leaf; for a group = number of distinct active products attached to any of its active children. `parent_slug` is null for top-level rows. Nullable: `parent_slug`, `heading`, `intro`, `meta_title`, `meta_description`.

```json
{
  "data": [
    {
      "slug": "forex-ea", "path": "forex-ea", "name": "Forex EA", "parent_slug": null,
      "heading": null, "intro": null, "meta_title": null, "meta_description": null,
      "sort_order": 10, "product_count": 3
    },
    {
      "slug": "forex-ea-mt5", "path": "forex-ea/mt5", "name": "Meta Trader 5", "parent_slug": "forex-ea",
      "heading": null, "intro": null, "meta_title": null, "meta_description": null,
      "sort_order": 12, "product_count": 2
    }
  ]
}
```
Seed (12 rows, created by migration): forex-ea, forex-ea-mt4, forex-ea-mt5, forex-indicator, forex-indicator-mt4, forex-indicator-mt5, low-drawdown-ea, low-drawdown-ea-mt4, low-drawdown-ea-mt5, myfxbook-ea, live-signal-ea, source-code (paths/names/sort as spec P1.3).

## 2. GET /api/currency-pairs (public)

Active pairs ordered by `sort_order`, `id`. `product_count` = active products attached.
```json
{
  "data": [
    { "slug": "xauusd", "symbol": "XAUUSD", "heading": null, "intro": null,
      "meta_title": null, "meta_description": null, "sort_order": 10, "product_count": 1 }
  ]
}
```
Seed: XAUUSD, BTCUSD, EURUSD, GBPUSD, AUDCAD, XAGUSD (sort 10..60).

## 3. GET /api/products (public)

Only `is_active = true` products, always.

### 3a. No query params -> UNCHANGED shape and order (`id` asc), not paginated
```
GET /api/products
```
```json
{ "data": [ { "id": 1, "slug": "gold-ea", "name": "Gold EA", "...every pre-existing field...": "...",
              "categories": ["forex-ea"],
              "ea_categories": ["forex-ea-mt5"], "currency_pairs": ["xauusd"] } ] }
```

### 3b. Filters / sort (still unpaginated unless page/per_page present)
| param | rule |
|---|---|
| `ea_category` | slug of an ACTIVE category; products attached to exactly that row (a group slug matches nothing). Unknown/inactive slug -> `{"data": []}` (200). |
| `currency_pair` | slug of an ACTIVE pair. Unknown/inactive -> empty list. |
| `platform` | `MT4` or `MT5` (any string accepted): `products.platform` contains it, case-insensitive. |
| `q` | case-insensitive "name contains". |
| `sort` | `popular` (reviews desc, id asc), `price-asc`, `price-desc` (`sale_price_cents`, then id asc). Unknown value -> `popular`. When no `sort` is given: `popular` if any other new param is present; plain id order if no param at all (3a). |
| `page`, `per_page` | Opt-in pagination: used when at least one is present. `per_page` clamped to 1..48, default 24 (non-numeric -> 24). `page` < 1 or non-numeric -> 1. |

```
GET /api/products?ea_category=forex-ea-mt5&currency_pair=xauusd&platform=MT5&q=gold&sort=price-asc
```
-> `{ "data": [ ...same product objects... ] }`

### 3c. Paginated
```
GET /api/products?page=1&per_page=2
```
```json
{
  "data": [ { "id": 1, "slug": "gold-ea", "...": "..." }, { "id": 2, "slug": "eur-ea", "...": "..." } ],
  "links": { "first": "http://127.0.0.1:9000/api/products?page=1", "last": "http://127.0.0.1:9000/api/products?page=2",
             "prev": null, "next": "http://127.0.0.1:9000/api/products?page=2" },
  "meta": { "current_page": 1, "from": 1, "last_page": 2, "links": [ "..." ], "path": "http://127.0.0.1:9000/api/products",
            "per_page": 2, "to": 2, "total": 3 }
}
```
`per_page=1000` -> `meta.per_page` = 48. A `page` beyond `last_page` returns `"data": []` with 200 (frontend turns it into a 404 page). Query-string params other than the above are ignored.

## 4. GET /api/products/{slug} (public)

Unchanged behaviour: 404 `{"message": "..."}` when the product does not exist or `is_active=false` (unless valid `preview_token`). New fields (same as list):
- `ea_categories`: array of slugs of ACTIVE categories attached (empty array when none), ordered by category `sort_order`.
- `currency_pairs`: array of slugs of ACTIVE pairs attached (empty array when none).
`locked_fields` is never returned.

---

## 5. POST /api/internal/products/sync (ea-hub -> store, bearer)

Existing request keys are unchanged. New optional keys:

| key | type | rule |
|---|---|---|
| `ea_categories` | array of slug strings (`^[a-z0-9]+(-[a-z0-9]+)*$`, max 100) | absent -> pivot untouched. Present (also `[]`) and `ea_categories` not locked -> pivot replaced by exactly this list. Locked -> untouched, reported in `skipped_locked`. |
| `currency_pairs` | array of slug strings (same pattern) | same rules. |

Other behaviour:
- Unknown slug -> store creates an INACTIVE row (`is_active=false`, `parent_id=null`, `path=slug`, `name=headline(slug)`; a pair also gets `symbol=UPPER(slug)`), attaches it, and lists it in `created_inactive`. (Not created while that field is locked.)
- Group (non-leaf) category slug -> `422`, nothing is written (not even the product).
- Locks (`products.locked_fields`, JSON list, never written by sync): lockable keys are exactly `ea_categories`, `currency_pairs`, `short_description`, `extended.description_md`, `extended.images`, `thumbnail_url`. For a locked key sync never writes it. `short_description` lock covers the column and `extended.short_description`. For locked `extended.*` keys the stored sub-key is kept and the rest of `extended` comes from the payload.
- `thumbnail_url` and `short_description` are written only when the key is present in the payload (explicit `null` clears when not locked). Absent -> stored value untouched.
- Unchanged (hub-owned, never locked): name, version, platform, market, prices, hue, is_active, checkout IDs, legacy `categories`, meta_title, meta_description, features, vendor/myfxbook links. `set_review_data` handling is exactly as before (FU-02).
- Idempotent: the same payload twice -> identical product row, pivots and `locked_fields`.

Request:
```json
{
  "slug": "qa-test-ea-001", "name": "QA Test EA 001", "version": "v1.0", "platform": "MT5", "market": "XAUUSD",
  "categories": ["forex-ea"], "price_cents": 4900, "sale_price_cents": 4900, "is_active": true,
  "extended": { "short_description": "hub intro", "images": [] },
  "ea_categories": ["forex-ea-mt5", "brand-new-slug"],
  "currency_pairs": ["xauusd"]
}
```
Response 200/201 (same `data` as before plus new fields `ea_categories`, `currency_pairs`; two new TOP-LEVEL keys):
```json
{
  "data": { "id": 7, "slug": "qa-test-ea-001", "...": "...", "ea_categories": ["forex-ea-mt5"], "currency_pairs": ["xauusd"] },
  "skipped_locked": ["currency_pairs"],
  "created_inactive": [
    { "type": "ea_category", "slug": "brand-new-slug", "path": "brand-new-slug", "name": "Brand New Slug", "is_active": false }
  ]
}
```
- `skipped_locked`: subset of the lockable keys that sync did NOT write because they were locked AND the payload contained them (for `short_description` / `extended.*` / `thumbnail_url`: payload contained that key). Always an array.
- `created_inactive`: array (possibly empty). `type` is `ea_category` or `currency_pair`; pairs also carry `symbol`. Note: `data.ea_categories` lists ACTIVE rows only, so an inactive newly created slug is not in `data.ea_categories` (it is attached in the DB but hidden).
- Success status: 201 when the product was created, 200 when updated (as today).

Errors (JSON):
- 401 `{"message":"Unauthorized."}`
- 422 validation, e.g. group slug:
```json
{ "message": "The selected ea_categories.0 is a group, not an assignable category.",
  "errors": { "ea_categories.0": ["The selected ea_categories.0 is a group, not an assignable category."] } }
```
- 422 for a slug that is reserved or collides with a reserved path segment when it would have to be created (`errors."ea_categories.N"`).

## 6. POST /api/internal/products/{slug}/taxonomy (ea-hub -> store, bearer)

Taxonomy-only update used by the ea-hub bulk action. Body keys both optional, same rules as sync (absent = untouched, present = replace, locked = skipped, unknown = created inactive, group = 422).
```
POST /api/internal/products/qa-test-ea-001/taxonomy
{ "ea_categories": ["forex-ea-mt5"], "currency_pairs": ["xauusd", "eurusd"] }
```
Response 200:
```json
{
  "data": { "slug": "qa-test-ea-001", "ea_categories": ["forex-ea-mt5"], "currency_pairs": ["xauusd", "eurusd"] },
  "skipped_locked": [],
  "created_inactive": []
}
```
`data` here is the minimal object above (not the full product). Errors: 401 as above; 404 `{"message":"Product not found."}` when no product has that slug (also for inactive products: internal endpoint works for any product that exists); 422 as in section 5.

---

## Frontend notes (NEEDS: dev-frontend)
- `/shop` becomes `/tools` (301 from `/shop`); the store does not serve either page.
- Use `/api/ea-categories` and `/api/currency-pairs` for menu labels; filter listing pages with `?ea_category=<slug>` / `?currency_pair=<slug>&page=N&per_page=24`.
- A `page` beyond `meta.last_page` returns an empty list with 200 - render 404 yourself. Unknown/inactive category or pair: the taxonomy endpoints do not list it - render 404.

---

# Phase 2 - Memberships and EA Bundles (NCB-P2-01)

## 7. POST /api/internal/bundles/sync (ea-hub -> store, bearer, same internal key as products)
Upsert by `hub_id` (survives slug changes). Body: `hub_id` int, `type` membership|bundle, `name`, `slug` (lowercase-hyphen), `is_published` bool (all required); optional: `short_description`, `long_description`, `image_url` (absolute URL, stored and returned as-is, no host rewriting), `meta_title`, `meta_description`, `price_cents` (nullable int, USD cents), `checkout_product_id`, `checkout_variation_id` (digits, max 20), `items: [{ea_slug, position}]`. Absent optional key = stored value untouched; explicit null clears. `items` absent = pivot untouched, present = replaced; unknown `ea_slug` is skipped.
Lockable (editor-changed in Filament, skipped on sync): short_description, long_description, image_url, meta_title, meta_description. Everything else is hub-owned.
Response 200:
```json
{ "data": { "hub_id": 7, "slug": "gold-pack", "type": "bundle", "is_published": true, "locked_fields": [] },
  "skipped_items": ["unknown-ea"], "skipped_locked": ["long_description"] }
```
Errors: 401 bad token; 422 validation, or slug already used by a different `hub_id`.

## 8. Public endpoints (no auth)
`GET /api/memberships`, `GET /api/bundles` -> `{ "data": [ { slug, type, name, short_description, image_url, price, buy_url, item_count } ] }`. Published only, ordered by name ascending, not paginated. `price` = price_cents/100 (float) or null. `item_count` counts active products only.
`GET /api/memberships/{slug}`, `GET /api/bundles/{slug}` -> `{ "data": { ...list fields, long_description, meta_title, meta_description, items: [ { position, product: { slug, name, platform, thumbnail_url, rating } } ] } }`. Items: active products only, position order. `product.thumbnail_url` is the raw stored value (not host-rewritten).
404 `{"message":"Not found."}` for unpublished, unknown, or wrong type.
`buy_url` via CheckoutUrlBuilder, utm_medium `membership_page` | `bundle_page`; null when no product ID or checkout disabled. Raw checkout IDs are never in the JSON. Nullable: short_description, long_description, image_url, price, buy_url, meta_*.
