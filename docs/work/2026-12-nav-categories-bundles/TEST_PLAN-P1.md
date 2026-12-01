# TEST_PLAN-P1 - 2026-12-nav-categories-bundles, Phase 1 (NCB-P1-09)

Author: qa (independent). Date: 2026-12-01. Status: PLAN ONLY, awaiting user approval. Nothing has been executed.
Inputs read: 00-request.md, 01-spec.md rev 2, 02-gate2-sync-locks.md, API_CONTRACT.md, handoffs 03-08, STATUS.md, agents/WORKFLOW.md, ea-hub CLAUDE.md.
Trust override: per spec section 11, the WORKFLOW DoD line "affiliate disclosure present" is replaced by "no affiliate disclosure text; risk warning near every Buy button" (P1-AC27). qa asserts the override, not the old line.

## 0. Code under test (read-only for qa)
| App | Path | Branch | Notes |
|---|---|---|---|
| ea-store | `D:\EA_FOREX\Development\Top10EA.com\ea-store` | `feature/2026-12-nav-categories-bundles-backend` (HEAD fe2005e) | Filament 3.3 |
| ea-hub | worktree `...\ea-hub-backend` | `feature/2026-12-nav-categories-bundles-backend` (P1-04 b109844 + P1-05 commit) | Filament 5. Its `vendor` is a junction to `ea-hub\vendor` (see 1.4). |
| ea-store-frontend | `...\ea-store-frontend` | `feature/2026-12-nav-categories-bundles-frontend` (HEAD ac496e2) | **Working tree is currently DIRTY** (uncommitted edits in `ListingPage.tsx`, `ListingView.tsx`, `tools.tsx`, seen at plan time). qa tests committed HEAD only (see 1.5). |

Findings at plan time that affect execution:
- F1: frontend has no `typecheck` script; `npx tsc --noEmit` has 9 pre-existing errors; `npm run lint` has ~8000 CRLF prettier errors (pre-existing). P1-AC25 wording "typecheck/lint green" cannot be met literally. qa will compare against `main` baseline (same error set = no regression) and report it as "baseline-equal", not "green". User decision needed (OQ-3).
- F2: Playwright and axe are not installed anywhere (not a dependency, not global). `tests/e2e/*.spec.ts` are all `test.skip(true, ...)` and use `http://localhost:8080` and a stale slug.
- F3: local MySQL (3306) is listening, so a throwaway MySQL schema is possible (see 1.6, needs approval).
- F4: ea-store reads the internal token from `INTERNAL_API_KEY`; ea-hub sends `STORE_API_TOKEN`. They must be set to the same throwaway value.

## 1. Environment (isolated, real DBs never touched)

### 1.1 Rules
- Every app gets its own throwaway database passed ONLY as process environment variables (`DB_CONNECTION=sqlite DB_DATABASE=<file>`). `.env` files are not edited. Real MySQL DBs `ea_store` and `ea_hub` are never connected to (the process env wins over `.env` in Laravel; qa proves it with a pre-flight check, 1.7).
- All scratch under `D:\EA_FOREX\Development\Top10EA.com\_qa_p1\` (outside every repo, deleted at the end): `store.sqlite`, `hub.sqlite`, `hub-storage`, logs, screenshots staging. Final evidence is copied to `docs/work/2026-12-nav-categories-bundles/evidence/qa/`.
- External AI provider (DeepSeek) is never called: EAs are created by hand in the hub form (the golden path says "create"), `DEEPSEEK_API_KEY` is set to an empty/fake value. No payment, no bestforextool login, no outbound checkout click (Buy link `href` is only asserted, never followed).

### 1.2 Ports and wiring
| Service | Command (from its folder, env set inline) | URL |
|---|---|---|
| ea-store | `php -S 127.0.0.1:9101 -t public vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php` (dev handoffs found `artisan serve` ignores env overrides, so `php -S` is used) | `http://127.0.0.1:9101` |
| ea-hub | same approach on `:8101` (or `artisan serve --port=8101` if env override proves honoured in the pre-flight) | `http://127.0.0.1:8101/admin/login` |
| frontend | `node .output/server/index.mjs` with `PORT=3101` | `http://127.0.0.1:3101` |
| hub queue | `php artisan queue:work` with `QUEUE_CONNECTION=database` on the hub sqlite (only for the queued-publish and resilience tests); golden path itself uses the synchronous "Publish Product Page" path | - |

Env per app:
- store: `APP_ENV=testing APP_URL=http://127.0.0.1:9101 SESSION_COOKIE=ncb_qa_store_session INTERNAL_API_KEY=qa-token-<random> DB_CONNECTION=sqlite DB_DATABASE=<_qa_p1>\store.sqlite QUEUE_CONNECTION=sync`
- hub: `APP_ENV=testing APP_URL=http://127.0.0.1:8101 SESSION_COOKIE=ncb_qa_hub_session STORE_API_URL=http://127.0.0.1:9101 STORE_API_TOKEN=<same qa-token> DEEPSEEK_API_KEY=fake DB_CONNECTION=sqlite DB_DATABASE=<_qa_p1>\hub.sqlite`
- frontend: build with `VITE_API_URL=http://127.0.0.1:9101` (baked at build time), run on 3101.
- Cookie-collision test (Auth) uses 127.0.0.1:8101 and :9101 in one browser: cookies are host-scoped not port-scoped, so distinct `SESSION_COOKIE` names are what is being tested (the repo rule "unique SESSION_COOKIE and APP_NAME").
- Test users: created by tinker in each throwaway DB: hub admin, hub editor (RoleSeeder), store admin (`is_admin=1`), store editor (`is_admin=0`). Credentials are throwaway and live only in the scratch folder.

