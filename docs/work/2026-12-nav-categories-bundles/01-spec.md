# 01-spec - 2026-12-nav-categories-bundles

Status: APPROVED at GATE 1 and GATE 2 (2026-12-01). Author: pm. Revision 2 (2026-12-01): user answers Q1-Q18 and GATE 2 decisions applied (see `handoffs/02-pm.md` for the change list).
Source of truth: `00-request.md`, user answers in `STATUS.md`, GATE 2 decisions at the end of `02-gate2-sync-locks.md`. Repo names: top10ea-backend = `ea-store`, top10ea-web = `ea-store-frontend`, `ea-hub`.

---

## 0. Ground truth: what exists today (read from code on 2026-12-01)

File paths are relative to each repo. Line numbers are cited in `handoffs/01-pm.md`.

| # | Finding | Where |
|---|---|---|
| G1 | ea-hub pushes an EA with `PublishToStore::run()` -> `EaStoreClient::syncProduct()` -> `POST /api/internal/products/sync` (bearer `STORE_API_TOKEN`). Triggered by `ViewEa` "Publish Product Page" (synchronous) and `ViewProductPage` "Publish to Store" (queued job `SyncProductToStore`, admin only, status `in_review` only). Price, hue and `is_active` are typed into the publish modal every time. Only the queued job sets `ProductPage.status = 'published'` (`app/Jobs/SyncProductToStore.php:33`). | ea-hub `app/Actions/PublishToStore.php`, `app/Services/EaStoreClient.php`, `app/Filament/Resources/Eas/Pages/ViewEa.php`, `app/Filament/Resources/ProductPages/Pages/ViewProductPage.php` |
| G2 | **No mechanism protects editor changes on re-import.** `ProductSyncController` does `Product::updateOrCreate(['slug'=>...], $updateData)` with every field. Only `checkout_product_id` / `checkout_variation_id` are skipped when the key is absent. Consequences today: a re-publish overwrites `extended` (editor's `description_md` and gallery `images`), sets `short_description` to null (ea-hub never sends that key), sets `thumbnail_url` to null (ea-hub never sends it), sets `set_review_data` to null, and forces `is_active` to the modal value. Same pattern for set reviews (`SetReviewSyncController`). Phase 1 builds the lock mechanism (GATE 2 approved). | ea-store `app/Http/Controllers/Api/ProductSyncController.php`, `app/Http/Controllers/Api/SetReviewSyncController.php`, `app/Filament/Resources/ProductResource/Pages/EditProduct.php` |
| G3 | Editors in ea-store can edit only: short description, description (markdown in `extended.description_md`), thumbnail, gallery (`extended.images`), three set-review text fields. No categories, no platform, no `is_active` control (the table shows "Live" read-only). ea-store has no generated/in_review/approved workflow; visibility is `products.is_active` only. The editorial status lives in ea-hub (`ProductPage.status`). | ea-store `app/Filament/Resources/ProductResource.php`, `EditProduct.php` |
| G4 | ea-store already has a legacy `categories` table (slug, name) + `category_product` pivot. ea-hub fills it automatically: `resolveCategories()` sends `gold-ea` if pairs contain XAUUSD/GOLD and `forex-ea` if platform contains "MT" (always at least `forex-ea`). The store `firstOrCreate`s unknown slugs and replaces the pivot only when the list is non-empty. `GET /api/categories` returns categories with at least one active product. The frontend uses it in `/category/$slug` and the `/shop` "All categories" select. | ea-hub `PublishToStore.php`; ea-store migration `2026_11_07_120000_extend_products_orders_and_categories.php`, `app/Models/Category.php`, `app/Http/Controllers/Api/CategoryController.php`; frontend `src/routes/category.$slug.tsx`, `src/routes/shop.tsx` |
| G5 | ea-hub `eas.platform` is a free-text string ("MT4, MT5, or Both"); `eas.supported_pairs` is a JSON array that is **not in the EA form** (only used by `PublishToStore` to derive `market` and legacy categories). ea-store `products.platform` is a string, `products.market` a string. `drawdown` is always sent as `0`. | ea-hub migration `2026_11_11_102912_create_eas_table.php`, `app/Models/Ea.php`, `EaForm.php`, `PublishToStore.php` |
| G6 | ea-hub has `EaSignal` (type `mql5` or `myfxbook`, URL) and `eas.myfxbook_link`. | ea-hub `app/Models/EaSignal.php`, `EaForm.php` |
| G7 | **No blog/post model exists** in ea-store or ea-hub. The frontend route `/blog/$slug` already exists and renders **set reviews**, and ea-hub's "Set Review Synced" notification links to `/blog/{slug}`. Set reviews also render at `/setting-reviews/$slug`. | frontend `src/routes/blog.$slug.tsx`; ea-hub `ViewEa.php`; ea-store `app/Models/*` |
| G8 | **BFX checkout is already merged to `main` in all three repos.** `checkout_product_id` / `checkout_variation_id` live on ea-hub `eas` and ea-store `products`; `buy_url` is built by ea-store `CheckoutUrlBuilder` and returned by `ProductResource`; the raw IDs are never public. Phase 2 does not need to wait. | `.git/logs/refs/heads/main` in each repo; ea-store `app/Services/CheckoutUrlBuilder.php`, `app/Http/Resources/ProductResource.php` |
| G9 | Frontend header: logo -> `/`, desktop nav (`hidden md:flex`) with "Expert Advisors" (`/shop`), "Setting Reviews", two dead `<span>`s ("Guides", "Reviews"), Account and Cart icons, "Get started" button. **No mobile menu at all.** Footer holds the risk warning sentence. | frontend `src/components/SiteHeader.tsx` |
| G10 | EA card `ProductCard`: thumbnail or gradient art, platform badge, growth badge, discount badge, name+version (links to `/product/$slug`), star rating + review count, old/sale price, compact `BuyButton`. No rank, no score. Compact Buy button shows no disclosure; primary/sticky show "We may earn a commission on purchases." and the link has `rel="sponsored"`. | frontend `src/components/ProductCard.tsx`, `src/components/BuyButton.tsx`, `docs/DESIGN_SYSTEM.md` |
| G11 | `GET /api/products` is **not paginated**: `->get()` of all active products. `docs/api-contract.md` in ea-hub wrongly says it is paginated and is titled "ForexEA360" (stale, FU-01). `/shop` filters and sorts client-side over the full list (q, cat, platform, sort). | ea-store `ProductController.php`; frontend `src/routes/shop.tsx`, `src/lib/api.ts` |
| G12 | **No sitemap.xml**, no canonical tags anywhere, `public/robots.txt` has no `Sitemap:` line. shadcn `navigation-menu`, `sheet`, `collapsible`, `breadcrumb`, `pagination`, `skeleton` components exist unused. | frontend `tests/e2e/golden-path.spec.ts`, `public/robots.txt`, `src/components/ui/*` |
| G13 | ea-hub is Filament 5; ea-store is Filament 3.3. Different form/table APIs. | `composer.json` in each |

---

## 1. Goal and why

Visitors reach the right kind of EA in one click (by platform, type or currency pair) through a real header menu and crawlable category pages, which raises conversion and organic traffic. The owner can sell Memberships and EA Bundles made of existing published EAs through the same bestforextool checkout, and publish a small blog plus Contact/About trust pages. Everything is fed from ea-hub, editable in the Top10EA backend, and must not break existing pages, the API, or the import.

## 2. User stories

- Visitor: I open "Forex EA > Meta Trader 5" and see only published MT5 EAs, so I do not have to filter by hand.
- Visitor (mobile, keyboard or screen-reader user): I can open every menu group and reach every item.
- Visitor: I open an EA Bundle and see exactly which EAs it includes, with links to their reviews, a Buy button and the risk warning next to it.
- Visitor with an old `/shop` bookmark: I land on All Tools (`/tools`) with my filters kept.
- Editor (ea-hub): I tick categories and pairs on an EA, or assign them to many EAs at once, so I do not edit EAs one by one.
- Editor (ea-store): I correct an EA's categories or text in the backend, and a later re-import from ea-hub does not undo my change.
- Admin (ea-hub): I create Memberships and Bundles from published EAs, order the EAs, set a checkout product ID and price, and publish them.
- Editor (ea-store): I write blog posts in three categories and publish them.

## 3. Phases, branches, order

| Phase | Scope | Branches (each touched repo) | Gate |
|---|---|---|---|
| P1 | Categories + pairs data model, ea-hub checkboxes + bulk action, sync with editor-field locks, API, header, `/tools` + `/shop` 301, filtered pages, sitemap, disclosure removal | `feature/2026-12-nav-categories-bundles` + `-backend`, `-ux`, `-frontend`, `-qa` | GATE 1 and GATE 2 approved 2026-12-01 (sync locks, bulk action, `/shop` -> `/tools` 301). GATE 3 before merge. |
| P2 | Memberships and EA Bundles | `feature/2026-12-p2-memberships-bundles` + agent branches | GATE 1 approved; additive, no GATE 2. GATE 3 before merge. |
| P3 | Blog, Contact, About | `feature/2026-12-p3-blog-pages` + agent branches | GATE 1 approved; GATE 3 before merge. |

Merge order inside each phase: ea-store -> ea-hub -> ea-store-frontend (see P1.11).
The uncommitted files on ea-store and ea-store-frontend `main` were committed by the user (GATE 2 decision 6); no stash is needed before agents start.

---

## 4. URL map (approved, Q1 and Q2)

| Menu item | URL | Phase | Source |
|---|---|---|---|
| Logo | `/` | P1 | existing |
| All Tools | `/tools` (new page). `/shop` and `/shop?...` return HTTP 301 to `/tools` with the query string preserved (e.g. `/shop?platform=MT5` -> `/tools?platform=MT5`). | P1 | new route; `/shop` becomes a server-side redirect |
| Currency Pairs > XAUUSD ... XAGUSD | `/pairs/xauusd`, `/pairs/btcusd`, `/pairs/eurusd`, `/pairs/gbpusd`, `/pairs/audcad`, `/pairs/xagusd` | P1 | `currency_pairs.slug` |
| Forex EA > Meta Trader 4 / 5 | `/forex-ea/mt4`, `/forex-ea/mt5` | P1 | `ea_categories.path` |
| Forex Indicator > MT4 / MT5 Indicator | `/forex-indicator/mt4`, `/forex-indicator/mt5` | P1 | `ea_categories.path` |
| Low Drawdown EA > Meta Trader 4 / 5 | `/low-drawdown-ea/mt4`, `/low-drawdown-ea/mt5` | P1 | `ea_categories.path` |
| Myfxbook EA | `/myfxbook-ea` | P1 | `ea_categories.path` |
| Live Signal EA | `/live-signal-ea` | P1 | `ea_categories.path` |
| Source Code | `/source-code` | P1 | `ea_categories.path` |
| Membership | `/memberships`, detail `/memberships/{slug}` | P2 | `bundles` (type membership) |
| EA Bundle | `/ea-bundles`, detail `/ea-bundles/{slug}` | P2 | `bundles` (type bundle) |
| Blog > Forex knowledge / EA settings / Backtest review | `/blog/forex-knowledge`, `/blog/ea-settings`, `/blog/backtest-review`; post `/blog/{category}/{post-slug}` | P3 | `blog_categories`, `posts` |
| Contact Us | `/contact-us` | P3 | static |
| About Us | `/about-us` | P3 | static |

Group parents (`/forex-ea`, `/forex-indicator`, `/low-drawdown-ea`, `/pairs`, `/blog`) are **not pages**: they return 404 and appear in breadcrumbs as plain text (Q2).
Reserved path segments (a category/pair/bundle/post slug or first path segment must not equal any of these; validated in both Filament panels): `shop, tools, cart, account, product, category, blog, setting-reviews, pairs, memberships, ea-bundles, contact-us, about-us, sitemap.xml, robots.txt, api, admin`.
Existing `/blog/$slug` (set reviews) and `/category/$slug` keep working unchanged (Q8).

---

# PHASE 1 - Categories, pairs, sync, API, header, filtered pages

## P1.1 Scope IN
- ea-store + ea-hub: seeded, editable taxonomy tables `ea_categories` (two levels: group -> item) and `currency_pairs`, with pivots to products / EAs.
- ea-hub: grouped category checkboxes and a pair checkbox list on the EA form; a bulk action "Assign categories and pairs"; CRUD resources for categories and pairs; publish payload carries the selections.
- ea-store: sync accepts the selections; **editor-field lock** mechanism for exactly six keys: `ea_categories`, `currency_pairs`, `short_description`, `extended.description_md`, `extended.images`, `thumbnail_url` (GATE 2); a Filament tab to edit categories/pairs; CRUD resources for categories and pairs (names, headings, intros, SEO); a taxonomy-only internal endpoint used by the ea-hub bulk action.
- ea-store public API: `GET /api/ea-categories`, `GET /api/currency-pairs`, new optional `GET /api/products` filters, sort and opt-in pagination, new fields on `ProductResource`.
- Frontend: new header (desktop dropdowns, mobile hamburger, keyboard, active state); new `/tools` page; `/shop` -> `/tools` HTTP 301 with query string; one listing template used by All Tools, the 9 category pages and the 6 pair pages (heading, intro, breadcrumbs, cards, loading/error/empty, pagination, SEO title/meta/canonical); `/sitemap.xml`; `Sitemap:` line in robots.txt.
- Frontend, site-wide: **remove the affiliate disclosure** ("We may earn a commission on purchases.") from every `BuyButton` variant and every page (Q4, CLAUDE.md trust rule as changed by the user). The risk warning stays visible near every Buy button (P1.8).
- Header items for P2/P3 (Membership, EA Bundle, Blog, Contact Us, About Us) are hidden until their phase ships.

## P1.2 Scope OUT
- Removing or migrating the legacy `categories` table, `/category/$slug`, `resolveCategories()` or the `market` derivation (kept for backwards compatibility).
- Auto-deriving categories from `platform`, signals, `myfxbook_link` or `drawdown`: all categories are manual tags (Q3, Q7).
- Group landing pages (`/forex-ea`, `/pairs`, `/blog`) and a header-wide search (Q2).
- Changing the publish workflow or adding an `is_active` toggle in ea-store: EAs are published from ea-hub (Q9).
- Adding rank/score to the card; `ProductCard` layout unchanged apart from nothing (Q10).
- `set_review_data`: not lockable, and its sync behaviour stays exactly as today (still nulled when ea-hub does not send it). Set-review locks and this nulling are follow-up FU-02 (GATE 2 decision 3).
- Locking products edited in ea-store before the P1 deploy (Option B). Option A accepted: no backfill, every existing product starts unlocked, and the first re-publish after deploy may still overwrite their `extended` content once (GATE 2 decision 2).
- Changing the `rel` attribute of outbound Buy links (stays as today, see P1.8 and open question N1).

## P1.3 Data model (P1)

### ea-store (owner: ea-store; ea-hub re-import rules in P1.4)
`ea_categories`
| column | type | notes |
|---|---|---|
| id | bigint PK | |
| parent_id | FK ea_categories nullable, nullOnDelete | null = top level |
| slug | string unique | global key used in payloads and API filters, e.g. `forex-ea-mt5` |
| path | string unique | URL path without leading slash, e.g. `forex-ea/mt5`, `myfxbook-ea` |
| name | string | menu label, e.g. `Meta Trader 5` |
| heading | string nullable | page H1; fallback `"{parent.name} - {name}"` or `name` |
| intro | text nullable | page intro; fallback neutral sentence (P1.7, Q17) |
| meta_title, meta_description | string / text nullable | |
| sort_order | unsigned smallint default 0 | |
| is_active | bool default true | inactive = no page, not in menu/API |
| timestamps | | |

Only rows without children are assignable to products ("leaf"). Groups are for menus and breadcrumbs.

`currency_pairs`: id, `symbol` string unique (`XAUUSD`), `slug` string unique (`xauusd`), heading, intro, meta_title, meta_description, sort_order, is_active, timestamps.

Pivots: `ea_category_product` (ea_category_id, product_id; composite PK; cascadeOnDelete both), `currency_pair_product` (currency_pair_id, product_id; same).

`products.locked_fields` JSON nullable, no backfill (null for every existing product after migrate). Allowed keys, exactly: `ea_categories`, `currency_pairs`, `short_description` (covers the `short_description` column and `extended.short_description`), `extended.description_md`, `extended.images`, `thumbnail_url`. `set_review_data` is not an allowed key.

### ea-hub (owner: ea-hub)
Same `ea_categories` and `currency_pairs` tables (columns: id, parent_id, slug, path, name, sort_order, is_active for categories; id, symbol, slug, sort_order, is_active for pairs; no SEO columns). Pivots `ea_ea_category` (ea_id, ea_category_id) and `currency_pair_ea` (currency_pair_id, ea_id). `eas.supported_pairs` and `eas.platform` stay untouched.

### Seed (both repos, idempotent: insert missing slugs, never rename or reactivate existing rows)
| slug | path | name | parent | sort |
|---|---|---|---|---|
| forex-ea | forex-ea | Forex EA | - | 10 |
| forex-ea-mt4 | forex-ea/mt4 | Meta Trader 4 | forex-ea | 11 |
| forex-ea-mt5 | forex-ea/mt5 | Meta Trader 5 | forex-ea | 12 |
| forex-indicator | forex-indicator | Forex Indicator | - | 20 |
| forex-indicator-mt4 | forex-indicator/mt4 | MT4 Indicator | forex-indicator | 21 |
| forex-indicator-mt5 | forex-indicator/mt5 | MT5 Indicator | forex-indicator | 22 |
| low-drawdown-ea | low-drawdown-ea | Low Drawdown EA | - | 30 |
| low-drawdown-ea-mt4 | low-drawdown-ea/mt4 | Meta Trader 4 | low-drawdown-ea | 31 |
| low-drawdown-ea-mt5 | low-drawdown-ea/mt5 | Meta Trader 5 | low-drawdown-ea | 32 |
| myfxbook-ea | myfxbook-ea | Myfxbook EA | - | 40 |
| live-signal-ea | live-signal-ea | Live Signal EA | - | 50 |
| source-code | source-code | Source Code | - | 60 |

Pairs (symbol / slug / sort): XAUUSD/xauusd/10, BTCUSD/btcusd/20, EURUSD/eurusd/30, GBPUSD/gbpusd/40, AUDCAD/audcad/50, XAGUSD/xagusd/60.
Seeding must run as part of `php artisan migrate` (data migration with insert-if-missing), so production needs no manual seeder step.

## P1.4 API and sync changes (all additive and optional; GATE 2 approved 2026-12-01)

### Internal: `POST /api/internal/products/sync` (ea-hub -> ea-store)
New optional keys:
- `ea_categories`: array of category slugs (e.g. `["forex-ea-mt5"]`).
- `currency_pairs`: array of pair slugs (e.g. `["xauusd"]`).

Rules:
1. Key absent -> store pivot untouched (old ea-hub versions keep working).
2. Key present (including `[]`) and the field is **not** in `locked_fields` -> pivot replaced with exactly that list.
3. Field in `locked_fields` -> pivot untouched; the response lists it under `skipped_locked`.
4. Unknown slug -> store creates the row with `is_active=false`, `parent_id=null`, `path=slug`, `name=Str::headline(slug)`, attaches it, and returns it under `created_inactive`. It is invisible publicly until an editor activates it. Group (non-leaf) slugs are rejected with 422.
5. Locks for existing editor fields (fixes G2): for each of the six lockable keys present in `locked_fields`, the sync never writes that field (for `extended.*` keys, the stored sub-key is kept and the rest of `extended` comes from ea-hub; for `short_description`, both the column and `extended.short_description` are kept) and the key is listed in `skipped_locked`. Independently of locks, `thumbnail_url` and `short_description` are only written when the key is present in the payload (today they are nulled). No other field gets the present-only rule in P1.
6. Never lockable, behaviour unchanged (ea-hub owns): `is_active`, prices, hue, checkout IDs, `name`, `version`, `platform`, `market`, legacy `categories`, meta title/description, features, vendor/myfxbook links, and `set_review_data` (FU-02).
7. Idempotent: posting the same payload twice yields the same DB state and pivot rows (no duplicates).

How a lock is set: saving the ea-store edit form (or the new taxonomy tab) adds a key to `locked_fields` only when that field's value actually differs from the stored value; opening and saving without edits sets no lock. Unlock: a "Release to ea-hub" header action (choose locked fields, confirm) removes the keys; the next import overwrites them. The edit page shows a "Locked: ..." indicator.
Pre-deploy edits (Option A): no migration or command marks existing products as locked.

### Internal: `POST /api/internal/products/{slug}/taxonomy` (new)
Body `{ "ea_categories": [...], "currency_pairs": [...] }` (both optional, same rules 1-4 and locks). 404 if the product does not exist. Used by the ea-hub bulk action so taxonomy reaches the store without re-entering prices.

### Public: `ProductResource` (list and detail) - new fields
- `ea_categories`: array of active category slugs, e.g. `["forex-ea-mt5"]`.
- `currency_pairs`: array of active pair slugs, e.g. `["xauusd"]`.
Existing fields unchanged. `locked_fields` is never public.

### Public: `GET /api/products` - new optional query params
| param | meaning |
|---|---|
| `ea_category` | category slug; only products attached to it |
| `currency_pair` | pair slug |
| `platform` | `MT4` or `MT5`; matches when `products.platform` contains it (same as today's client filter) |
| `q` | case-insensitive name contains |
| `sort` | `popular` (reviews desc, id asc; default), `price-asc`, `price-desc` (by `sale_price_cents`, then id) |
| `page`, `per_page` | **opt-in pagination**: only when at least one is present. `per_page` clamped 1..48, default 24. Response then adds Laravel `links` and `meta` (`current_page`, `last_page`, `per_page`, `total`). Without both params the response is exactly today's unpaginated `{ data: [...] }`. |
Always `is_active = true` only; inactive categories/pairs filter to an empty list.

### Public: new endpoints
- `GET /api/ea-categories` -> `{ data: [{ slug, path, name, parent_slug, heading, intro, meta_title, meta_description, sort_order, product_count }] }`, active only, ordered by sort_order; `product_count` = active products (leaf) or sum of children (group).
- `GET /api/currency-pairs` -> `{ data: [{ slug, symbol, heading, intro, meta_title, meta_description, sort_order, product_count }] }`, active only.

Contract-first: dev-backend writes `docs/work/2026-12-nav-categories-bundles/API_CONTRACT.md` with exact JSON examples before dev-frontend wires anything.

## P1.5 ea-hub UI
- EA form (`EaForm`), new section "Categories and pairs" placed after "EA details": one checkbox group per top-level category with children (heading = group name, options = children), one group "Other" for top-level leaves (Myfxbook EA, Live Signal EA, Source Code), and a "Currency pairs" checkbox list. Options come from the DB (active rows, sort_order), not code. All tags are manual (Q3, Q7).
- Bulk action on the EAs table: "Assign categories and pairs", visible to admin and editor (Q18), ea-hub only. Modal: category checkboxes, pair checkboxes, mode `Add` (default) or `Replace`, checkbox "Also update the live store copy" (default on). Store push uses the taxonomy endpoint per EA; EAs not in the store are counted as "not in store", locked ones as "kept by store editor". Result notification shows counts: updated / not in store / kept by editor / failed.
- New resources "EA Categories" and "Currency Pairs" (admin only create/edit/delete; delete blocked while attached to any EA).

## P1.6 ea-store UI (Filament 3)
- Product edit: new tab "Categories and pairs" (same grouping as ea-hub), lock indicator for the six lockable keys, "Release to ea-hub" action.
- New resources "EA Categories" and "Currency Pairs": edit name, heading, intro, SEO fields, sort order, active, parent (categories). Slug/path editable by admin only, with reserved-segment validation.
- No bulk action in ea-store (Q18).

## P1.7 Frontend UX (hand-off to uiux)
Header
- Exact top-level order and labels from the request. P1 shows: All Tools (`/tools`), Currency Pairs, Forex EA, Forex Indicator, Low Drawdown EA, Myfxbook EA, Live Signal EA, Source Code. Membership, EA Bundle, Blog, Contact Us, About Us are added in P2/P3.
- Top-level order and labels live in one frontend config. Dropdown children and single-category labels come from `/api/ea-categories` and `/api/currency-pairs` (so renames in ea-store show without a code change). If that fetch fails, the header uses fallback labels/paths stored in the same config (the seed values). An inactive or missing item is hidden.
- Desktop: dropdowns open on click/Enter/Space and on hover; Esc closes and returns focus to the trigger; `aria-expanded` on triggers; every child is an `<a href>` to its real URL. Mobile: hamburger button (`aria-label="Open menu"`) opens a panel with expandable groups; focus is trapped while open; Esc closes. The breakpoint between the two layouts is the uiux decision, under the rule that no width from 320px up overflows horizontally.
- Active state: the link for the current URL has `aria-current="page"` and the highlight style; its parent trigger is highlighted too.
- Logo links to `/`. Account and Cart icons stay. The dead "Guides"/"Reviews" spans and the "Get started" button are removed; "Setting Reviews" leaves the header and stays in the footer (Q11).

All Tools and the `/shop` redirect
- `/tools` is a new route using the listing template. The old `/shop` route is replaced by a server-side HTTP 301 to `/tools`, keeping the full query string unchanged (`/shop?q=gold&platform=MT5&page=2` -> `/tools?q=gold&platform=MT5&page=2`). It must be a real 301 response from the SSR server (not a client-side navigation), so crawlers and `curl -I` see it.
- Every internal link to `/shop` in the frontend (header, footer, homepage CTAs, empty states, breadcrumbs, tests) is changed to `/tools`; no internal `href="/shop"` remains in the built site.

Listing template (All Tools, categories, pairs)
- H1 heading, intro paragraph, breadcrumbs (`Home > {Group as text} > {Name}`; `Home > All Tools`), card grid using existing `ProductCard` unchanged, pagination (`?page=N`, 24 per page, prev/next + page numbers, links are real `<a href>`).
- One risk warning line directly above the card grid (see P1.8); no disclosure line.
- Fallback intro when `intro` is null: "Browse the published {heading} reviewed on Top10EA." (no claims; Q17).
- States: loading = skeleton cards (route pending component); error = message + "Try again" button (reuse the existing shop error pattern); empty = "No EAs here yet" + link to All Tools (`/tools`); 404 = unknown or inactive category/pair, or `page` beyond `last_page`.
- All Tools keeps search, platform and sort, and replaces the legacy "All categories" select with category and pair selects (new taxonomy). These are query-string filters on `/tools`. Filtering, sorting and pagination happen server-side.

SEO
- `<title>`: `{meta_title ?? heading} - Top10EA` (match the existing separator used in other routes). Meta description: `meta_description ?? intro` (max 160 chars). Canonical: absolute `https://top10ea.com{path}` (Q12); page 1 without `?page`, page N>1 with `?page=N`; `/tools` with any filter or sort param canonicalises to `https://top10ea.com/tools`. Empty listing pages get `<meta name="robots" content="noindex">`.
- `/sitemap.xml` (server route): `/`, `/tools`, every active category leaf and pair page with `product_count >= 1`, every active `/product/{slug}`, every published `/setting-reviews/{slug}`. `/shop` is never listed. Inactive/unpublished items never listed. `robots.txt` gets `Sitemap: https://top10ea.com/sitemap.xml`.

## P1.8 Trust and compliance (P1)
- **Affiliate disclosure removed site-wide** (user decision Q4 and GATE 2 decision 5; CLAUDE.md trust rule changed by the user to "remove the disclosure and keep risk warning visible near any buy button"). The text "We may earn a commission on purchases." (and any other "We may earn a commission" wording) is removed from the `primary`, `sticky` and `compact` `BuyButton` variants and from every page and component. `docs/DESIGN_SYSTEM.md` (frontend) is updated to match.
- **Risk warning near every Buy button.** Wording: the existing footer risk warning sentence, reused verbatim from one shared constant/component (no new legal wording invented; open question N2). Placement rule, testable:
  - `primary` and `sticky` `BuyButton` variants render the risk warning text inside the same component block, directly below the button, where the disclosure line was.
  - Card grids with `compact` Buy buttons (`/tools`, category pages, pair pages, homepage card sections, P2 bundle "What's included" grids) render the risk warning line once, directly above the grid, inside the same section element as the cards.
  - The footer risk warning stays.
  - Every risk warning instance carries `data-testid="risk-warning"` so qa can assert it.
- **`rel` on outbound Buy links is unchanged** (today `rel="sponsored"`). It is a machine-readable link attribute for search engines, not a visible disclosure, so it does not conflict with Q4. Default: keep as is. Changing it (remove, or `sponsored nofollow`) is open question N1.
- No urgency, scarcity or profit wording in headings, intros or fallbacks.
- Privacy/tracking: no new trackers or cookies. Card Buy clicks keep the existing `listing_card` click tracking.

## P1.9 Acceptance criteria (Phase 1)

Golden path (user's words, verbatim, split into checkable steps):
> "create "QA Test EA 001" in ea-hub, tick Forex EA MT5 + XAUUSD, follow it to the Top10EA backend, publish it, and prove it appears on /forex-ea/mt5 and /pairs/xauusd and NOT on /forex-ea/mt4. Then untick, re-import, and check the editor's changes are preserved. Also test the header with keyboard and at 375px."

- **P1-AC1 (golden path, appear).** Given a fresh EA "QA Test EA 001" created in ea-hub with Forex EA > Meta Trader 5 and XAUUSD ticked and a checkout product ID set, When an admin publishes it from ea-hub with "List as active" on (Q9), Then in the ea-store admin the product shows those two selections on its "Categories and pairs" tab, `GET /api/products?ea_category=forex-ea-mt5` and `?currency_pair=xauusd` include its slug, and the pages `/forex-ea/mt5` and `/pairs/xauusd` render its card, and `/forex-ea/mt4` and `GET /api/products?ea_category=forex-ea-mt4` do not include it. Evidence: screenshots + curl output.
- **P1-AC2 (golden path, editor preserved).** Given P1-AC1, When an editor in ea-store adds "Forex EA > Meta Trader 4" and changes the short description to "QA EDITOR TEXT" and saves, and then in ea-hub XAUUSD and MT5 are unticked and the EA is re-published, Then `GET /api/products/{slug}` still returns `ea_categories` = `["forex-ea-mt4","forex-ea-mt5"]`, `currency_pairs` = `[]` (pairs were not edited in ea-store, so not locked, so ea-hub wins; corrected 2026-12-01, user OQ-4), `short_description` = "QA EDITOR TEXT", the sync response lists `ea_categories` and `short_description` under `skipped_locked` only if present in the payload, and the ea-store edit page shows `ea_categories` and `short_description` as locked (and not `currency_pairs`). Evidence: curl output before/after + screenshot.
- **P1-AC3 (no lock -> hub wins).** Given a published EA whose categories were never edited in ea-store, When MT5 is unticked in ea-hub and the EA is re-published, Then it disappears from `/forex-ea/mt5` and from `GET /api/products?ea_category=forex-ea-mt5`. Evidence: curl + screenshot.
- **P1-AC4 (release lock).** Given a locked `ea_categories` field, When the editor clicks "Release to ea-hub" and ea-hub re-publishes, Then the store categories equal the ea-hub selection. Evidence: feature test name + output.
- **P1-AC5 (header keyboard).** Given any page at 1440px, When the user tabs through the header using only the keyboard, Then every top-level item and every dropdown child is reachable, Enter/Space opens a dropdown, Esc closes it and focus returns to its trigger, focus is always visible, and Enter on a child navigates to its URL. Evidence: Playwright keyboard test + screenshot of a visible focus ring.
- **P1-AC6 (header 375px).** Given a 375px wide viewport, When the user opens the hamburger and expands "Currency Pairs" and taps "XAUUSD", Then `/pairs/xauusd` loads, the menu closes, and at no time is `document.documentElement.scrollWidth > clientWidth`. Same overflow check passes at 320, 768, 1024, 1280 and 1440px. Evidence: Playwright output + screenshots at 375 and 1440.
- **P1-AC7 (header labels and URLs).** Given P1 is deployed, When the header renders, Then top-level labels appear in this order: All Tools, Currency Pairs, Forex EA, Forex Indicator, Low Drawdown EA, Myfxbook EA, Live Signal EA, Source Code; All Tools has `href="/tools"`; dropdown children are exactly the request's labels in the request's order; every item is an `<a href>` whose href is the URL in section 4 (no `?` in any dropdown href, no `href="/shop"` anywhere in the header); the logo href is `/`. Evidence: Playwright assertions.
- **P1-AC8 (active state).** Given the user is on `/forex-ea/mt5`, Then the "Meta Trader 5" link under Forex EA has `aria-current="page"` and the "Forex EA" trigger has the active style; no other item has `aria-current`. Evidence: Playwright.
- **P1-AC9 (accessibility).** Given the header open and closed at 375px and 1440px, When axe runs, Then it reports 0 serious or critical violations, and all header targets are at least 24x24 CSS px. Evidence: axe output.
- **P1-AC10 (ea-hub form).** Given the ea-hub EA create/edit form, When it loads, Then it shows the groups Forex EA (Meta Trader 4, Meta Trader 5), Forex Indicator (MT4 Indicator, MT5 Indicator), Low Drawdown EA (Meta Trader 4, Meta Trader 5), Other (Myfxbook EA, Live Signal EA, Source Code) and a Currency pairs list (XAUUSD, BTCUSD, EURUSD, GBPUSD, AUDCAD, XAGUSD), multiple selections save and reload correctly. Evidence: `php artisan test` feature test + screenshot.
- **P1-AC11 (data, not code).** Given an admin renames "Source Code" to "Source Code EA" in ea-store and adds a pair "USDJPY" in ea-hub and ea-store, When no code is deployed, Then the header shows the new label, ea-hub shows the USDJPY checkbox, and `/pairs/usdjpy` renders (empty state until an EA is tagged). Evidence: screenshots.
- **P1-AC12 (seed).** Given an empty database, When `php artisan migrate` runs (twice), Then exactly the 12 categories and 6 pairs of P1.3 exist once each in both repos; a renamed row is not renamed back by a later migrate. Evidence: test output.
- **P1-AC13 (bulk action).** Given 3 existing EAs in ea-hub, 2 of them in the store and 1 of those with locked categories in the store, When an editor runs "Assign categories and pairs" with Source Code + EURUSD in Add mode and "Also update the live store copy" on, Then all 3 EAs have the selections in ea-hub, the unlocked store product has them in the API, the locked one is unchanged in the store, and the notification reads 1 updated / 1 not in store / 1 kept by editor / 0 failed. Evidence: feature test (Http::fake) + manual screenshot.
- **P1-AC14 (existing EAs unharmed).** Given EAs published before P1 with no categories, When P1 is deployed and `php artisan migrate` has run, Then they still appear on `/tools`, their `/product/{slug}` pages return 200 with unchanged content (except the removed disclosure line and the added risk warning per P1-AC27), legacy `categories` values are unchanged, `/category/{slug}` still works, they appear on no new category/pair page, and `products.locked_fields` is null for every existing product (Option A, no backfill). Evidence: curl comparison before/after deploy + SQL query output.
- **P1-AC15 (backwards-compatible sync).** Given a sync payload without `ea_categories`/`currency_pairs` (today's ea-hub shape), When posted to the store, Then it returns 2xx and existing pivots are untouched. Given a payload without `thumbnail_url`/`short_description`, Then the stored values are untouched. Given a product with `extended.description_md` and `extended.images` in `locked_fields`, Then a sync keeps both stored sub-keys, replaces the other `extended` sub-keys, and the response `skipped_locked` lists both keys. Given any sync, `set_review_data` behaves exactly as before P1 (FU-02). Evidence: ea-store feature tests.
- **P1-AC16 (idempotent).** Given the same sync payload posted twice, Then the products row, pivot rows and `locked_fields` are identical after both calls. Evidence: feature test.
- **P1-AC17 (API compatibility).** Given `GET /api/products` with no params, Then the response shape is `{ data: [...] }` with all active products and every pre-existing field still present; with `?page=1&per_page=2` it has at most 2 items and `meta.current_page`, `meta.last_page`, `meta.total`; `per_page=1000` returns at most 48. Evidence: curl output + feature tests.
- **P1-AC18 (unpublished never shown).** Given a product with `is_active=false` tagged forex-ea-mt5 and xauusd, Then it is absent from `/api/products` (any filter), `/api/ea-categories` counts, `/forex-ea/mt5`, `/pairs/xauusd`, `/tools`, `/sitemap.xml`, and `/product/{slug}` returns 404. Evidence: curl + screenshots.
- **P1-AC19 (listing page content).** Given `/forex-ea/mt5` with 25+ published tagged EAs, Then the page has one H1, an intro, breadcrumbs `Home > Forex EA > Meta Trader 5` (Home linked), 24 cards on page 1 using `ProductCard`, pagination with a working link to page 2, and page 2 shows the remaining cards. Evidence: screenshot + Playwright.
- **P1-AC20 (states).** Given a category with no published EAs, Then the page shows "No EAs here yet" with a link to `/tools` and has `noindex`; given the API is down, Then an error message with a "Try again" button shows (no blank page); given a slow API, Then skeleton cards show; given `/forex-ea/mt9` or `/pairs/abc` or `?page=999`, Then the 404 page renders with HTTP 404; given `/forex-ea` or `/pairs`, Then HTTP 404. Evidence: screenshots + curl status codes.
- **P1-AC21 (SEO).** Given `/pairs/xauusd` and `/pairs/xauusd?page=2`, Then each has a unique `<title>`, a meta description, and canonical `https://top10ea.com/pairs/xauusd` and `https://top10ea.com/pairs/xauusd?page=2` respectively; `/tools?platform=MT5` canonicalises to `https://top10ea.com/tools`. Evidence: curl of SSR HTML.
- **P1-AC22 (sitemap).** Given P1 data, When `GET /sitemap.xml`, Then it returns 200 `application/xml`, valid XML, includes `/tools`, `/forex-ea/mt5` and `/pairs/xauusd` (non-empty), does not include `/shop`, excludes empty category pages and inactive products, and `robots.txt` contains the Sitemap line. Evidence: curl output + XML validation.
- **P1-AC23 (All Tools).** Given `/tools`, Then search, platform, category, pair and sort controls filter server-side, the result count matches the API `meta.total`, and the page has a heading, intro, breadcrumbs `Home > All Tools`, the risk warning line above the grid, and pagination. Evidence: Playwright.
- **P1-AC24 (reserved slugs).** Given the ea-store or ea-hub category/pair form, When a slug or first path segment equals a reserved segment (section 4, including `tools` and `shop`), Then validation fails with a message. Evidence: feature test.
- **P1-AC25 (regression + DoD).** `php artisan test` and `pint --test` green in ea-hub and ea-store; `npm run typecheck`, `npm run lint`, `npm run build` and the existing Playwright suite green (tests that used `/shop` updated to `/tools`); homepage, `/tools`, `/product/{slug}`, `/setting-reviews`, `/blog/{set-review-slug}`, `/category/{slug}`, `/cart`, `/account` return 200; homepage survives 20 reloads with zero console/network errors; no "ForexEA360" string in the diff. Evidence: pasted outputs.
- **P1-AC26 (/shop 301).** Given P1 deployed, When `curl -sI /shop` and `curl -sI "/shop?platform=MT5"` are run against the SSR server, Then each returns HTTP `301` with `Location` `/tools` and `/tools?platform=MT5` respectively (same query string, same order, absolute or root-relative), and following the redirect returns 200. The built site contains no internal `href="/shop"` (grep of the build output and of SSR HTML for `/`, `/tools`, `/forex-ea/mt5`, `/product/{slug}`). Evidence: curl output + grep output.
- **P1-AC27 (disclosure removed, risk warning near every Buy button).** Given P1 built and deployed, Then (a) `grep -ri "We may earn a commission"` over the frontend build output and `src/` returns no matches, and the SSR HTML of `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd` and one `/product/{slug}` does not contain "We may earn a commission"; (b) on those pages at 375px and 1440px, every visible Buy button has a `[data-testid="risk-warning"]` element that is visible in the same component block (primary/sticky) or in the same section directly above the card grid (compact), and the footer risk warning is still present; (c) outbound Buy links keep their current `rel` value. Evidence: grep output + Playwright assertions + screenshots at 375 and 1440.

## P1.10 Risks and edge cases
- R1 (major, GATE 2 approved): the lock mechanism changes sync behaviour on live data. After deploy a re-publish no longer nulls thumbnails or short descriptions on any product, and no longer overwrites locked fields. Option A: products edited in ea-store before deploy start unlocked, so their first re-publish after deploy still overwrites `extended.description_md` / `extended.images` once. Editors should re-save such products (with a real change) after deploy, before the next ea-hub publish.
- R2: `locked_fields` set by an accidental save without a value change would freeze a field; the lock is set only on a real value change.
- R3: header with 13 top-level items will not fit one row at common laptop widths; uiux must design it (two rows or earlier hamburger). AC6 guards overflow.
- R4: top-level dynamic routes (`/$path`, `/$group/$item`) could shadow static routes; static routes win in TanStack Router, and reserved segments are validated. dev-frontend must add a regression test that `/tools`, `/cart`, `/account` resolve and `/shop` returns 301.
- R5: ea-hub and ea-store taxonomies can drift (different rows). Mitigation: same seed, slug is the join key, unknown slugs become inactive rows in the store and are reported in the sync response.
- R6: All Tools moves from client to server filtering; the default sort must match today's "Most popular".
- R7: `/shop` -> `/tools` 301 is permanent for browsers and crawlers (cached). External links, bookmarks and Google results for `/shop` keep working through the redirect; rolling it back later cannot un-cache browsers that saw the 301.
- R8: the bulk action can touch many rows; it runs per EA, reports failures, and never deletes EAs.
- R9 (trust): removing the affiliate disclosure is the user's explicit decision (Q4, CLAUDE.md updated by the user). The legal/advertising-disclosure risk was raised at GATE 1 and accepted by the user. `docs/WORKFLOW.md` section 8 (DoD, line 109) still says "Affiliate disclosure and risk warning present"; it needs a human edit (open question N3). Until then, this spec's section 11 overrides it for this feature.
- R10: `set_review_data` is still nulled on every product re-publish (GATE 2 decision 3, FU-02). Editors' set-review text edits in ea-store remain unprotected until FU-02.

## P1.11 Rollout and rollback
- Rollout: merge ea-store (additive migrations, endpoints) -> run `php artisan migrate` -> merge ea-hub (migrations, form, payload) -> merge frontend. Each step works with the previous versions of the others (absent keys are ignored/untouched; new API fields are optional). After the ea-store deploy, editors re-save products they edited before deploy (R1).
- Rollback: revert frontend first (old header, `/shop` page and the old BuyButton with disclosure come back; they work against the new API because the unpaginated shape is unchanged; browsers that cached the 301 keep going to `/tools`, which would then 404, so rollback of the frontend should keep a `/tools` -> `/shop` route or redirect: dev-frontend documents this in its handoff). Then revert ea-hub. ea-store migrations have `down()` dropping the new tables, pivots and `locked_fields`; before rolling back ea-store, export the pivot tables and `locked_fields` (`mysqldump` of those tables) because rollback loses taxonomy assignments and locks, and sync reverts to overwrite-all. Legacy categories are never touched.

---

# PHASE 2 - Memberships and EA Bundles

## P2.1 Scope IN
- ea-hub: one table holding both kinds (`type` = `membership` | `bundle`), two Filament resources "Memberships" and "EA Bundles" scoped by type, EA attachment (published EAs only, Q6) with search and drag reorder, publish/unpublish actions (admin only), image upload, own checkout product ID (+ optional variation ID) and one optional USD price (Q5).
- ea-store: matching table, sync endpoint (idempotent, lock rules from P1), Filament resource to edit text/image/SEO with locks, public list/detail endpoints (published only, alphabetical) with `buy_url` from `CheckoutUrlBuilder`.
- Frontend: `/memberships`, `/memberships/{slug}`, `/ea-bundles`, `/ea-bundles/{slug}`, header items "Membership" and "EA Bundle", sitemap entries. No disclosure text; risk warning near every Buy button (P1.8 rule).

## P2.2 Scope OUT
- Prices invented by anyone; sale/old price (single price only, Q5); currencies other than USD; billing period or duration text (Q14); recurring billing logic; licence delivery; Stripe; discounts/countdowns.
- Buy-click tracking for bundles/memberships (Q15: no). The existing `buy-click` endpoint stays product-only.
- Manual sort order for list pages (Q16: alphabetical).
- Propagating ea-hub soft deletes to the store (admin unpublishes first).

## P2.3 Data model
ea-hub `bundles`: id, `type` enum(membership, bundle), name, slug unique (editable, reserved-segment validation), short_description text nullable, long_description longtext nullable (markdown), status enum(draft, published) default draft, meta_title, meta_description, price_cents unsigned int **nullable** (USD, optional, never defaulted; open question N4), checkout_product_id string nullable (digits 1-20), checkout_variation_id string nullable, timestamps, softDeletes. Image: Spatie media collection `image` (single). Pivot `bundle_ea` (bundle_id, ea_id, position unsigned smallint; unique bundle_id+ea_id).
Attachable EA (Q6): an EA whose `ProductPage.status` is `published` (the only "published" marker in ea-hub, set by `SyncProductToStore`). Validation is server-side on save, not only in the select options. An EA that is later unpublished stays in the pivot but is hidden on the site by the store's active-only filter (P2-AC6). See open question N5 (EAs published via the `ViewEa` path do not get this status today).
ea-store `bundles`: id, `hub_id` unsigned bigint unique (upsert key; survives slug changes), type, name, slug unique, short_description, long_description, image_url nullable, is_published bool, meta_title, meta_description, price_cents nullable, checkout_product_id, checkout_variation_id, locked_fields JSON nullable, timestamps. Pivot `bundle_product` (bundle_id, product_id, position).
Hub-owned (never locked): type, name, slug, is_published, price_cents, checkout IDs, items. Editor-lockable in the store: short_description, long_description, image_url, meta_title, meta_description.

## P2.4 API
- `POST /api/internal/bundles/sync` (bearer, same middleware): `{ hub_id, type, name, slug, short_description?, long_description?, image_url?, is_published, meta_title?, meta_description?, price_cents?, checkout_product_id?, checkout_variation_id?, items: [{ ea_slug, position }] }`. Upsert by `hub_id`. Items map `ea_slug` -> `products.slug`; unknown slugs are skipped and returned in `skipped_items`. Optional keys absent -> stored value untouched. Locks as P1.4 rule 5.
- `GET /api/memberships`, `GET /api/bundles`: `{ data: [{ slug, type, name, short_description, image_url, price, buy_url, item_count }] }`, published only, ordered by name ascending (Q16). `price` = `price_cents/100` or `null`. No billing period field.
- `GET /api/memberships/{slug}`, `GET /api/bundles/{slug}`: list fields + `long_description`, `meta_title`, `meta_description`, `items: [{ position, product: { slug, name, platform, thumbnail_url, rating } }]` including **only active products**, in position order. 404 when unpublished, unknown, or the wrong type.
- `buy_url` = `CheckoutUrlBuilder::build(checkout_product_id, checkout_variation_id, slug, 'membership_page' | 'bundle_page')`; null when no ID; raw IDs never public.

## P2.5 UX (uiux)
- List pages: H1, intro, breadcrumbs, card grid (new `OfferCard`: image, name, short description, price only when not null, "View details"), loading/error/empty ("No memberships yet" / "No bundles yet"), pagination not required unless more than 24 items. `OfferCard` has no Buy button.
- Detail: image, name, price (if set; no billing period), long description (markdown), "What's included" list of EA cards/links to `/product/{slug}`, primary `BuyButton` with `buy_url` ("Not available yet" state when null). The primary `BuyButton` carries the risk warning (P1.8); it must be visible within the same viewport block as the Buy button at 375px and 1440px. No affiliate disclosure text.
- SEO: title/meta/canonical as P1; sitemap includes published memberships/bundles.

## P2.6 Trust and compliance
- Risk warning stays next to every Buy button (P1.8 placement rule, `data-testid="risk-warning"`).
- No affiliate disclosure text on any membership/bundle page or component (Q4, site-wide removal).
- No "save X%", no strike-through prices (only one price exists), no countdowns or stock counters.
- No new tracking on bundle/membership Buy buttons (Q15).

## P2.7 Acceptance criteria (Phase 2)
- **P2-AC1.** Given ea-hub, When an admin opens Memberships and EA Bundles, Then each resource lists only its own type and the form has name, slug, short and long description, image, status (draft/published), meta title, meta description, price in USD (optional, empty by default), checkout product ID, variation ID, and an EA multi-select with search whose options are only published EAs (Q6). Evidence: test + screenshot.
- **P2-AC2.** Given a bundle with EAs A, B, C, When the admin drags C to first and saves, Then the order is C, A, B in ea-hub, in the sync payload and in `GET /api/bundles/{slug}` `items`. Evidence: test + curl.
- **P2-AC3.** Given a published bundle synced twice with the same payload, Then the store has one row and identical pivot rows. Given its slug is changed in ea-hub and re-synced, Then the same store row (same `hub_id`) has the new slug. Evidence: feature tests.
- **P2-AC4.** Given an editor changed the long description in ea-store, When ea-hub re-syncs, Then the editor's text is kept and the field shows as locked. Evidence: test + screenshot.
- **P2-AC5.** Given a draft bundle and a published one, Then only the published one appears in `/api/bundles`, `/ea-bundles`, the sitemap; the draft's detail URL returns 404 in API and frontend. Same for memberships. Evidence: curl.
- **P2-AC6.** Given a bundle including an EA whose product is inactive, Then that EA is absent from the detail `items` and from the page. Evidence: curl + screenshot.
- **P2-AC7.** Given a bundle with checkout product ID 1261 (test value), Then `buy_url` starts with the configured checkout base and contains `add-to-cart=1261` and `utm_medium=bundle_page`; the raw ID field is not in the JSON; with no ID, `buy_url` is null and the page shows "Not available yet". Evidence: curl + screenshot.
- **P2-AC8.** Given price empty in ea-hub, Then `price` is null in the API and no price is rendered; given 4900, Then "$49.00" renders with no billing period text. Evidence: curl + screenshot.
- **P2-AC9.** Given `/ea-bundles/{slug}` and `/memberships/{slug}` at 375px and 1440px, Then the Buy button and a visible `[data-testid="risk-warning"]` are shown together without scrolling between them, each included EA links to `/product/{slug}`, and the page HTML contains no "We may earn a commission" text. Evidence: screenshots + Playwright assertion.
- **P2-AC10.** Given P2 deployed, Then the header shows Membership -> `/memberships` and EA Bundle -> `/ea-bundles` in the request's position, keyboard and 375px checks of P1-AC5/6 still pass. Evidence: Playwright.
- **P2-AC11.** Regression as P1-AC25, plus P1 golden path, P1-AC26 and P1-AC27 re-run pass.
- **P2-AC12 (published EAs only).** Given an EA whose ProductPage status is not `published`, Then it is not offered in the bundle/membership EA select, and a save request that attaches it anyway is rejected with a validation error. Evidence: feature test.
- **P2-AC13 (alphabetical).** Given published bundles named "Zeta", "Alpha", "Mid", Then `GET /api/bundles` and `/ea-bundles` list them as Alpha, Mid, Zeta. Same for memberships. Evidence: curl + feature test.

## P2.8 Risks
- Images from ea-hub are hub URLs; `ProductResource::absUrl` rewrites hosts to the store host, which breaks hub-hosted images. The bundle resource must return `image_url` reachable from the browser (AC: image request returns 200). dev-backend decides copy-to-store vs absolute URL, documented in API_CONTRACT.
- Q6 definition of "published" (N5): if most EAs were published through the `ViewEa` path, few EAs will be attachable until their ProductPage is published.

## P2.9 Rollout / rollback
Additive tables and endpoints. Rollout ea-store -> ea-hub -> frontend. Rollback frontend first; store `down()` drops `bundles`/`bundle_product` (export first). No change to existing products.

---

# PHASE 3 - Blog, Contact Us, About Us

## P3.1 Scope IN
- ea-store (Q8: minimal blog in ea-store): `blog_categories` (seeded: `forex-knowledge` "Forex knowledge", `ea-settings` "EA settings", `backtest-review` "Backtest review"; columns slug, name, intro, meta_title, meta_description, sort_order) and `posts` (title, slug unique, blog_category_id FK, excerpt nullable, body longtext markdown, image path nullable, meta_title, meta_description, is_published bool default false, published_at datetime nullable, timestamps). Filament resource "Blog posts" (markdown editor with image attachments like products), and "Blog categories" (edit only).
- ea-store API: `GET /api/blog-categories`, `GET /api/posts?category={slug}&page=&per_page=` (always paginated, published only, newest `published_at` first), `GET /api/posts/{slug}` (published only, else 404).
- Frontend: `/blog/forex-knowledge`, `/blog/ea-settings`, `/blog/backtest-review` (listing: H1, intro, breadcrumbs, post cards, pagination, loading/error/empty "No posts here yet"), post page `/blog/{category}/{slug}` (title, image, date, body, breadcrumbs), header "Blog" dropdown, "Contact Us" and "About Us" items, sitemap entries.
- `/contact-us` and `/about-us`: static pages whose content lives in `ea-store-frontend/src/content/contact-us.md` and `about-us.md` (markdown, rendered with the existing react-markdown). Contact shows contact details only, no form (Q13). Real contact details and About text: open question N6.

## P3.2 Scope OUT
- Contact form of any kind (Q13 = details only; P3-06 cancelled). Comments, authors, tags, RSS, search, blog index page `/blog` (Q2, Q8).
- Managing blog in ea-hub. Moving set reviews into the blog or listing them under "EA settings" (Q8). Set reviews stay at `/blog/{slug}` and `/setting-reviews/{slug}`.

## P3.3 Acceptance criteria (Phase 3)
- **P3-AC1.** Given ea-store Filament, When an editor creates a post with title, slug, category, body, image, SEO fields and publishes it, Then `GET /api/posts/{slug}` returns it and `/blog/{category}/{slug}` renders title, image, date, markdown body and breadcrumbs `Home > Blog > {Category}`. Evidence: screenshot + curl.
- **P3-AC2.** Given an unpublished post, Then it is absent from `/api/posts`, category pages and the sitemap, and its URL returns 404. Evidence: curl.
- **P3-AC3.** Given each of the three category URLs, Then each lists only its own published posts with pagination (12 per page), and shows "No posts here yet" when empty. Evidence: screenshots.
- **P3-AC4.** Given a post requested under the wrong category (`/blog/ea-settings/{forex-knowledge-post}`), Then the response is 404 (or a 301 to the right category, dev choice, stated in contract). Evidence: curl.
- **P3-AC5.** Given existing set-review URLs `/blog/{set-review-slug}`, Then they still return 200 with the set review (no regression). Evidence: curl.
- **P3-AC6.** Given `/contact-us` and `/about-us`, Then each has an H1, its markdown content, title/meta/canonical, is in the sitemap, and editing the markdown file changes the page after `npm run build`. `/contact-us` contains no `<form>` element. No secrets or API keys appear in the frontend bundle. Evidence: screenshot + grep of the build output.
- **P3-AC7.** Given P3 deployed, Then the full header matches the request's 13 items in order, with Blog children Forex knowledge, EA settings, Backtest review, and P1-AC5/6/9 still pass. Evidence: Playwright + axe.
- **P3-AC8.** Regression as P1-AC25, plus P1-AC26 and P1-AC27 re-run pass.
- **P3-AC9.** Withdrawn (Q13 = contact details only, no form). Number kept so other references stay stable.

## P3.4 Trust and compliance
- Blog posts and pages: no guaranteed-profit or urgency wording (editor responsibility; reviewer checks seeded/placeholder text). Risk warning remains in the footer site-wide. No affiliate disclosure text (Q4).
- Placeholder text on Contact/About must be replaced with the user's real content (N6) before the phase is merged to `main` (GATE 3 check).

## P3.5 Risks
- `/blog/$slug` (set reviews) and new `/blog/{category}` share a prefix. The three category routes are static files, so they win over `/blog/$slug`; a set review whose slug equals a category slug would be shadowed (check existing slugs before merge).
- Adding a fourth blog category needs a route file (static routes). Accepted for P3.

## P3.6 Rollout / rollback
Additive. ea-store first, then frontend. Rollback frontend first, then ea-store `down()` (export posts first).

---

## 11. Cross-phase definition of done
WORKFLOW section 8 applies per phase, with one override decided by the user (Q4, GATE 2 decision 5, CLAUDE.md trust rule): the DoD item "Affiliate disclosure and risk warning present" is replaced, for this feature, by "No affiliate disclosure text anywhere in the built site; risk warning visible near every Buy button (P1-AC27)". `docs/WORKFLOW.md` still has the old wording and needs a human edit (N3).

## 12. Follow-ups (not in this feature)
- FU-01 / DOC-01: `ea-hub/docs/api-contract.md` is stale (says products are paginated, titled "ForexEA360", ForexEA360 production URL). Rewrite after P1.
- FU-02: apply the lock mechanism to set reviews (`SetReviewSyncController` overwrites everything, `is_published` defaults to false on every sync) **and** stop the product sync nulling `products.set_review_data` (kept out of P1 by GATE 2 decision 3).
- FU-03: `ViewProductPage` "Unpublish" only changes the local status (code comment says so); store copy stays live.
- FU-04: `drawdown` is always sent as 0 from ea-hub.
- FU-05: `docs/BACKLOG.md` to be updated with these tickets (pm scope for this step was limited to the work folder).
- FU-06: `docs/WORKFLOW.md` DoD line about affiliate disclosure must be updated by a human (N3).
- FU-07: `ViewEa` "Publish Product Page" path does not set `ProductPage.status = published` (only the queued job does), which affects Q6 attachability (N5).

---

## 13. User answers (GATE 1, 2026-12-01)
Answers as recorded in `STATUS.md`. Note: `STATUS.md` numbers the last answers differently (its 15 = "Alphabetical", 16 = intro, 17 = bulk action, 18 = stash); they are mapped below to this spec's question numbers. Q15 has no explicit line in `STATUS.md`; the answer below comes from the orchestrator's brief and equals the proposed default.

1. **URL slugs.** ANSWERED: defaults approved (section 4).
2. **All Tools URL, group pages.** ANSWERED: new `/tools` page, `/shop` 301 to `/tools` (query string preserved; also approved at GATE 2 decision 4). Group parents are not pages (404).
3. **Myfxbook EA / Live Signal EA.** ANSWERED: manual tags.
4. **Affiliate disclosure.** ANSWERED: remove the affiliate disclosure site-wide. CLAUDE.md trust rule updated by the user (GATE 2 decision 5): risk warning stays visible near every Buy button. Applied in P1.8, P2.5, P2.6, section 11.
5. **Bundle/membership prices and checkout IDs.** ANSWERED: own WooCommerce product ID per bundle/membership, single price in USD.
6. **Which EAs can be attached.** ANSWERED: published EAs only (definition in P2.3, N5).
7. **Low Drawdown EA.** ANSWERED: manual tag.
8. **Blog scope.** ANSWERED: minimal blog in ea-store; set reviews stay at `/blog/{slug}`; no `/blog` index; "EA settings" lists posts only.
9. **Publish in the Top10EA backend.** ANSWERED: publish from ea-hub (no ea-store Live toggle).
10. **Card rank/score.** ANSWERED: card unchanged.
11. **Current header items.** ANSWERED: remove Setting Reviews, Guides, Reviews, Get started from the header; Setting Reviews stays in the footer; Account and Cart stay.
12. **Canonical domain.** ANSWERED: `https://top10ea.com`.
13. **Contact Us.** ANSWERED: contact details only, no form. Real details not yet supplied (N6).
14. **Memberships billing period.** ANSWERED: no billing period, no extra fields.
15. **Bundle Buy-click tracking.** ANSWERED: no (per orchestrator brief; default).
16. **Ordering.** ANSWERED: alphabetical by name.
17. **Category and pair page copy.** ANSWERED: neutral placeholder intro, editable later in ea-store.
18. **Bulk action.** ANSWERED: admin and editor. Applied to ea-hub only (ea-store part of the question not explicitly answered; default ea-hub only kept).

GATE 2 (2026-12-01): plan approved; Option A; `set_review_data` out (FU-02); `/tools` + `/shop` 301 approved; disclosure removed site-wide; uncommitted files committed by user.

## 14. OPEN QUESTIONS for the user (new, each with a default the team uses until answered)
- **N1. `rel` on outbound Buy links.** Buy links today carry `rel="sponsored"`, which tells search engines the link is paid/affiliate. It is not visible to visitors, so it is not a disclosure. Keep it, remove it, or change it to `rel="sponsored nofollow"`? Default: keep unchanged.
- **N2. Risk warning wording near Buy buttons.** Default: reuse the existing footer risk warning sentence verbatim. Do you want a shorter or different sentence next to the buttons? If yes, please supply the exact wording.
- **N3. `docs/WORKFLOW.md` DoD.** Line 109 still says "Affiliate disclosure and risk warning present". Agents cannot edit it. Please update it (for example: "Risk warning visible near every Buy button; no affiliate disclosure; no ForexEA360 strings"). Until then section 11 of this spec overrides it for this feature.
- **N4. Bundle/membership price required?** You said single USD price. Default: optional; if empty, no price is shown and the Buy button still works when a checkout ID is set. Should publishing be blocked when the price is empty?
- **N5. What counts as a "published EA" for bundles?** ea-hub only marks a ProductPage `published` through "Publish to Store" (queued job); the "Publish Product Page" button on the EA view does not set it. Default: ProductPage status `published`. Alternative: also accept EAs that were pushed via the EA view (needs FU-07 fix first).
- **N6. Contact details and About Us text.** Please supply the exact contact details (email, Telegram, etc.) and the About Us text. Phase 3 cannot pass GATE 3 with placeholders.
