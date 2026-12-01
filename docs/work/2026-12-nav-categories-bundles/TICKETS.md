# TICKETS - 2026-12-nav-categories-bundles

Spec: `01-spec.md` (APPROVED at GATE 1 and GATE 2, 2026-12-01; AC IDs refer to it; full Given/When/Then text lives there and is the binding version).
Order: blockers > data pipeline > page template > SEO > polish. Contract-first: no dev-frontend wiring before the phase's API_CONTRACT.md exists.
Gates: GATE 1 (all phases) and GATE 2 (P1-02 sync locks, P1-05 bulk action, `/shop` -> `/tools` 301) are satisfied (2026-12-01). GATE 3 per phase is still required before any merge to `main`.
ea-store / ea-store-frontend uncommitted files on `main` were committed by the user (GATE 2 decision 6); agents may start there.
Branch names: integration `feature/<phase-slug>` in each touched repo; agent branches `-backend`, `-ux`, `-frontend`, `-qa` from it.
Phase slugs: P1 `2026-12-nav-categories-bundles`, P2 `2026-12-p2-memberships-bundles`, P3 `2026-12-p3-blog-pages`.

---

## Phase 1

### NCB-P1-01 - ea-store: taxonomy tables, seed, public API, product filters + API_CONTRACT
- Owner: dev-backend. Repo: ea-store. Branch: `feature/2026-12-nav-categories-bundles-backend`.
- Goal: `ea_categories`, `currency_pairs`, pivots, `products.locked_fields` column (no backfill; unused until P1-02), seed via migration; `GET /api/ea-categories`, `GET /api/currency-pairs`; `GET /api/products` filters/sort/opt-in pagination; `ea_categories` + `currency_pairs` on `ProductResource`. Reserved segments include `tools` and `shop`. Write `docs/work/2026-12-nav-categories-bundles/API_CONTRACT.md` (in ea-hub repo, docs only) first, with JSON examples for every new/changed endpoint, including the sync additions of P1-02.
- AC: P1-AC12 (store side), P1-AC14 (API part + `locked_fields` null), P1-AC17, P1-AC18 (API part), P1-AC24 (store side, model-level validation).
- Depends on: GATE 1 (satisfied). Status: todo.

### NCB-P1-02 - ea-store: sync accepts taxonomy; editor-field locks; taxonomy endpoint
- Owner: dev-backend. Repo: ea-store. Branch: `feature/2026-12-nav-categories-bundles-backend`.
- Goal: `ProductSyncController` rules 1-7 of spec P1.4. Lockable keys exactly: `ea_categories`, `currency_pairs`, `short_description` (column + `extended.short_description`), `extended.description_md`, `extended.images`, `thumbnail_url`. Present-only rule only for `thumbnail_url` and `short_description`. `set_review_data` untouched by this ticket (behaviour stays as today, FU-02). Option A: no backfill/lock command for pre-deploy edits. `POST /api/internal/products/{slug}/taxonomy`; response keys `skipped_locked`, `created_inactive`; group slug 422.
- AC: P1-AC2 (store side), P1-AC3, P1-AC4 (store side), P1-AC15, P1-AC16.
- Depends on: P1-01; GATE 2 (satisfied 2026-12-01). Status: todo.

### NCB-P1-03 - ea-store Filament: categories/pairs tab, lock indicator, release action, taxonomy resources
- Owner: dev-backend. Repo: ea-store (Filament 3.3). Branch: same as P1-01.
- Goal: Product edit tab "Categories and pairs"; lock set only on real value change for the six lockable keys; "Release to ea-hub" action; "EA Categories" and "Currency Pairs" resources (name, heading, intro, SEO, sort, active, parent; slug/path admin-only, reserved-segment validation). No bulk action in ea-store.
- AC: P1-AC2 (UI), P1-AC4, P1-AC11 (store side), P1-AC24.
- Depends on: P1-02. Status: todo.

### NCB-P1-04 - ea-hub: taxonomy tables, seed, EA form checkboxes, payload, taxonomy resources
- Owner: dev-backend. Repo: ea-hub (Filament 5). Branch: `feature/2026-12-nav-categories-bundles-backend`.
- Goal: tables + pivots + seed migration; "Categories and pairs" section in `EaForm` (grouped, DB-driven, manual tags); `PublishToStore` sends `ea_categories` and `currency_pairs` slugs (always present, may be `[]`); "EA Categories" / "Currency Pairs" resources (admin only, delete blocked while attached, reserved-segment validation incl. `tools`, `shop`). Legacy `categories`/`market` untouched.
- AC: P1-AC1 (hub side), P1-AC10, P1-AC11 (hub side), P1-AC12 (hub side), P1-AC24 (hub side).
- Depends on: API_CONTRACT.md from P1-01. Status: todo.