### 1.3 Build/run steps (order)
1. Create scratch folder; `migrate --force` store then hub against the sqlite files (this IS the P1-AC12 run; run it twice).
2. Seed users and role seeder. Store: bring up with a handful of baseline products (see section 3 data).
3. Build and start frontend from the clean worktree (1.5).

### 1.4 ea-hub worktree autoload caveat
Dev reported that in `ea-hub-backend` the `vendor` junction makes Composer's PSR-4 map point at the other checkout, so plain `php artisan` cannot see new classes. qa will not use the prepend hack for the running server. Plan: use a QA worktree `ea-hub-qa` (new `git worktree add` of the backend branch, no commits) and copy `vendor` (robocopy) then `composer dump-autoload` there so the autoloader is correct. If copy is impossible, fall back to the dev's `auto_prepend_file` trick and record "environment differs from a normal checkout" in the report.

### 1.5 Frontend source of truth
Frontend working tree is dirty. qa builds from a fresh worktree of the committed branch HEAD (`git worktree add ..\ea-store-frontend-qa feature/2026-12-nav-categories-bundles-frontend`, `npm ci`, build). If the dev commits the toolbar change before execution, qa re-pulls and re-records the commit hash in the report. Every result is tagged with the three commit hashes.

### 1.6 Playwright and axe (not a dependency)
- Do NOT add to `package.json` of the app. Proposed: a separate scratch project `D:\EA_FOREX\Development\Top10EA.com\_qa_p1\e2e\` with `@playwright/test`, `@axe-core/playwright`, using `channel: "msedge"` (dev already ran Edge) or `npx playwright install chromium`. A `playwright.config.ts` there points at `127.0.0.1:3101`.
- Committing specs: proposed branch `feature/2026-12-nav-categories-bundles-qa` in ea-store-frontend, containing only `tests/e2e/p1/*.spec.ts` + `playwright.p1.config.ts` (qa write scope: `tests/`, `playwright*.config.*`), no `package.json` change; the existing skipped specs are left untouched. Needs user approval (OQ-2). If declined, specs live in the scratch project and are copied to `docs/work/.../evidence/qa/specs/` only.
- Lighthouse: `npx lighthouse` (one-off, not installed) on `/` and one product page, mobile and desktop presets, against the production build on :3101.
- MySQL: see OQ-1. Plan if approved: `CREATE DATABASE ncb_qa_store_<ts>` and `ncb_qa_hub_<ts>` on the local server using the root credentials already in the apps' `.env` (read only to connect, never printed), run `migrate` twice and the feature test subset that matters for JSON/FK behaviour (`TaxonomyApiTest`, `ProductSyncLockTest`, `EaTaxonomyTest`) against them via env override, then `DROP DATABASE` for those two names only. Pre-flight lists `SHOW DATABASES` and asserts the names do not exist. If not approved: "MySQL not verified" in the report.

### 1.7 Pre-flight checks (must all pass before executing anything)
| ID | Check | Pass condition |
|---|---|---|
| ENV-1 | store with env override: `php artisan tinker --execute "echo config('database.default').' '.config('database.connections.sqlite.database');"` and `php artisan migrate:status` | prints sqlite and the scratch path; never `mysql`/`ea_store` |
| ENV-2 | hub same | same for hub |
| ENV-3 | before and after the whole run: `mysql -e "SELECT table_schema, SUM(table_rows), MAX(update_time) FROM information_schema.tables WHERE table_schema IN ('ea_store','ea_hub') GROUP BY 1"` (read-only) | identical before and after (also proves nothing wrote). Needs read access: OQ-1. |
| ENV-4 | `curl 127.0.0.1:9101/api/products` and `.../api/ea-categories` | 200; categories list has 12 rows |
| ENV-5 | `curl -H "Authorization: Bearer <qa-token>" -XPOST 9101/api/internal/products/sync -d '{}'` | 422 (reached, authenticated); with a wrong token 401 |
| ENV-6 | hub -> store reachability: hub tinker `Http::withToken(config('services.store.token'))->get(STORE_API_URL.'/api/products')` | 200 |
| ENV-7 | frontend SSR `curl -s 127.0.0.1:3101/ | grep -c 127.0.0.1:9101` | built bundle points at the QA store, not `localhost:9000` or `api.top10ea.com` |

## 2. Test data
- Store baseline (seeded by a script via the real sync endpoint, so data is realistic): 26 active products all tagged `forex-ea-mt5` + `xauusd` (forces page 2 at 24/page), 3 active products tagged `forex-ea-mt4` only, 1 active product tagged `forex-indicator-mt5` + `eurusd`, 2 active untagged "legacy" products (created BEFORE taxonomy migration is applied, see AC14), 1 inactive product tagged `forex-ea-mt5` + `xauusd` (slug `qa-hidden-ea`), 1 empty leaf (`low-drawdown-ea-mt4`). All names prefixed `QA Baseline`.
- Golden-path record: "QA Test EA 001", slug auto-generated by the hub (`qa-test-ea-001-v10` or similar; record the real slug), version v1.0, platform MT5, price 49.00, checkout product ID `1261` (test value), 1 gallery image uploaded in the hub. Distinct from baseline.
- XSS record: `QA XSS <img src=x onerror=alert(1)> EA`, short description `<script>alert(1)</script>`.
- Huge payload: sync body with 5000 slugs in `ea_categories` (expect 422 max 100), 2 MB `description_md`.

## 3. The user's golden path (00-request.md, verbatim) - step by step
Quote: "qa golden path for Phase 1: create "QA Test EA 001" in ea-hub, tick Forex EA MT5 + XAUUSD, follow it to the Top10EA backend, publish it, and prove it appears on /forex-ea/mt5 and /pairs/xauusd and NOT on /forex-ea/mt4. Then untick, re-import, and check the editor's changes are preserved. Also test the header with keyboard and at 375px."

Each hop is verified against real state (DB row, API body, rendered DOM), never only HTTP 200. One traceable record: QA Test EA 001.

| Step | Action | Expected result | Evidence |
|---|---|---|---|
| G0 | Open hub `/admin/login`, valid admin login; also try wrong password and visit `/admin` logged out | login OK; wrong password rejected; logged-out redirected to login | screenshots, response codes |
| G1 | "create "QA Test EA 001" in ea-hub": EA create form, fill required fields incl. checkout product ID 1261, upload 1 image | EA row exists; hub DB row (sqlite query) shows name/version/slug; media row exists | DB query output + screenshot |
| G2 | "tick Forex EA MT5 + XAUUSD": in the "Categories and pairs" section tick Forex EA > Meta Trader 5 and XAUUSD only; also verify the section shows all groups/options of P1-AC10; save, reload form | after reload exactly those two boxes ticked; pivots `ea_ea_category` = {forex-ea-mt5}, `currency_pair_ea` = {xauusd} | screenshot of the form + DB rows |
| G3 | "follow it to the Top10EA backend, publish it": hub EA view "Publish Product Page" (price 49, "List as active" on). Capture the outgoing request via store access log / `Http::fake` is NOT used (real call). | hub shows success; store product row exists with slug, `is_active=1`, `locked_fields` NULL, pivots `ea_category_product`={forex-ea-mt5}, `currency_pair_product`={xauusd}; sync response had `skipped_locked: []`, `created_inactive: []`; all payload fields intact (name, version, platform, prices, meta, features, checkout ID present in DB but absent from public JSON, image reachable) | store DB rows, `curl` of `/api/products/{slug}`, hub notification screenshot |
| G4 | Store Filament (editor login) -> product edit, tab "Categories and pairs" | MT5 and XAUUSD shown ticked, "Locked" indicator absent | screenshot |
| G5 | "prove it appears on /forex-ea/mt5 and /pairs/xauusd and NOT on /forex-ea/mt4": API then pages | `GET /api/products?ea_category=forex-ea-mt5` and `?currency_pair=xauusd` contain slug; `?ea_category=forex-ea-mt4` does not. Rendered `/forex-ea/mt5` and `/pairs/xauusd` contain a card linking `/product/{slug}`; `/forex-ea/mt4` renders (the 3 baseline MT4 EAs) WITHOUT it. Also `/tools` contains it; `/sitemap.xml` contains the two pages. Zero console errors, zero failed requests (image 200) on each page | curl bodies, Playwright DOM assertions (`a[href="/product/{slug}"]` count 1/1/0), screenshots at 375 and 1440 |
| G6 | Editor edits in store: add Forex EA > Meta Trader 4, change short description to "QA EDITOR TEXT", save | `locked_fields` = [`ea_categories`,`short_description`] (exact keys, DB query); indicator "Locked ..." visible; `/forex-ea/mt4` now lists it | DB + screenshot + page DOM |
| G7 | "Then untick, re-import": in hub untick MT5 and XAUUSD (hub pivots empty), re-publish via same button | sync payload carries `ea_categories: []`, `currency_pairs: []` (log capture); response `skipped_locked` contains `ea_categories` and `short_description` is not overwritten | store response body (captured by a thin logging proxy on 9101->or by app log), DB |
| G8 | "check the editor's changes are preserved" | `GET /api/products/{slug}`: `ea_categories` = ["forex-ea-mt4","forex-ea-mt5"], `currency_pairs` = ["xauusd"] (spec AC2 expectation: currency pairs were not locked, so with hub payload `[]` the pair WOULD be removed; see note N-G8), `short_description` = "QA EDITOR TEXT", edit page still shows locks | curl before/after diff |
| G9 | Release: editor "Release to ea-hub" on `ea_categories` only, hub re-publishes | store categories equal hub selection (empty) ; page `/forex-ea/mt4` and `/forex-ea/mt5` no longer list it; `short_description` still the editor text | DB + curl |
| G10 | Unpublish from the public site (store `is_active=false` through re-publish with List as active off) | gone from `/api/products`, `/tools`, category pages, sitemap; `/product/{slug}` returns 404; `/api/products/{slug}` 404 | curl status codes |
| G11 | "Also test the header with keyboard and at 375px" | see AC5, AC6, AC9 below, run on `/`, `/forex-ea/mt5` and a product page | Playwright output + screenshots |

Note N-G8 (spec ambiguity to confirm at execution, not a plan blocker): AC2's literal expected result (`currency_pairs` = ["xauusd"] after the hub unticked XAUUSD) is only true if the pair field is locked; the spec's G6 editor step only changes MT4 + short description, which locks `ea_categories` and `short_description`, not `currency_pairs`. Per rules 1-3, the re-import with `currency_pairs: []` should therefore CLEAR the pair. qa will test the rule-consistent behaviour and execute BOTH variants: (a) editor also touches pairs (lock set) then pair is kept; (b) editor does not touch pairs, pair is cleared. The report will flag the AC2 wording as inconsistent if (b) behaves as the rules say. Raised as OQ-4.

## 4. Acceptance criteria map (P1-AC1 .. P1-AC27)
Methods: FT = existing/targeted Pest feature test run by qa (`php artisan test --filter`, output pasted, plus qa-authored extra tests under `tests/` only if a gap is found); CURL; PW = Playwright; AXE = @axe-core/playwright; SHOT = screenshot; MAN = manual.
qa does not trust dev tests alone: for each FT criterion qa also executes the behaviour end-to-end against the running QA stack (the "E2E" column).

| AC | Method | Pass condition |
|---|---|---|
| AC1 | Golden path G1-G5 (E2E: CURL + PW + SHOT) | all hops in G1-G5 pass with the evidence listed; `/forex-ea/mt4` and its API filter exclude the slug |
| AC2 | G6-G8 (CURL before/after + SHOT) + FT `ProductSyncLockTest::test_ac2_*`, `FilamentTaxonomyLockTest::test_ac2_*` | after hub untick + re-publish: categories ["forex-ea-mt4","forex-ea-mt5"] kept, short description = "QA EDITOR TEXT", both locks shown; pair behaviour per N-G8 |
| AC3 | CURL + PW: baseline EA never edited in store, untick MT5 in hub, re-publish | disappears from `/forex-ea/mt5` and API filter; FT `test_ac3_*` |
| AC4 | G9 E2E + FT `test_ac4_*` (both repos) | store categories equal hub selection after release + republish |
| AC5 | PW keyboard test at 1440 on `/`, `/forex-ea/mt5`, product page | Tab reaches every top-level item and every child (counted: 8 top-level, 16 anchors per P1-AC7); Enter and Space open; Esc closes and focus returns to trigger (`document.activeElement` = trigger); focus ring visible (computed outline/ring non-zero, screenshot); Enter on a child navigates to its URL. Also reverse Tab (Shift+Tab) and Tab out of an open menu |
| AC6 | PW at 375: open hamburger, expand Currency Pairs, tap XAUUSD | URL `/pairs/xauusd`, panel closed (count 0), focus trapped while open (Tab cycles inside; Esc closes and returns focus to hamburger); `scrollWidth <= clientWidth` at 320/375/768/1024/1280/1440, on `/`, `/tools`, a listing page, product page, with the menu open too |
| AC7 | PW DOM assertions | order of 8 labels exactly as spec; All Tools href `/tools`; children text and order exact (incl. Meta Trader 4/5, MT4/MT5 Indicator, XAUUSD,BTCUSD,EURUSD,GBPUSD,AUDCAD,XAGUSD); no `?` in any header href; no `href="/shop"` in header; logo `/`; hidden P2/P3 items absent from DOM |
| AC8 | PW on `/forex-ea/mt5` | exactly one `[aria-current="page"]` in the header = "Meta Trader 5"; "Forex EA" trigger has active style (computed class/colour differs from siblings); also check `/tools` (All Tools), `/pairs/xauusd`, `/myfxbook-ea`; on `/product/{slug}` none active |
| AC9 | AXE at 375 and 1440, header closed and open, plus listing page | 0 serious/critical; every header interactive target >= 24x24 (measured via `getBoundingClientRect`) |
| AC10 | FT `EaTaxonomyTest::test_ea_form_saves_and_reloads_*` + E2E G2 + SHOT of the form | groups and options exact (names, order); multi-select saves and reloads correctly across groups incl. "Other" |
| AC11 | E2E: rename "Source Code" in store admin, add USDJPY in hub AND store (admin UIs), no deploy | header shows new label after cache window (header data cached 5 min/session: qa hard-reloads in a fresh context and also notes the cache delay), hub shows USDJPY checkbox, `/pairs/usdjpy` renders empty state (200, noindex) ; FT `test_ac11_*` both repos |
| AC12 | FT `test_ac12_*` (both repos) + E2E: `migrate` twice on fresh sqlite, rename a row then `migrate` again; (MySQL if approved) | exactly 12 categories and 6 pairs once each (SQL counts), renamed row not reverted, second migrate says "Nothing to migrate" |
| AC13 | FT `AssignTaxonomyBulkTest::test_ac13_*` + E2E with real stack: 3 EAs (A in store unlocked, B in store locked, C not in store), editor role, Source Code + EURUSD, Add, store-update on | notification text exactly "1 updated / 1 not in store / 1 kept by editor / 0 failed"; hub pivots on all 3; store API shows A tagged, B unchanged; screenshot of modal and notification. Extra: Replace mode, store-off, store down (kill 9101 mid-run: expects failed count, loop continues, no EA deleted) |
| AC14 | Pre/post comparison: create 2 legacy products via the OLD sync shape BEFORE running the P1 migration (migrate to the commit before 73600e0 is not possible on the same sqlite cheaply; instead insert via old-shape payload on an already migrated DB with `ea_categories` absent, and ALSO run the P1 migration on a DB dump taken from `main` schema: create `main` worktree sqlite, migrate main, seed 2 legacy products, then switch to feature code and `migrate`) | after migrate: products still on `/tools` and `/api/products` unchanged (JSON diff, apart from new fields), `/product/{slug}` 200, legacy `categories` and `/category/forex-ea` still work, appear on no new category/pair page, `SELECT COUNT(*) FROM products WHERE locked_fields IS NOT NULL` = 0; FT `test_ac14_*` |
| AC15 | FT `ProductSyncLockTest` AC15 trio + CURL negative matrix on the running stack | absent taxonomy keys = pivots untouched; absent thumbnail/short_description untouched; locked `extended.description_md`/`extended.images` kept, other `extended` keys replaced, `skipped_locked` lists both; `set_review_data` behaviour same as `main` (qa runs the same payload against a `main` store worktree sqlite and diffs `set_review_data` result: still null when absent) |
| AC16 | CURL: post same payload twice, dump `products` row + both pivots + `locked_fields`, diff | byte-identical; FT `test_ac16_*` |
| AC17 | CURL `/api/products` (no params), `?page=1&per_page=2`, `?per_page=1000`, `?page=abc`, `?per_page=0`, `?per_page=-5`; FT `test_ac17_*` | no params: `{data}` only, all active, every pre-existing key present (diff key set against `main` response); paged: <=2 items and meta; per_page 1000 -> 48; garbage values do not 500 |
| AC18 | CURL + PW with `qa-hidden-ea` (inactive, tagged) | absent from `/api/products` under every filter, `/api/ea-categories` and `/api/currency-pairs` counts exclude it, `/forex-ea/mt5`, `/pairs/xauusd`, `/tools`, `/sitemap.xml`; `/product/qa-hidden-ea` HTTP 404 and `/api/products/qa-hidden-ea` 404; with product_count drop verified by toggling `is_active` |
| AC19 | PW on `/forex-ea/mt5` (26 EAs) | 1 H1, intro, breadcrumb `Home > Forex EA > Meta Trader 5` with Home as link and Forex EA as plain text (not a link), 24 `ProductCard`s on p1, pagination `<a href="/forex-ea/mt5?page=2">`, page 2 shows 2 cards (26-24; plus golden-path EA if present: qa computes expected count from API `meta.total`) |
| AC20 | PW + CURL: (a) empty `/forex-ea/mt4` after clearing, (b) API down: stop the store process, hit uncached page client-side and SSR, (c) slow API: Playwright route delay 3 s on `/api/products*` for client navigation, (d) statuses | (a) "No EAs here yet" + link `/tools`, `noindex` in SSR HTML; (b) error message with "Try again" button, no blank page; clicking it after restarting the store recovers; (c) skeleton cards visible before data; (d) `/forex-ea/mt9`, `/pairs/abc`, `?page=999`, `/forex-ea`, `/pairs` all HTTP 404 via `curl -s -o /dev/null -w %{http_code}` |
| AC21 | CURL SSR HTML | `/pairs/xauusd` and `?page=2`: distinct `<title>`, meta description <=160 chars, canonical exactly `https://top10ea.com/pairs/xauusd` and `...?page=2`; `/tools?platform=MT5&q=x&sort=price-asc` canonical `https://top10ea.com/tools`; empty page `noindex`; non-empty page has no noindex; exactly one canonical tag per page |
| AC22 | CURL + XML parse (python `xml.dom.minidom` or `xmllint`) | 200, `application/xml`, well-formed, contains `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, active products, set reviews; no `/shop`; excludes empty `forex-ea/mt4` (when empty), inactive product, inactive category; each `<loc>` is `https://top10ea.com...`; `robots.txt` ends with the Sitemap line; sitemap with store stopped -> 503 + Retry-After (not partial) |
| AC23 | PW on `/tools` | search, platform, category, pair, sort change the URL query and the result set server-side (result count equals API `meta.total` for the same params, computed in the test); H1, intro, breadcrumbs `Home > All Tools`, `risk-warning` above grid, pagination; default sort equals "popular"; combos (platform + pair + q) and page reset to 1 when a filter changes; note dev reported the filter form sits above the H1 (layout finding, SHOT) |
| AC24 | FT `test_ac24_*` (both repos) + E2E via both Filament forms | slug/path equal to each reserved segment (all 17, spot-check `tools`, `shop`, `api`, `admin`, `sitemap.xml`) and first segment `tools/x` rejected with a visible message; valid slug accepted |
| AC25 | Command matrix (section 6) | all green or baseline-equal (F1); 20-reload homepage; no ForexEA360 |
| AC26 | CURL | `curl -sI /shop` -> `301`, `Location: /tools`; `/shop?platform=MT5&q=gold&page=2` -> `/tools?platform=MT5&q=gold&page=2` (order preserved); special chars (`q=a%20b&x=%26`), empty `?`, HEAD and GET, trailing slash `/shop/`; `-L` ends 200. `grep -r 'href="/shop"'` over `.output/public` and SSR HTML of `/`, `/tools`, `/forex-ea/mt5`, `/product/{slug}`, `/cart`, `/account`, footer = 0 |
| AC27 | grep + PW + SHOT | (a) `grep -ri "We may earn a commission"` on frontend `src/` and `.output` = 0; also grep variants "may earn", "commission", "affiliate" and report any remaining hit, SSR HTML of the five pages has none; (b) at 375 and 1440 on `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, `/product/{slug}`: for every visible Buy button there is a visible `[data-testid="risk-warning"]` (primary/sticky: same block; compact: same section above the grid), footer risk warning present, wording identical to footer constant; (c) Buy link `rel` equals the `main` value (read from `main` build) ; mobile sticky bar at 375 does not cover content or the risk text (see R-6) |

## 5. Risk-based extra tests (from handoffs)
| ID | Source | Test | Pass condition |
|---|---|---|---|
| X1 | 05 risk: gallery images not on `ea_images` disk | Publish golden-path EA from hub with hub-hosted gallery image URLs (remote URLs in `extended.images`); editor opens store edit, changes NOTHING, saves | expected per R2: no lock. Observe: are the remote image rows dropped and is `extended.images` locked and emptied? Verify DB `extended` before/after and the public product page gallery. Any image loss or lock without a user change = major finding (data loss on first save). Variant: editor changes only short description and saves: does the gallery survive? |
| X2 | 06 risk: re-publish of an EA with no ticks sends `[]` | Existing store product with categories set by an editor in store but NOT locked; hub EA has no ticks; re-publish | store pivots cleared (documented behaviour); then verify when the field is locked it is kept. Also with the hub EA that never had categories: verify and record blast radius = every unlocked product loses its categories on first republish. Report as risk, severity per spec R1 (accepted) but verify the hub UI warns nothing |
| X3 | 08 risk: splat `/$` cost on unknown paths | Hit 30 unknown paths (`/wp-login.php`, `/.env`, `/a/b/c`, `/forex-ea/mt5/extra`, deep, unicode, 2 KB path, `..%2f`) | all HTTP 404 (not 500), response < 2 s, count API calls to store per request from store access log (expect 1-2 and bounded); with store down they must degrade to 404 or 5xx page, not hang; `/robots.txt`, `/sitemap.xml`, `/favicon.ico`, `/assets/*` not swallowed by the splat; static routes (`/tools`, `/cart`, `/account`, `/product/x`, `/category/x`, `/blog/x`, `/setting-reviews`, `/pairs/xauusd`) still win; a path equal to a reserved segment does not shadow |
| X4 | cached `/shop` 301 | Browser context hits `/shop` once, then `/shop` again offline from server logs; confirm second request served from cache (`Cache-Control` header on the 301 recorded); document rollback implication (spec R7); verify the 301 has no `Cache-Control: immutable`-like surprises | header values recorded in report; informational plus a finding if 301 carries long max-age |
| X5 | sticky bar risk warning at 375 | PW at 375 and 320 on a product page: sticky Buy bar plus risk text; measure bar height (dev says +48px), check the page footer/last content is not hidden behind the bar (scroll to bottom, element under bar), the risk text not truncated (`scrollHeight <= clientHeight`), tap target >= 44, axe on page with sticky; also at 200% zoom/320 wide | no content obscured, risk text fully visible, 0 serious axe |
| X6 | header two-row height at lg | PW at 1024, 1100, 1280, 1440 with 13 hidden-ones off (8 items) and the ui test with all 13 forced (dev's fixture is deleted, so qa temporarily overrides via `?` is NOT possible; instead qa verifies 8 visible at lg and relies on dev's screenshots for 13, listed as partially verified). Measure header height, sticky header does not cover anchor targets/`:focus` elements (focus a link near top after Tab, check not under header, WCAG 2.2 2.4.11), page content top offset | header height recorded (~108px dev claim), no overflow, focus never hidden behind sticky header |
| X7 | `product_count` distinct vs sum | Product tagged MT4 AND MT5 only, plus another tagged MT5 only; `GET /api/ea-categories` | `forex-ea` count = 2 (distinct), children 1 and 2; inactive product excluded; deactivated category excluded; sitemap inclusion for group not applicable; report spec says "sum", dev chose distinct (record as spec deviation accepted? OQ-5) |
| X8 | error/skeleton states vs down/slow API | covered in AC20(b)(c); plus: header fetch failure (kill store while page is open): header falls back to seed labels, no crash; SSR when store down (`curl /tools`): returns an error page with 5xx or an error state, never a blank 200 with broken markup; retries do not exceed ~3 s | recorded status and body |
| X9 | 20 homepage reloads | PW loop 20 reloads of `/` on both viewports with `page.on("console")` (error+warning count), `pageerror`, `requestfailed`, and any response status >= 400 listener; repeat for `/tools` and `/forex-ea/mt5` | zero console errors, zero page errors, zero failed or >=400 requests in all 20 loads (the original intermittent bug). Hydration mismatch warnings count as failures |
| X10 | MySQL vs sqlite gap | see 1.6 | if approved: migrations twice + the 3 test classes pass on MySQL, FK `nullOnDelete`, JSON `locked_fields`, case-insensitive `platform LIKE` collation, ordering of `popular` sort ties; else "NOT VERIFIED on MySQL" |
| X11 | unknown-slug creation collisions (03 risk) | sync with unknown slug whose `path=slug` collides with an existing path (e.g. send `forex-ea` is a group (422); send `myfxbook-ea` deactivated), reserved words, uppercase, 200-char slug | no 500; defined 422/created_inactive behaviour. A 500 = major |
| X12 | group slug in API filter (03 OQ2) | `?ea_category=forex-ea` | `{"data":[]}` 200; frontend never links to it; informational |
| X13 | `short_description` lock side effects | Lock via editor change, sync with `extended.short_description` payload | both column and `extended.short_description` kept; `skipped_locked` reports only when payload contained it |
| X14 | bulk action edge cases | store token wrong (401 from store) counts as failed, not "kept"; EA with no slug; 0 EAs selected; 100 EAs (time/queue) ; unticked everything in Replace mode; inactive category not offered | notifications correct; no EA deleted; no exception page |
| X15 | locks through the real UI | editor saves product form with only a thumbnail upload; only description_md; only gallery reorder; each locks exactly that key (DB query) | exact keys, no extras; save without change keeps `locked_fields` NULL (R2) |
| X16 | Filament both logins and cookie collision | one browser: log in to hub (8101) and store (9101) simultaneously, navigate both, reload, log out of one | other session unaffected; cookie names differ (`ncb_qa_hub_session` vs `ncb_qa_store_session`); repeat with the real default names collision scenario documented in report only |

## 6. Negative, security and resilience (always-include list, Phase 1 scope)
| ID | Test | Expected |
|---|---|---|
| N1 | Sync with missing token, wrong token, `Bearer ` empty, token in query string | 401 JSON `{"message":"Unauthorized."}`; no write (DB count unchanged) |
| N2 | Taxonomy endpoint: bad token, unknown slug (404 `Product not found.`), malformed body (strings not arrays, 101 slugs, uppercase slug, XSS slug `<script>`), group slug (422, nothing written) | as contract; no 500 |
| N3 | Duplicate import x2 and x5 concurrent (parallel curl `xargs -P5` same payload; and parallel different `ea_categories`) | one row (unique slug), no duplicate pivot rows, no 500; final state equals one of the payloads; on sqlite note limits of concurrency (locking) |
| N4 | XSS: EA name/description/category name/heading/intro with `<script>`, `"><img onerror>`, `javascript:` hrefs | rendered escaped on `/tools`, listing, product page, header labels (header gets labels from the API: set a category name to an XSS string in store admin); no script execution (Playwright dialog listener); Filament views escape |
| N5 | Huge payloads: 2 MB `description_md`, 5000 slugs, 10k-char name | handled (422/413 or accepted) with no 500 and no hang; listing page with a 500-char name and no image does not overflow at 375 |
| N6 | Invalid public input: `?page=-1`, `?page=1e9`, `?per_page=abc`, `?sort=;drop`, `?q=%00`, `?q=` 5 KB, `?ea_category[]=x` | 200 or clean 4xx, never 500; SQL injection string in `q` returns normal list (no error) |
| N7 | Missing images: product without thumbnail and with a dead image URL on a listing; product with gallery 404 image | card shows gradient fallback; no console error beyond the single failing image request (recorded as allowed only if fallback exists - otherwise finding) |
| N8 | Unknown slug 404s: `/product/does-not-exist`, `/pairs/XAUUSD` (uppercase), `/pairs/xauusd/` trailing slash, `/forex-ea/MT5` | defined behaviour recorded (404 or redirect); canonical stays lowercase; no duplicate-content 200 for uppercase variants (finding if both 200) |
| N9 | Permissions: hub editor cannot create/delete categories/pairs resources, can run bulk action; hub delete blocked while attached; store editor (non-admin) cannot change slug/path, cannot create or delete taxonomy rows (also try direct URL `/admin/ea-categories/create` and a crafted Livewire request); logged-out access to both panels redirects to login | per spec P1.5/P1.6 |
| N10 | Two editors on one store product: editor A and B open the same edit page; A saves a short description, B (stale form) saves a different thumbnail | document: does B's stale save revert A's text (lost update) and does the lock set reflect both? Record observed behaviour; flag lost update as finding (minor/major per observed data loss) |
| N11 | Queue: hub queued publish path (`ViewProductPage` "Publish to Store", job `SyncProductToStore`): (a) worker stopped -> job stays in `jobs`, store unchanged; start worker -> store updated; (b) store down during job -> `failed_jobs` row, UI shows failure, retry works after store is up; (c) store 500 | state recorded in DB tables (`jobs`, `failed_jobs`), no duplicate product after retry |
| N12 | Backend down/500/slow/empty list for the frontend (see AC20, X8); empty `/api/ea-categories` list: header falls back, `/` and `/tools` still render | no blank page |
| N13 | Forced failure: store sync throws (e.g. rename pivot table temporarily is NOT allowed in shared DB; use a throwaway sqlite copy and `ALTER TABLE` rename of `currency_pair_product`) | store returns 500 JSON, whole transaction rolled back (product not half written: check the product row did not change), hub reports failure |
| N14 | Static pages regression: `/cart`, `/account`, `/setting-reviews`, `/blog/{set-review-slug}`, `/category/forex-ea` 200; `/category/foo`, `/blog/foo` 404 as before | status codes |

## 7. Frontend global checks
| ID | Check | Method | Pass |
|---|---|---|---|
| FE1 | Viewports 375 and 1280/1440 screenshots of `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, empty page, 404, product page, cart | PW SHOT | no overflow, readable, visually consistent with design system; screenshots stored |
| FE2 | Keyboard navigation of listing page, pagination, filter form on `/tools`, skip link presence | PW | logical tab order, visible focus, pagination links operable |
| FE3 | axe (wcag2a, wcag2aa, wcag22aa tags) on `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, empty, 404, product page at 375 and 1440 | AXE | 0 serious/critical (minor/moderate listed) |
| FE4 | Lighthouse mobile+desktop on `/` and one product page (production build, not dev) | `npx lighthouse` | record Performance/A11y/SEO/Best-practices; no spec threshold exists, so report numbers and flag A11y < 90 or SEO < 90 |
| FE5 | "ForexEA360" string | `grep -ri "forexea360"` over the three diffs (`git diff main...<branch>`), built output and SSR HTML | 0 hits in diff and output (pre-existing hits elsewhere listed separately) |
| FE6 | Affiliate disclosure / risk warning present (user rule) | see AC27 | as AC27 |
| FE7 | No fake urgency or guaranteed-profit wording in headings, intros, fallbacks, seeded names | grep for `guarantee`, `limited`, `hurry`, `only .* left`, `%` claims across new UI strings and seeded intros | none; the risk text itself contains "do not guarantee" (allowed, quoted) |
| FE8 | Console and network on every PW page load (`pageerror`, console error/warn, `requestfailed`, >=400) | PW global fixture | zero, except intentional 404 pages (their own document is allowed, no other resource) |
| FE9 | JSON-LD | not required in P1 (dev: none implemented) | N/A, recorded as "not in scope for P1" |
| FE10 | Brand | header logo/brand text "Top10EA", title suffix, no old brand in `<title>` | pass |

## 8. Regression (P1-AC25) and commands
Run on the three branches and, for baseline comparison, on `main` of each repo (via worktrees):
| Cmd | Repo | Pass |
|---|---|---|
| `php artisan test` | ea-store | all green (dev: 88 passed); count recorded |
| `./vendor/bin/pint --test` | ea-store, ea-hub | passed |
| `php artisan test` | ea-hub QA worktree | green (dev: 64 passed, 1 skipped); the skipped test named and explained |
| `npm run build` | frontend | success |
| `npx tsc --noEmit` | frontend | error set equal to `main` baseline (F1), 0 new |
| `npm run lint` | frontend | non-prettier errors = 0; prettier CRLF noise equals baseline cause (note changed files are LF) |
| `npx vitest run` | frontend | 14+ passed |
| existing Playwright suite | frontend | the files are `test.skip(true)`; qa reports "0 executed, all skipped" honestly and does NOT count that as green; qa's new `tests/e2e/p1` specs replace the evidence |
| pages 200 | `/`, `/tools`, `/product/{slug}`, `/setting-reviews`, `/blog/{set-review-slug}`, `/category/{slug}`, `/cart`, `/account` | all 200 |
| 20 reloads | X9 | zero errors |
| ForexEA360 | FE5 | 0 |
Previously failed tests: none recorded yet (fix cycles: 0); the plan will re-run any failing test from the first execution after fixes.
Also regress the existing behaviours touched: ea-hub publish with an OLD-shape store (store still on `main`: hub payload has new keys, old store ignores them) to prove rollout order ea-hub-before-store does not crash; frontend against old API (`main` store): header falls back to seed, listing pages show a defined state.

## 9. Out of scope (Phase 1 QA)
Phase 2 and 3 features (Membership, EA Bundle, Blog, Contact, About) beyond asserting their header items are hidden; real DeepSeek generation (a manual "live generation smoke test" is listed as NOT executed in this plan; run only if the user asks); real bestforextool checkout, payments, third-party logins; production hosts; email; load/stress beyond the small concurrency test; backfill of pre-deploy products (Option A accepted, only verified that nothing is locked); FU-01 to FU-07 follow-ups; JSON-LD; legal review of risk wording (OQ N2) and `rel` value (OQ N1); WORKFLOW.md edit (N3).

## 10. What cannot be fully automated / known limits
- Visual judgement (layout polish, filter form above H1): screenshots reviewed by a human; qa reports observations but marks "manual".
- Lighthouse numbers are environment dependent (local machine, localhost).
- Concurrency on sqlite is not representative of MySQL.
- Hover-open behaviour of dropdowns is tested with a real pointer in Playwright (dev only checked by code).
- Real live generation (DeepSeek) and real checkout are not executed.

## 11. Report and exit criteria
- Report: `docs/work/2026-12-nav-categories-bundles/QA_REPORT-<date>.md`: table Test ID | Stage/Criterion | PASS/FAIL/BLOCKED | Evidence path; each FAIL with repro, expected, actual, severity; list of not tested; overall verdict; re-run list.
- Evidence folder: `docs/work/2026-12-nav-categories-bundles/evidence/qa/` (screenshots, curl output, SQL output, Playwright HTML/JSON report, axe JSON, Lighthouse JSON).
- A criterion is PASS only if every checkpoint in its row has evidence. Blocker/major open = overall FAIL.
- Cleanup at end: stop servers, drop throwaway MySQL schemas (if used), delete `_qa_p1` scratch (except copied evidence), remove the QA worktrees. ENV-3 is re-run.

## 12. Open questions for the user
- OQ-1 MySQL: may qa create and drop two NEW throwaway schemas (`ncb_qa_store_*`, `ncb_qa_hub_*`) on the local MySQL server using the credentials already configured in the apps' `.env`, and run a read-only count of the real `ea_store`/`ea_hub` tables before and after (ENV-3)? Existing databases are never written. If no, MySQL is listed as not verified.
- OQ-2 Playwright specs: may qa create branch `feature/2026-12-nav-categories-bundles-qa` in ea-store-frontend and commit `tests/e2e/p1/*.spec.ts` plus a `playwright.p1.config.ts` (no `package.json` change, Playwright installed in a scratch folder only)? If no, specs stay in the docs evidence folder.
- OQ-3 F1: frontend has no `typecheck` script, 9 pre-existing tsc errors and thousands of CRLF lint errors. Accept "no new errors vs `main`" for P1-AC25, or must these be fixed first?
- OQ-4 P1-AC2 wording: after the hub unticks XAUUSD and re-publishes, AC2 says `currency_pairs` stays `["xauusd"]`, but the editor only locked categories and short description in that scenario. Should qa test the rule-consistent behaviour (pair cleared unless the editor touched pairs) and report AC2 text as inconsistent, or does the owner intend pairs to be protected too?
- OQ-5 `product_count` of a group: dev implemented distinct count (differs from the spec's "sum"). Accept distinct?
- OQ-6 Frontend branch has uncommitted edits (ListingPage/ListingView/tools). Execution waits for the dev to commit them; is the intended test target the committed HEAD ac496e2 or the new commit?