### NCB-P1-05 - ea-hub: bulk action "Assign categories and pairs"
- Owner: dev-backend. Repo: ea-hub. Branch: same as P1-04.
- Goal: bulk action (admin + editor, ea-hub only) with Add/Replace mode and "Also update the live store copy"; `EaStoreClient::syncTaxonomy()` calling the P1-02 endpoint; result counts updated / not in store / kept by editor / failed.
- AC: P1-AC13.
- Depends on: P1-04, P1-02; GATE 2 (satisfied 2026-12-01). Status: todo.

### NCB-P1-06 - uiux: header (desktop + mobile), listing template, Buy-button trust components
- Owner: uiux. Repo: ea-store-frontend. Branch: `feature/2026-12-nav-categories-bundles-ux`.
- Goal: presentational `SiteHeader` (config-driven items with All Tools -> `/tools`, dropdowns, hamburger panel with expandable groups, active state, focus handling); `ListingPage` layout (H1, intro, breadcrumbs, grid with `ProductCard`, risk warning line above the grid, pagination, skeleton, error, empty "No EAs here yet" linking to `/tools`), built against fixtures. **Disclosure removal (components):** remove "We may earn a commission on purchases." from all `BuyButton` variants; add one shared `RiskWarning` component (existing footer sentence verbatim, `data-testid="risk-warning"`) rendered below the `primary`/`sticky` Buy button; `rel` unchanged. Update `docs/DESIGN_SYSTEM.md` (frontend) to drop the disclosure rule and document the risk-warning placement.
- AC: P1-AC5, P1-AC6, P1-AC7 (markup), P1-AC8, P1-AC9, P1-AC20 (visual states), P1-AC27 (component part).
- Depends on: GATE 1 (satisfied; parallel with P1-01..05). Status: todo.

### NCB-P1-07 - dev-frontend: API client, `/tools` + `/shop` 301, category/pair routes, header wiring, disclosure wiring
- Owner: dev-frontend. Repo: ea-store-frontend. Branch: `feature/2026-12-nav-categories-bundles-frontend`.
- Goal: typed client for new endpoints/params; **new `/tools` route** (server-side filters/sort/pagination with category and pair selects); **`/shop` replaced by a server-side HTTP 301 to `/tools` preserving the query string**; replace every internal `/shop` link (header, footer, homepage, empty states, e2e tests) with `/tools`; routes for category paths and `/pairs/$pair` (unknown/inactive/out-of-range page -> 404, group parents 404); header fed from API with config fallback; regression test that `/tools`, `/cart`, `/account` resolve and `/shop` returns 301. **Disclosure removal (wiring):** no page or route renders disclosure text; every page with compact card Buy buttons (homepage card sections, `/tools`, category, pair pages) renders the shared `RiskWarning` directly above its grid. Document in the handoff how a frontend rollback handles browsers that cached the 301 (spec P1.11).
- AC: P1-AC1 (pages), P1-AC3 (pages), P1-AC7, P1-AC14 (pages), P1-AC18 (pages), P1-AC19, P1-AC20, P1-AC23, P1-AC26, P1-AC27 (pages).
- Depends on: P1-01 (contract + endpoint), P1-06. Status: todo.

### NCB-P1-08 - dev-frontend: SEO meta, canonical, sitemap.xml, robots Sitemap line
- Owner: dev-frontend. Repo: ea-store-frontend. Branch: same as P1-07.
- Goal: title/description/canonical/noindex per spec P1.7 (`/tools` with filters canonicalises to `https://top10ea.com/tools`); `/sitemap.xml` server route listing `/tools` and never `/shop`; `Sitemap:` line in `public/robots.txt`.
- AC: P1-AC18 (sitemap), P1-AC21, P1-AC22.
- Depends on: P1-07. Status: todo.

### NCB-P1-09 - qa: Phase 1 test plan, golden path, regression
- Owner: qa. Branch: `feature/2026-12-nav-categories-bundles-qa`.
- AC: all P1-AC1..P1-AC27 with evidence; golden path exactly as the user wrote it.
- Depends on: P1-01..P1-08. Then reviewer, then pm sign-off, then GATE 3. Status: todo.

---

## Phase 2

### NCB-P2-01 - ea-store: bundles table, sync endpoint, public endpoints, Filament resource + API_CONTRACT
- Owner: dev-backend. Repo: ea-store. Branch: `feature/2026-12-p2-memberships-bundles-backend`.
- Goal: `bundles` (+ `hub_id` upsert key, `locked_fields`, single nullable USD `price_cents`, own checkout IDs), `bundle_product`; `POST /api/internal/bundles/sync`; `GET /api/memberships(/{slug})`, `GET /api/bundles(/{slug})` ordered by name, with `buy_url` (`membership_page` / `bundle_page` medium) and active-only items; no billing period, no click tracking; Filament resource with locks; contract section in API_CONTRACT.md first.
- AC: P2-AC3, P2-AC4, P2-AC5 (API), P2-AC6 (API), P2-AC7, P2-AC8 (API), P2-AC13 (API).
- Depends on: P1 merged (lock mechanism). Q4, Q5, Q14, Q16 answered. Open N4 has a default (price optional). Status: todo.

### NCB-P2-02 - ea-hub: Memberships and EA Bundles resources, attach/reorder, publish
- Owner: dev-backend. Repo: ea-hub. Branch: `feature/2026-12-p2-memberships-bundles-backend`.
- Goal: `bundles` + `bundle_ea` (position), two scoped resources, searchable EA multi-select limited to published EAs (ProductPage status `published`, server-side validation), reorder, image media collection, publish/unpublish actions (admin), `EaStoreClient::syncBundle()`.
- AC: P2-AC1, P2-AC2, P2-AC3 (hub side), P2-AC12.
- Depends on: P2-01 contract. Q5, Q6 answered; open N5 has a default. Status: todo.

### NCB-P2-03 - uiux: OfferCard, offer list and detail layouts
- Owner: uiux. Repo: ea-store-frontend. Branch: `feature/2026-12-p2-memberships-bundles-ux`.
- Goal: `OfferCard` (no Buy button, price only when set, no billing period), list and detail layouts; detail uses primary `BuyButton` with the shared `RiskWarning` from P1-06; no disclosure text.
- AC: P2-AC8 (render), P2-AC9.
- Depends on: P1-06 merged (BuyButton/RiskWarning). Q4 answered. Status: todo.

### NCB-P2-04 - dev-frontend: membership/bundle routes, header items, SEO, sitemap
- Owner: dev-frontend. Branch: `feature/2026-12-p2-memberships-bundles-frontend`.
- AC: P2-AC5 (pages + sitemap), P2-AC6 (page), P2-AC7 (page), P2-AC9, P2-AC10, P2-AC13 (page).
- Depends on: P2-01, P2-03. Status: todo.

### NCB-P2-05 - qa: Phase 2 test plan and regression
- AC: P2-AC1..P2-AC13 (P2-AC11 includes P1 golden path, P1-AC26, P1-AC27 re-run). Depends on: P2-01..04. Status: todo.

---

## Phase 3

### NCB-P3-01 - ea-store: blog categories, posts, Filament, API + API_CONTRACT
- Owner: dev-backend. Repo: ea-store. Branch: `feature/2026-12-p3-blog-pages-backend`.
- AC: P3-AC1 (API/admin), P3-AC2 (API), P3-AC3 (API), P3-AC4 (API).
- Depends on: Q8 answered (minimal blog in ea-store). Status: todo.

### NCB-P3-02 - uiux: blog listing/post templates, About/Contact layouts
- Owner: uiux. Branch: `feature/2026-12-p3-blog-pages-ux`.
- AC: P3-AC3 (states), P3-AC6 (layout; contact page has no form).
- Depends on: GATE 1 (satisfied). Status: todo.

### NCB-P3-03 - dev-frontend: blog routes, Blog dropdown, sitemap
- Owner: dev-frontend. Branch: `feature/2026-12-p3-blog-pages-frontend`.
- AC: P3-AC1 (page), P3-AC2 (pages + sitemap), P3-AC3, P3-AC4, P3-AC5, P3-AC7.
- Depends on: P3-01, P3-02. Status: todo.

### NCB-P3-04 - dev-frontend: /contact-us and /about-us from markdown content files
- Owner: dev-frontend. Branch: same as P3-03.
- AC: P3-AC6.
- Depends on: P3-02. Can be built with placeholder content; GATE 3 blocked until the user supplies real contact details and About text (open question N6). Status: todo.

### NCB-P3-05 - qa: Phase 3 test plan and regression
- AC: P3-AC1..P3-AC8 (P3-AC9 withdrawn). Depends on: P3-01..04. Status: todo.

### NCB-P3-06 - contact form backend + frontend
- Status: cancelled (Q13 = contact details only, no form). P3-AC9 withdrawn.

---

## Follow-ups (outside this feature, need their own approval)
- FU-01 rewrite stale `ea-hub/docs/api-contract.md` (ForexEA360 title/URL, wrong pagination claim).
- FU-02 locks for set-review sync, and stop product sync nulling `products.set_review_data` (out of P1 by GATE 2 decision 3).
- FU-03 Unpublish only local in ea-hub. FU-04 drawdown always 0.
- FU-05 copy these tickets into `docs/BACKLOG.md` (not done in this step; scope limited to the work folder).
- FU-06 human edit of `docs/WORKFLOW.md` DoD line about affiliate disclosure (spec N3).
- FU-07 `ViewEa` "Publish Product Page" path does not set `ProductPage.status = published` (affects P2 attachability, spec N5).
