# QA_REPORT-P1 - 2026-12-nav-categories-bundles, Phase 1 (NCB-P1-09 step 2)

Author: qa (independent). Date: 2026-12-01. Plan: `TEST_PLAN-P1.md` (approved, answers in STATUS.md "QA gate answers").
Evidence prefix: `evidence\qa-p1-*` (88 files: command outputs, screenshots, Lighthouse summary). Paths below are relative to `evidence\`.

## Overall verdict: FAIL

No blocker. 5 open MAJOR findings (BUG-3, BUG-4, BUG-6, BUG-7, BUG-8) and P1-AC27 fails. The core pipeline (hub tick -> store -> lock/release -> API -> pages -> unpublish) works end to end.

## Code under test and environment
| Item | Value |
|---|---|
| ea-store | `feature/2026-12-nav-categories-bundles-backend` @ fe2005e (not modified) |
| ea-hub worktree | `ea-hub-backend` @ 6588af3, real vendor (not modified) |
| ea-store-frontend | `-qa` branch, base 343b05e. qa commit: **c4e2ab7** (specs only). Built from clean tree, no app change |
| Stack | 3 apps on throwaway **sqlite** files (env override only), ports store 9101 / hub 8101 / web 3101 (production build, `VITE_API_URL=http://127.0.0.1:9101`). Seeded: 26 MT5+XAUUSD, 3 MT4, 1 indicator+EURUSD, 1 inactive, + golden record |
| DB engine for X10 | local server is **MariaDB 10.4.32** (not MySQL 8). Two NEW schemas `ncb_qa_store_<ts>` / `ncb_qa_hub_<ts>` created and dropped |
| Browser | Playwright 1.x, Microsoft Edge channel; axe-core via `@axe-core/playwright` (WCAG 2a/2aa/22aa); Lighthouse 12 on Chrome |
| ENV-1/2 | store and hub resolved to the sqlite scratch files (`qa-p1-ac12-store-sqlite.txt`, `qa-p1-env2.txt`) |
| ENV-3 | real DBs `ea_store` / `ea_hub`: information_schema and exact row counts of all 46 tables **IDENTICAL before and after** (`qa-p1-env3-before.txt`, `qa-p1-env3-after.txt`, `qa-p1-env3-counts-*.txt`, `qa-p1-env3-result.txt`) |
| Test-setup note | the stacks run with `APP_ENV=local`: under `APP_ENV=testing` Livewire uploads fail (`Disk [tmp-for-tests]`), not an app bug. Test user `qa-admin` needed `is_admin` set by SQL (not mass assignable, by design) |

ENV-4..7: categories endpoint 200 with 12 rows; sync 422 with valid token / 401 with bad token; hub -> store GET 200; web bundle points at 127.0.0.1:9101.

## Golden path (user's wording) - one record "QA Test EA 001", slug `qa-test-ea-001-v10`
| Step | Result | Evidence |
|---|---|---|
| G0 hub login: logged-out redirect, wrong password rejected, valid login | PASS | `qa-p1-g0-hub-login.png`, spec `golden-hub` G0 |
| G1 create EA in hub (name, v1.0, MT5, checkout 1261, 1 image) | PASS: hub row id 1, slug `qa-test-ea-001-v10`, media row in `other_result_images` | `qa-p1-g1-g2-hub-db.txt` |
| G2 tick Forex EA > Meta Trader 5 + XAUUSD, reload | PASS: exactly those 2 boxes after reload; pivots `forex-ea-mt5` / `xauusd`; all groups/options of AC10 shown | `qa-p1-g2-hub-form-after-reload.png`, same txt |
| G3 "Publish Product Page" (49.00, active) | PASS: notification "Product Page Published"; store row id 34, `is_active=1`, `locked_fields` NULL, pivots mt5/xauusd, checkout id in DB, absent from public JSON, buy_url built | `qa-p1-g3-store-db.txt`, `qa-p1-g3-hub-published.png` |
| G4 store editor opens "Categories and pairs" | PASS: MT5 + XAUUSD ticked, no Locked indicator | `qa-p1-g4-store-tab.png` |
| G5 API + pages | PASS: `ea_category=forex-ea-mt5` True, `currency_pair=xauusd` True, `forex-ea-mt4` False; DOM card count mt5=1, xauusd=1, mt4=0; in sitemap; zero console errors/failed requests on those pages | `qa-p1-g5-api.txt`, `qa-p1-g5-mt5-card-1440.png`, spec `listing` G5 |
| G6 editor ticks Meta Trader 4 + short description "QA EDITOR TEXT" | PASS with a finding: `locked_fields` = `["ea_categories","short_description","extended.images"]`. Plan expected exactly the first two. Third key and emptied gallery = **BUG-4**. `/forex-ea/mt4` now lists it | `qa-p1-g6-store-db.txt`, `qa-p1-g6-store-locked.png`, `qa-p1-x1-gallery-lost.txt` |
| G7 hub untick both, save, re-publish | PASS (AC2 as corrected): categories stay mt4+mt5 (locked), pairs `[]` (unlocked follow hub), short description kept, 3 locks kept. Replay of the hub payload shape: `skipped_locked = [short_description, extended.images, ea_categories]` | `qa-p1-g7-store-db.txt`, `qa-p1-g7-replay.txt` |
| G8 editor changes preserved | PASS: API `ea_categories` [mt4, mt5], `short_description` "QA EDITOR TEXT"; edit page still shows indicator and both boxes ticked | `qa-p1-g8-store-locked-after-import.png` |
| G9 "Release to ea-hub" on `ea_categories` only, hub re-publish | PASS: `locked_fields` -> `["short_description","extended.images"]`; after re-publish categories `[]`, gone from `/forex-ea/mt4`, `/mt5`, `/pairs/xauusd`; text kept | `qa-p1-g9-state.txt`, `qa-p1-g9-release-modal.png` |
| Store image upload (thumbnail) | PASS: persisted after reload, `thumbnail_url` lock added (exact key), image URL 200, product page renders it, 0 console errors | `qa-p1-g6c-thumb.txt` |
| G10 unpublish (hub, List as active off) | PASS: `is_active=0`; `/api/products/{slug}` 404, absent from list and all filters, `/product/{slug}` 404, absent from `/tools`, 3 listing pages and sitemap; category counts drop | `qa-p1-g10-unpublish.txt` |
| G11 header keyboard + 375 px | PASS (see AC5, AC6, AC9) | `qa-p1-ac5-*.png`, `qa-p1-ac6-*.png` |

Golden path limit: the hub-hosted gallery image URL is rewritten by the store resource to the store host and returns **403** there (the file lives on the hub disk; pre-existing `absUrl`, unchanged in the diff). Image reachability was proven with a store-side thumbnail upload instead. See BUG-4.

## Acceptance criteria
| AC | Result | Evidence / note |
|---|---|---|
| AC1 | PASS | golden path G1-G5 |
| AC2 | PASS | G6-G8 as corrected (unlocked pairs follow hub = `[]`). Extra lock key = BUG-4. Pest: both repos green |
| AC3 | PASS | G7 (pair cleared), X2 (unlocked categories cleared by hub `[]`); `qa-p1-x2-n5.txt` |
| AC4 | PASS | G9 |
| AC5 | PASS | spec `header` AC5: tab stops = the 8 top-level items in order, Enter and Space open, Esc closes and focus returns to trigger, Shift+Tab, Enter on child navigates, tabbing out closes the menu, focus ring = 2px ring box-shadow, hover opens with a real pointer. Observation: after Enter on a child link the dropdown stays open (`aria-expanded=true`), minor. `qa-p1-ac5-focus-ring-1440.png` |
| AC6 | PASS | 375: hamburger, Esc returns focus, 30 Tabs never leave the panel, expand Currency Pairs, XAUUSD -> `/pairs/xauusd`, panel closed. No horizontal overflow at 320/375/768/1024/1280/1440 on `/`, `/tools`, `/forex-ea/mt5`, a product page, menu open too |
| AC7 | PASS | exact 8 labels/order, children text/order, 16 anchors, no `?`, no `/shop`, hidden P2/P3 items absent, logo `/` |
| AC8 | PASS | exactly one `aria-current` per page (Meta Trader 5 / All Tools / XAUUSD / Myfxbook EA), group trigger styled, none on a product page |
| AC9 | PASS | header axe: 0 violations at 375/1440 closed and open; all header targets >= 24x24 |
| AC10 | PASS | `qa-p1-g2-hub-form-before-save.png` (groups and options exact), `EaTaxonomyTest` green |
| AC11 | PASS | store rename visible in the header (SSR, fresh request; 5 min client cache not waited), USDJPY added in store and hub admin UI, hub checkbox appears, `/pairs/usdjpy` 200 `noindex`; Pest. Observation: new pair has sort_order 0 so it lists FIRST in the header dropdown. `qa-p1-ac11-ac24.txt`, `qa-p1-ac11-live.txt` |
| AC12 | PASS | sqlite both repos, and MariaDB: 12 cats / 6 pairs, 2nd migrate no-op. Rename-not-reverted proven by Pest only (migration does not re-run). `qa-p1-ac12-*.txt`, `qa-p1-x10-*.txt` |
| AC13 | PASS | real stack: A unlocked, B locked, C not in store, editor role, Source Code + EURUSD, Add: notification exactly "1 updated / 1 not in store / 1 kept by editor / 0 failed"; hub pivots on all 3; store A updated, B categories kept but pair applied. `qa-p1-ac13-bulk.txt`, `qa-p1-ac13-bulk-notification.png` |
| AC14 | PASS (limited) | schema rolled back to pre-taxonomy, 2 legacy products + legacy category inserted, then migrate: still in API and detail 200, legacy `categories` intact, on no new page, `locked_fields NOT NULL` = 0. Byte diff of the JSON against a `main` store was NOT done. `qa-p1-ac14-legacy.txt` |
| AC15 | PASS | absent keys leave pivots untouched (curl) + Pest trio. `set_review_data` same-as-main diff not done |
| AC16 | PASS | same payload twice: row + pivots + locks identical; `qa-p1-ac15-16-x11-n3.txt` |
| AC17 | PASS | no params `{data}` only, all keys; paging; `per_page=1000` -> 48; `page=abc`, `per_page=0/-5/abc`, `page=-1/1e9` -> 200. Array params still 500: see BUG-3 (N6) |
| AC18 | PASS | inactive product absent from API under 5 filters, detail 404, `/product/x` 404, sitemap, `/tools`; counts exclude it |
| AC19 | PASS | one H1, breadcrumb Home (link) > Forex EA (plain text) > Meta Trader 5, 24 cards on p1, `?page=2` link, page 2 has `total-24` cards |
| AC20 | PASS (with BUG-6) | empty leaf: message + `/tools` link + `noindex`; slow API 3 s: skeleton shown; API aborted: error state with "Try again", recovers when API is back; `/forex-ea/mt9`, `/pairs/abc`, `?page=999`, `/forex-ea`, `/pairs` all 404. SSR with the store DOWN: see BUG-6 |
| AC21 | PASS | distinct titles, canonical exact incl. `?page=2`, `/tools?...` canonical `/tools`, one canonical per page, `noindex` only when empty/zero result, desc <= 160 (48-122). Observations: page 1 and 2 share the same description; `/forex-ea/mt4` and `/low-drawdown-ea/mt4` have identical `<title>` and H1 ("Meta Trader 4") = duplicate titles (minor SEO). `qa-p1-ac20-21-26-http.txt` |
| AC22 | PASS | 200 `application/xml`, well-formed, 40 urls, contains `/`, `/tools`, mt4 (non-empty), mt5, xauusd; excludes empty pair, group page, inactive product, unpublished golden record; no `/shop`; robots ends with Sitemap line; store down -> 503 + `Retry-After: 300` |
| AC23 | PASS (BUG-2 minor) | URL and result count equal API `meta.total` for platform, pair, q, sort; combo; page reset on filter change; default sort popular; order H1 < filters < risk < grid. Changing two filters faster than the loader loses the first (BUG-2) |
| AC24 | PASS | both Filament forms show a clear message for slug `tools` and path `tools/x`; valid USDJPY accepted; Pest |
| AC25 | PASS (baseline-equal) | store 88 passed, hub 64 passed 1 skipped (pre-existing sqlite driver guard), pint passed both, build ok, vitest 14 passed, tsc 9 errors **identical set to main**, lint: 0 non-prettier errors (prettier 7335 vs 8322 on main, all CRLF noise). 20 reloads: 0 first-party errors; homepage has a third-party console error every load (BUG-5). ForexEA360: 0 hits in the 3 diffs, SSR HTML, built output; pre-existing hit in store admin brand (BUG-9) |
| AC26 | PASS | `/shop` 301 `Location: /tools`, query preserved in order, `%20`/`%26` preserved, empty `?`, `/shop/`, HEAD; `-L` ends 200; 0 `href="/shop"` in SSR of 7 pages, built output and src |
| AC27 | **FAIL** | no "may earn a commission"/"affiliate" text anywhere (SSR + rendered body, 5 pages x 2 viewports); `rel="sponsored noopener noreferrer"`; footer risk text equals component text; listing pages have 1 risk warning above the grid; product primary + sticky have their own. **FAIL: product page "Related products" grid has 4 Buy buttons with no risk warning near them (BUG-7)** |

## Risk tests X*
| ID | Result | Evidence / note |
|---|---|---|
| X1 gallery/lock on first save | FAIL (BUG-4) | `qa-p1-x1-gallery-lost.txt` |
| X2 re-publish with `[]` | PASS as designed, risk confirmed: unlocked product lost its categories and pairs, locked one kept | `qa-p1-x2-n5.txt` |
| X3 unknown paths | PASS | 23 paths: all 404 in 0.5-0.9 s (each costs one API call), reserved files and static routes not shadowed. With store down see BUG-6. `qa-p1-x3-unknown-paths.txt` |
| X4 cached 301 | INFO | the 301 has no `Cache-Control` header (heuristic browser caching only); rollback caveat in spec P1.11 stands. Browser cache not exercised |
| X5 sticky bar | FAIL (BUG-8) | 375 and 320: bar 125 px high, risk text not clipped, axe 0, but covers the footer |
| X6 header height | PASS | 110 px at 1024/1100/1280/1440, no overflow, sticky header does not cover the first focused content element (top 158 >= header 110). The all-13-items state was NOT tested |
| X7 distinct group count | PASS | group 2, mt4 1, mt5 2 (sum would be 3); inactive product and inactive category excluded |
| X8 down/slow API | PASS client, FAIL server | BUG-6 |
| X9 20 reloads | PASS first-party, see BUG-5 | `/`, `/tools`, `/forex-ea/mt5` x 375/1440, 21 loads each: 0 pageerror, 0 console error, 0 hydration warning, 0 first-party failed or >=400. Homepage: 21/21 loads show a 404 from `www.mql5.com` widget (third party). `qa-p1-x9-classified.txt` |
| X10 MariaDB | PASS | migrate twice; store 39 tests (Taxonomy, SyncLock, FilamentLock) and hub 11 tests (EaTaxonomy, AssignBulk) green on MariaDB. Not run on real MySQL 8 |
| X11 slug collisions | PASS | group, `tools`, `shop`, uppercase, underscore, 200 chars -> 422; no 500 |
| X12 group slug filter | PASS | `{"data":[]}` 200 |
| X13 short_description lock | PASS | column and `extended.short_description` both kept (G7 replay) |
| X14 bulk edge cases | PARTIAL | covered by Pest; real UI run only for AC13 mix. Wrong store token, 100 EAs, no-slug EA not run live |
| X15 locks via UI | PASS | description/gallery via Pest; live: categories+short desc, thumbnail -> exact keys; save with no change -> no lock (Pest `test_save_without_changes...`; UI save-without-change spec S6b written, not run) |
| X16 cookie collision | PASS | one browser, both panels logged in: cookies `ncb_qa_hub_session`, `ncb_qa_store_session`; logging out of the hub leaves the store session. `qa-p1-x16-cookies.txt` |

## Negative, security, resilience
| ID | Result | Evidence / note |
|---|---|---|
| N1 auth | PASS | missing, wrong, empty bearer, token in query -> 401 `{"message":"Unauthorized."}`; `qa-p1-n1-n2.txt` |
| N2 taxonomy endpoint | PARTIAL / FAIL | 404, non-array, uppercase, XSS slug, group, reserved -> 422/404 as contract, nothing written. **101 slugs accepted (contract max 100)**: BUG-1 |
| N3 duplicate/concurrent | PASS | 5 parallel syncs: 4x200 + 1x201, 1 product row, 1 cat pivot, 1 pair pivot (sqlite only) |
| N4 XSS | PASS | payload in name, meta, short/long description, features, vendor_url on `/tools`, listing, product page: escaped, 0 injected elements, 0 dialogs, 0 raw tags in SSR. `javascript:` vendor_url is neutralised by React (throwing stub href). Header-label XSS via store admin not run |
| N5 huge payloads | PASS | 10k name 422; 2 MB `description_md` 201 in 1.7 s; 5000 slugs accepted (BUG-1) |
| N6 invalid public input | FAIL (BUG-3) | `sort=;drop`, `q=%00`, 5 KB q, SQL string fine; `ea_category[]=x`, `currency_pair[]`, `q[]`, `platform[]` -> HTTP 500 |
| N7 missing image | PASS (partial) | card with dead thumbnail renders, 0 console errors, no overflow; the gradient fallback is for cards without image |
| N8 case/slash | PASS | `/pairs/XAUUSD`, `/forex-ea/MT5` 404; trailing slash 307 to canonical; no duplicate 200 |
| N9 permissions | PASS | hub editor 403 on categories/pairs/users (list and create), admin 200; store editor 403 on create (list visible, no create/delete buttons); logged-out redirect on both panels. `qa-p1-n9-permissions.txt` |
| N10 two editors | FINDING (BUG-10) | A saves text, B's stale form saves a thumbnail: A's text is overwritten with null while the `short_description` lock stays. `qa-p1-n10-two-editors.txt` |
| N11 queue | PASS | worker stopped: job stays in `jobs`, store unchanged (404); worker started: store updated, ProductPage published; store down: 3 attempts then `failed_jobs` row (ConnectException) and ProductPage back to in_review; after store is back `queue:retry all` succeeds, 1 product row, no duplicate. Hub UI notification on failure not exercised. `qa-p1-n11-queue-*.txt` |
| N12 backend empty/slow/down | PASS client | header falls back to seed labels, listing error state; SSR see BUG-6 |
| N13 forced failure | PASS | pivot table renamed on a scratch copy: sync -> 500 and the product row unchanged (name/version/price) = rolled back. `qa-p1-n13.txt` |
| N14 static pages | PASS | `/cart`, `/account`, `/setting-reviews`, `/category/forex-ea` 200; `/category/foo`, `/blog/foo` 404 |

## Frontend global
| ID | Result | Evidence |
|---|---|---|
| FE1 screenshots 375/1440 | PASS (visual: manual) | `qa-p1-fe1-*-375.png`, `qa-p1-ac19-mt5-1440.png`, `qa-p1-ac23-tools-filtered-1440.png`; no overflow on 7 pages |
| FE2 keyboard listing/filters | PARTIAL | header covered; pagination and filter form tab order not scripted |
| FE3 axe, 8 pages x 2 viewports | PASS except `/cart` | 0 serious/critical on `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, empty, 404, product, both viewports. `/cart`: `link-in-text-block` serious (the "Browse EAs" link, only the href changed in this branch, so pre-existing) |
| FE4 Lighthouse (prod build, localhost) | recorded | `qa-p1-lighthouse-summary.txt`: home mobile perf 38 / a11y 98 / BP 79 / SEO 100; home desktop 51/98/78/100; product mobile 44/100/100/92; product desktop 50/100/100/92. CLS 0.32-0.55 and LCP 3.4-17.9 s are high (unminified local serve, no compression); no threshold in spec. Home best-practices 78 likely the mql5 widget |
| FE5 ForexEA360 | PASS for the branch | 0 in the 3 diffs, SSR, `.output`; pre-existing `ForexEA360 — Content` in store admin brand (BUG-9) |
| FE7 urgency/guarantee wording | not scripted | headings and fallbacks seen in screenshots contain none; risk text quotes "does not guarantee" |
| FE8 console/network | PASS first-party | see X9 |
| FE9 JSON-LD | N/A | not in P1 |
| FE10 brand | PASS | header "Top10EA", titles end "- Top10EA" |

## Bugs found
| ID | Severity | Title | Repro | Expected vs actual |
|---|---|---|---|---|
| BUG-3 | **major** | Public API returns 500 on array query params | `curl "http://127.0.0.1:9101/api/products?ea_category[]=x"` (same for `currency_pair[]`, `q[]`, `platform[]`); web: `curl -s -o /dev/null -w %{http_code} "http://127.0.0.1:3101/tools?q[]=x"` | expected 200/422 or ignored; actual 500 "Array to string conversion" at `ProductController.php:22`. Unauthenticated, trivially scriptable. `qa-p1-bug3-array-params.txt` |
| BUG-4 | **major** | First store save with an unrelated change drops the hub gallery and locks `extended.images` | publish EA with hub image; store editor ticks Meta Trader 4 and edits short description only; save | expected locks `[ea_categories, short_description]`, gallery untouched; actual locks also `extended.images`, API `extended.images` = `[]` (hub image lost, hub can no longer restore it). Root: Filament FileUpload only hydrates files on the `ea_images` disk (flagged by dev, pre-existing mechanism, now also locking). Related, pre-existing: store rewrites any image host to its own (`absUrl`) so a hub-hosted image URL is 403 on the store |
| BUG-6 | **major** | Store API down: every SSR page takes ~10.8 s; unknown paths return 500 instead of 404 | stop the store, `curl -w "%{http_code} %{time_total}" http://127.0.0.1:3101/nope` and `/account` | main (same store down): `/nope` 404 in 0.004 s, `/account` 200 in 0.014 s. Branch: `/nope` 500 in 10.8 s, `/account` 200 in 10.8 s, `/`, `/tools`, listing 500 after 10.8 s (error markup with "Try again" is rendered but status is 500). Plan limit ~3 s. Root loader retries (2x with backoff) block every route; bots hitting unknown paths tie up workers. `qa-p1-x8-store-down-ssr.txt`, `qa-p1-x8-main-baseline-store-down.txt` |
| BUG-7 | **major** | Risk warning missing near Buy buttons in "Related products" on the product page (AC27) | open `/product/qa-baseline-mt5-01`, count `[data-testid=buy-button]` per section | expected a risk warning near each Buy button; actual 4 related-card Buy buttons in a section without `risk-warning` (dev handoff 08 listed it as not done). `qa-p1-cart-axe-and-product-buy.txt` |
| BUG-8 | **major** | Mobile sticky Buy bar (125 px) permanently covers the product page footer | 375x700, `/product/{slug}`, scroll to bottom | expected last content reachable; actual footer links row and copyright are hidden under the bar (no bottom padding). `qa-p1-x5-sticky-375.png` |
| BUG-1 | minor | Slug list not capped at 100 on sync and taxonomy endpoints | POST 101 or 5000 slugs in `ea_categories` | contract says max 100 (422); actual 200/201 and 5000 inactive categories created. `qa-p1-bug-taxonomy-max100.txt` |
| BUG-2 | minor | `/tools` filters: stale state drops an earlier filter | delay the API 2 s, select Platform MT5 then within 300 ms Currency pair XAUUSD | expected both in URL; actual `/tools?currency_pair=xauusd` (platform lost). Script `scripts/qa-probe5.mjs` |
| BUG-5 | minor (pre-existing, third party) | Homepage logs a console error on every load | load `/` | `www.mql5.com/en/market/widget...` answers 404 (21/21 loads); component `Mql5MarketWidget` unchanged by P1. User decision needed whether this counts against the "zero console errors" rule. `qa-p1-x9-classified.txt` |
| BUG-9 | minor (pre-existing) | Store admin brand is "ForexEA360 - Content" | open `http://127.0.0.1:9101/admin` | workspace rule: the old name must never appear; set in `AdminPanelProvider::brandName` on `main` (outside the P1 diff). Screenshot `qa-p1-g4-store-tab.png` |
| BUG-10 | minor | Lost update, no warning, when two editors save the same product | N10 | A's text overwritten with null by B's stale save, lock key remains. Pre-existing Filament behaviour |

Other observations (not counted as bugs): dropdown stays open after keyboard navigation; new pair listed first (sort_order 0); duplicate `<title>`/H1 for same-named leaves of different groups; cards with price = sale price show a "-0%" badge; hub create form starts with an empty required Signals row that blocks saving until deleted; unknown paths cost one API call each (0.5-0.9 s); axe `/cart` violation pre-existing.

## Not verified (and why)
- Hub payload against an OLD store (`main`) and the new frontend against the old API: not run (needs a second store build).
- AC14 JSON diff vs main and AC15 `set_review_data` vs main: not diffed against a main store.
- Real MySQL 8: only MariaDB 10.4 available. Concurrency on MariaDB not run (sqlite only).
- Header with all 13 items; P2/P3 pages; real DeepSeek generation (live smoke test); real checkout or any third-party login.
- Hub UI failure notification when the store is down; X14 live edge cases (wrong store token, 100 EAs, no-slug EA); header-label XSS from store admin; S6b UI save-without-change (spec exists, not executed).
- Browser caching of the 301; JSON-LD (not in P1); FE7 wording grep; pagination/filter-form keyboard order; visual design review (screenshots only).
- Header 5-minute client cache not waited (SSR fetch observed fresh).

## Commits on the -qa branch (ea-store-frontend `feature/2026-12-nav-categories-bundles-qa`)
```
c4e2ab7 test(qa): NCB-P1 Playwright specs and config (golden path, header, listing, trust, probes)
343b05e feat(listing): toolbar slot ...   (base = tested frontend HEAD)
```
Files: `playwright.p1.config.ts`, `tests/e2e/p1/{env.ts,golden-hub,golden-store,header,listing,trust-stability}.spec.ts`, `fixtures/qa-gallery.png`, `scripts/*.mjs`, `README.md`. No `package.json` change; Playwright and axe were installed in a scratch folder outside the repo and are NOT dependencies. Not pushed.

## Cleanup (done)
Servers on 3101, 3102, 8101, 9101, 9102, 9103 stopped (0 listeners, `qa-p1-cleanup-1.txt`); MariaDB schemas `ncb_qa_store_*` and `ncb_qa_hub_*` dropped (`SHOW DATABASES LIKE 'ncb_qa%'` -> 0); scratch folder `_qa_p1`, the `main` worktree, frontend `.output`/`test-results`, hub `public/storage` link, uploaded test images, hub test log removed. ENV-3 identical.

## Re-run after fixes
BUG-3 (curl matrix N6), BUG-4/X1 (G6 lock keys), BUG-6 (store-down timings, `/nope`, `/account`), BUG-7 and BUG-8 (AC27, X5, spec `trust-stability`), BUG-1 (N2 101 slugs), BUG-2 (probe5), AC20, AC25 (build, vitest, tsc diff vs main), X9, and the full golden path (`golden-hub`, `golden-store`, `listing` G5). AC14/AC15 main-diff checks if the user wants them.

---

## Re-run 1 (fix cycle 1) - 2026-12-01

Author: qa (independent). Evidence prefix `evidence\qa-p1r1-*`. Stack as in the first run (throwaway sqlite, store 9101 / hub 8101 / web 3101, production build of the frontend). The golden-path state was reset once by SQL on the throwaway sqlite store (noted at G5); no real DB was touched.

### Re-run verdict: FAIL (6 of 7 fixes verified; BUG-6 is NOT fixed)

### Code under test
| Repo | Branch @ commit |
|---|---|
| ea-store | `feature/2026-12-nav-categories-bundles-backend` @ 3082581 |
| ea-store-frontend | `feature/2026-12-nav-categories-bundles-frontend` @ 62f7ae9. The `-qa` branch is linear on top of it: 020d1ef (specs rebased onto 62f7ae9) and **2c86290** (re-run specs). `git diff 62f7ae9 HEAD --stat -- src` is empty. Only `src/routeTree.gen.ts` is regenerated by the build (uncommitted) |
| ea-hub worktree | `ea-hub-backend` @ 6588af3 (unchanged) |

### Result per requested item
| # | Item | Result | Evidence |
|---|---|---|---|
| 1 | P1-AC27 risk warning near Buy buttons in Related products (BUG-7) | **PASS** | Playwright `trust-stability` AC27 @375 and @1440: 2 passed. Every Buy button on `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd` and the product page has a warning in its section (0 without); the product page now has 3 risk warnings (primary, related, sticky). In Related products the warning sits directly under the heading and above the 4-card grid. `rerun1.spec.ts` AC27 related @375/@1440 passed. No affiliate/commission text. Files: `qa-p1r1-ac27.txt`, `qa-p1r1-ac27-related-1440.png`, `qa-p1r1-ac27-related-375.png`, `qa-p1r1-ac27-product-full-375.png`, `qa-p1r1-ac27-product-full-1440.png`. Observation: small low-contrast text, section-level warning (same pattern as listing pages); first Buy button is about 390-470 px below it |
| 2 | BUG-3 array params | **PASS** (with a note) | `qa-p1r1-bug3-array-params.txt`: 13 array/nested/mixed variants on `/api/products` (`ea_category[]`, `currency_pair[]`, `q[]`, `platform[]`, `sort[]`, `page[]`, `per_page[]`, `[a][b]`, `q[0]&q[1]`, mixed with a valid scalar) all return **200** with the param ignored. No 500. The brief said "4xx": the dev chose ignore-with-200 (handoff 11, open question 1), which I accept as "not 500"; PM may still prefer 422. Scalar still filters (mt5 total 26). Web `/tools?q[]=x`, `ea_category[]`, `currency_pair[]`, `platform[]`, `page[]` -> 200 |
| 3 | BUG-1 cap 100 | **PASS** | `qa-p1r1-bug1-max100.txt`: sync with 100 slugs accepted (201/200); 101 -> 422 "must not have more than 100 items"; 5000 -> 422; taxonomy endpoint 100 -> 200, 101 on each key and on both -> 422. DB after: 0 rows written by rejected calls |
| 4 | BUG-4 first save keeps hub gallery, no `extended.images` lock | **PASS** | `qa-p1r1-g6-store-db.txt`: record with a hub gallery image, editor ticks MT4 and edits short description in the real Filament UI -> `locked_fields` exactly `["ea_categories","short_description"]` (run 1: plus `extended.images`); API `images` count 1, hub URL kept. A real gallery edit still locks: `qa-p1r1-x1b-real-gallery-edit.txt` (product 30: `["extended.images"]`, hub row `127.0.0.1:8101/storage/9/hubimg.png` kept next to the new row). Store Pest 93 passed. Residual, pre-existing and unchanged (minor): the store rewrites hub image URLs to its own host, so they 403 there |
| 5 | BUG-6 store-down SSR | **FAIL** | `qa-p1r1-bug6-store-down.txt`, nothing on :9101, 3 sequential passes plus a parallel pass, stable. FIXED: unknown paths return 404 not 500; `/account` 200 in **0.83 s** (was 10.8 s); `/category/foo` 404 0.82 s; `/robots.txt` 0.003 s; sitemap 503 in 0.01 s. NOT FIXED: `/nope` 404 **7.09 s**, `/zzz/yyy` 404 7.02 s, `/wp-login.php` 404 7.06 s, `/` 500 7.02 s, `/cart` 500 7.05 s, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, `/product/nope`, `/blog/foo`, `/setting-reviews` 500 at 7.0-7.07 s. Before the fix every path took 10.75-10.87 s. Plan limit about 3 s. Main with the store down: `/nope` 404 in 0.004 s, `/account` 0.014 s, `/`, `/cart`, `/setting-reviews` 500 at 7.0-7.3 s. So data pages are now at main parity (7 s) but unknown paths, `/` and `/cart` are held 7 s (unknown paths are 7 s slower than main). Probable cause (inferred, not instrumented): the root `QueryClient` in `src/router.tsx` retries network/5xx errors 3 times (1+2+4 s = 7 s) and the SSR response waits for it although `withCap` returned at 0.8 s. The dev's figures (0.35-0.6 s, `/` 200, `/cart` 200) could NOT be reproduced on the same commit. Node refuses a closed port in 2-79 ms on this host, so it is not a connect delay |
| 6 | BUG-2 `/tools` stale filter | **PASS** | `scripts/qa-probe5.mjs` (Playwright, API delayed 2 s, Platform MT5 then within 300 ms pair XAUUSD): final URL `/tools?platform=MT5&currency_pair=xauusd`, both selects show the values (run 1: `currency_pair=xauusd` only). `qa-p1r1-bug2-probe.txt`. `listing` AC23 also passes. Only the two-quick-changes case was probed |
| 7 | BUG-8 sticky bar vs footer | **PASS** | My own spec `rerun1.spec.ts` (3 passed, `qa-p1r1-bug8.txt`), screenshots `qa-p1r1-bug8-320.png`, `qa-p1r1-bug8-375.png`, `qa-p1r1-bug8-1440.png`. 320: bar 198-323 (125 px, risk text present, not clipped), footer 419-700 fully inside the viewport, 0 of 7 footer links covered (`elementFromPoint`), no horizontal overflow. 375: bar 214-339, footer 435-700, 0 covered. Bar is `position: sticky` and sits at the viewport bottom at the top of the page (still stuck while reading). 1440: bar `display:none`, footer ends at the viewport bottom (900), 0 px blank below it, 0 console errors. Cosmetic: about 96 px gap above the footer at the end of the page |
| 8a | Golden path regression | **PASS** (BUG-4 fixed) | table below |
| 8b | Suites | **PASS** | table below |
| 8c | axe | **PASS** except `/cart` (pre-existing) | `qa-p1r1-axe-run.txt`: `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, `/low-drawdown-ea/mt4` (empty), 404, product, each at 375 and 1440: 0 violations. `/cart` both viewports `link-in-text-block` serious (unchanged, pre-existing). Run summary: 14 passed, 2 failed (both `/cart`) |
| 8d | ENV-3 real DBs untouched | **PASS** | `qa-p1r1-env3-before-counts.txt` vs `qa-p1r1-env3-after-counts.txt`: exact `COUNT(*)` of all 46 tables identical; `information_schema` rows and `update_time` identical (`qa-p1r1-env3-*-info.txt`) |

### 8a Golden path ("QA Test EA 001", slug `qa-test-ea-001-v10`) re-run
| Step | Result | Evidence |
|---|---|---|
| G0-G2 hub login, create, tick Forex EA > MT5 + XAUUSD | PASS (Playwright `golden-hub`; hub row id 1, media row, pivots `forex-ea-mt5` / `xauusd`) | `qa-p1r1-g1-g2-hub-db.txt` |
| G3 hub "Publish Product Page" | PASS: store row 36 `is_active=1`, `locked_fields` NULL, API `ea_categories ["forex-ea-mt5"]`, `currency_pairs ["xauusd"]`, buy_url built, gallery image present | `qa-p1r1-g3-store-db.txt` |
| G5 pages | PASS: DOM cards mt5=1, xauusd=1, mt4=0 (`listing` G5). Note: the first full `listing` run executed after G10, so G5 saw 0,0,0 (order artefact, 7 other tests passed). I re-activated the record by SQL on the throwaway store (is_active=1 plus the 2 pivots) and re-ran the G5 spec: 1 passed | `qa-p1r1-listing-run.txt`, `qa-p1r1-g5-mt5-card-1440.png` |
| G6 editor ticks MT4 + short description | PASS, BUG-4 fixed: locks exactly `["ea_categories","short_description"]`, images 1 | `qa-p1r1-g6-store-db.txt` |
| Store thumbnail upload | PASS: lock `thumbnail_url` added, image URL 200, `/forex-ea/mt5`, `/pairs/xauusd`, product page 200 | `qa-p1r1-g6c-thumb.txt` |
| G7 hub untick + republish | PASS: categories stay mt4+mt5 (locked), pairs `[]`, short description kept, images 1 | `qa-p1r1-g7-store-db.txt` |
| G9 release `ea_categories` + republish | PASS: locks `["short_description"]`, categories `[]`, gone from the mt4/mt5/xauusd filters, text kept | `qa-p1r1-g9-state.txt` |
| G10 unpublish (List as active off) | PASS: `is_active=0`; detail 404; absent from the list under 5 filters, web product 404, `/tools`, listings, sitemap | `qa-p1r1-g10-unpublish.txt` |
| X9 20 reloads | PASS first-party: `/`, `/tools`, `/forex-ea/mt5` at 375/1440, 21 loads each: 0 pageerror, 0 console error, 0 hydration warning, 0 first-party failures. Homepage 21/21 third-party `www.mql5.com` 404 (BUG-5, still observed). A first attempt failed on `fonts.googleapis.com` `ERR_INTERNET_DISCONNECTED`/`ERR_NETWORK_CHANGED` (host network drop during the run); re-run classified first/third party | `qa-p1r1-x9-run.txt`, `qa-p1r1-x9-classified.txt` |
| Header (root loader changed) | PASS: `header.spec.ts` 10 passed (AC5-AC9, X6, hover, overflow 320-1440) | `qa-p1r1-header-run.txt` |

### 8b Suites and baselines
| Check | Result | Evidence |
|---|---|---|
| ea-store `php artisan test` | `Tests: 93 passed (424 assertions)` (was 88) | `qa-p1r1-store-tests.txt` |
| ea-store pint | `{"tool":"pint","result":"passed"}` | same |
| ea-hub worktree `php artisan test` | `Tests: 1 skipped, 64 passed (243 assertions)`; pint `passed` | `qa-p1r1-hub-tests.txt` |
| frontend vitest | `Test Files 2 passed, Tests 17 passed` (was 14) | `qa-p1r1-fe-vitest-tsc.txt` |
| build | `built in 3.37s`, nitro output generated | `qa-p1r1-fe-build.txt` |
| tsc | 9 errors, same set as main (BuyButtonSticky 1, product.$slug 2, setting-reviews.$slug 2, setting-reviews.index 4); no `typecheck` npm script exists | same file, `IDENTICAL_TO_MAIN` |
| lint (`eslint src`) | non-prettier errors 0 on main and on branch; prettier-only (CRLF noise) main 7981, branch 8959 | `qa-p1r1-lint.txt` |

### Status of all P1 acceptance criteria after re-run 1
| AC | Status | Basis |
|---|---|---|
| AC1 | PASS | golden G1-G5 re-run |
| AC2 | PASS | G6-G7 re-run; extra lock key gone |
| AC3 | PASS | G7 pairs cleared (re-run); X2 carried over |
| AC4 | PASS | G9 re-run |
| AC5 | PASS | `header.spec` re-run |
| AC6 | PASS | `header.spec` re-run |
| AC7 | PASS | `header.spec` re-run |
| AC8 | PASS | `header.spec` re-run |
| AC9 | PASS | `header.spec` axe re-run |
| AC10 | PASS | carried over (hub unchanged, 64 passed) |
| AC11 | PASS (carried) | store rename path not touched by the fix diffs; Pest 93. Live rename/USDJPY flow not re-run |
| AC12 | PASS (carried) | migrations unchanged; throwaway migrate ran clean (`qa-p1r1-env-migrate-*.txt`) |
| AC13 | PASS (carried, not re-run live) | hub unchanged; taxonomy endpoint changed only by `max:100` (Pest, BUG-1 curl: 100 accepted) |
| AC14 | PASS (limited, as before) | carried; no main-store JSON diff |
| AC15 | PASS (limited, as before) | carried |
| AC16 | PASS | idempotent repeat syncs re-observed (BUG-1 probe, G7) |
| AC17 | PASS | BUG-3 matrix: scalar filters and paging still work (mt5 total 26) |
| AC18 | PASS | `listing` AC18 passed; G10 |
| AC19 | PASS | `listing` AC19 passed (24 cards, page 2 = 2) |
| AC20 | PASS for client states, **FAIL for SSR with the store down** | skeleton/error/empty/404 pass; unknown paths now 404 not 500 but take 7 s while the store is down (BUG-6 open). Treat as FAIL until BUG-6 is closed |
| AC21 | PASS (carried) | SEO output unchanged; X9 and axe re-run; duplicate-title observation stands |
| AC22 | PASS | sitemap contains/omits the golden record in G5/G10; store down -> 503 in 0.01 s. Full XML structure check not re-run |
| AC23 | PASS | `listing` AC23 + BUG-2 probe |
| AC24 | PASS (carried) | Pest 93 / 64 |
| AC25 | PASS (baseline-equal) | 93 / 64+1 / 17 / build ok / tsc 9 identical / lint non-prettier 0 / pint both |
| AC26 | PASS (carried) | `listing` N8 re-run; `/shop` redirect untouched |
| AC27 | **PASS** | item 1 |

### Bugs after re-run 1
| ID | State |
|---|---|
| BUG-7, BUG-3, BUG-1, BUG-4, BUG-2, BUG-8 | closed (verified above) |
| **BUG-6** | **REOPENED, major.** Store-down SSR 7.0 s (was 10.8 s; main 7 s for data pages, 0.004 s for unknown paths). Repro: stop the store, `curl -s -o /dev/null -w "%{http_code} %{time_total}\n" http://127.0.0.1:3101/nope` -> `404 7.09`; expected under 3 s, ideally under 1 s. Same for `/` and `/cart` (500 at 7.0 s). Suggested direction for dev-frontend: SSR `QueryClient` retry off or at most 1 for the root taxonomy queries so the response is not held after the 0.8 s cap |
| BUG-5, BUG-9, BUG-10 | not in scope (user decision pending). BUG-5 still observed on `/` (21/21) |
| BUG-11 | none new found |

### Not verified in re-run 1
Live DeepSeek smoke test; MariaDB/real MySQL 8 re-run (not requested); AC14/AC15 JSON diffs vs main; old-store rollout order; hung (accept-but-never-answer) API timing; Lighthouse (no change expected); hub UI failure toast; header with 13 items; iOS safe area on a real device; a 4xx variant of BUG-3 (product decision); BUG-2 with three or more rapid filter changes.

### Cleanup (re-run 1)
Servers 3101, 8101, 9101 stopped (0 listeners, `qa-p1r1-cleanup.txt`). No MariaDB schemas created (`SHOW DATABASES LIKE 'ncb_qa%'` -> 0). App repos clean (`git status` shows no changes in ea-store, ea-hub-backend, ea-store-frontend). Scratch folders `_qa_p1r1`, `_qa_wt_fe`, `_qa_wt_main` (sqlite files, logs, worktrees) remain next to the repos for the next re-run.

### Tests to re-run after the BUG-6 fix
Store-down timing matrix (`qa-p1r1-bug6-store-down.txt` paths, incl. `/`, `/cart`, `/nope`), AC20 `listing` specs, X9 and `header.spec` (root loader/QueryClient changed), vitest/tsc/build/lint, ENV-3.

## Re-run 2 (fix cycle 2) - 2026-12-01

Author: qa (independent). Evidence prefix `evidence\qa-p1r2-*`. Fresh throwaway sqlite stacks (store 9101, hub 8101, web 3101), production build of the frontend with `VITE_API_URL=http://127.0.0.1:9101`, so the same build was used store DOWN and store UP.

### Re-run verdict: PASS (BUG-6 fixed; no regression found)

### Code under test
| Repo | Branch @ commit |
|---|---|
| ea-store-frontend | `feature/2026-12-nav-categories-bundles-frontend` @ 2e8a880 (`src/router.tsx` `shouldRetry` false during SSR, `src/test/retry.test.ts`) |
| ea-store | `...-backend` @ 3082581 (unchanged) |
| ea-hub worktree `ea-hub-backend` | @ 6588af3 (unchanged) |
| QA specs | ea-store-frontend `feature/2026-12-nav-categories-bundles-qa` rebased onto 2e8a880: d1e2b84, 339983b, **0916f59** (new `tests/e2e/p1/rerun2.spec.ts`). Not pushed |

### Result per requested item
| # | Item | Result | Evidence |
|---|---|---|---|
| 1 | BUG-6 store DOWN, 16 paths, parallel + 2 sequential passes | **PASS** | `qa-p1r2-bug6-store-down.txt` (0 listeners on 9101). Parallel pass: slowest `/account` 200 0.0135 s, `/tools` 500 0.0134 s; unknown paths `/nope` 404 0.011 s, `/zzz/yyy` 404 0.007 s, `/wp-login.php` 404 0.006 s, `/forex-ea/mt5/x` 404 0.009 s, `/category/foo` 404 0.012 s. Sequential passes 1 and 2: all 0.002-0.011 s. Status codes identical to re-run 1 for all 16 paths (`/`, `/cart`, `/setting-reviews`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, `/product/nope`, `/blog/foo` 500; `/nope`, `/zzz/yyy`, `/wp-login.php`, `/forex-ea/mt5/x`, `/category/foo` 404; `/account` 200; `/robots.txt` 200; `/sitemap.xml` 503). A first cold parallel pass (output garbled by a shell path-conversion issue, not kept) showed 0.16-0.42 s. Before: 7.0-7.1 s (re-run 1), 10.8 s (run 1) |
| 2 | Store UP against the real throwaway ea-store | **PASS** | `qa-p1r2-store-up.txt`: `/` 200 (1.15 s), `/tools` 200, `/tools?platform=MT5` 200, `/forex-ea/mt5` 200 (24 distinct seeded products SSR'd), `/forex-ea/mt4` 200 (0 MT5 names, filter works), `/pairs/xauusd` 200 (24 distinct), `/product/qa-baseline-mt5-01` 200 (title "QA Baseline MT5 01 v1.0 - Top10EA"), `/cart` 200, `/sitemap.xml` 200; `/nope`, `/zzz/yyy`, `/wp-login.php`, `/category/foo`, `/forex-ea/mt5/x`, `/product/nope` 404. 500 sequential GETs (100 each on `/`, `/tools`, `/forex-ea/mt5`, `/pairs/xauusd`, product): 0 non-200 (`qa-p1r2-soak.txt`; max 3.01 s once on `/`, others <= 2.05 s) |
| 3 | Browser still retries transient failures | **PASS** | `rerun2.spec.ts`, `qa-p1r2-retry.txt`: API 503 once on a client-side navigation to `/tools` -> grid renders, no error state, 2 API hits. API 503 always -> error state after 11.3 s with 12 API hits (retries happen; at least 4 expected). 2 passed |
| 4 | AC20 SSR store-down part | **PASS** | item 1; client states (`listing` AC20 skeleton/error/Try again, AC20a empty) passed again |
| 5a | Golden path | **PASS** | run stepwise on a freshly reset stack (`qa-p1r2-golden-path.txt`): G0 login, G1+G2 create + tick MT5/XAUUSD, G3 publish (API `ea_categories ["forex-ea-mt5"]`, `currency_pairs ["xauusd"]`), G5 listing, S0/S4 store login + ticks, S6 editor adds MT4 + short description (API `["forex-ea-mt4","forex-ea-mt5"]`), S6b no-change save, G7 hub untick + republish (categories kept by lock, pairs `[]`), S8 locked indicator and MT4+MT5 still ticked, S9 release `ea_categories`, hub republish -> categories `[]`, AC18, S10 thumbnail upload (passed on retry, see flakes), G10 unpublish -> API detail 404, web product 404, sitemap 0 hits, `/tools` 0 hits, G5 with expected `[0,0,0]`: DOM mt5=0 xauusd=0 mt4=0 |
| 5b | Suites | **PASS** | vitest `Test Files 3 passed, Tests 19 passed`; build ok; tsc 9 errors, same 4 files as main (`qa-p1r2-fe-vitest-tsc.txt`); eslint rule categories `prettier/prettier` and `react-refresh/only-export-components` (warnings: 9 vs 7 on main, the +2 are `ListingView.tsx` from earlier P1 work, not the fix) - no new category (`qa-p1r2-lint.txt`); store `Tests: 93 passed (424 assertions)`, pint passed; hub `Tests: 1 skipped, 64 passed (243 assertions)`, pint passed |
| 5c | Header, listing, AC27, BUG-8, axe | **PASS** | header 10 passed (`qa-p1r2-pw-all.txt`); `listing` AC19, AC20a, AC20, AC23, AC18, N8, 375 passed (`qa-p1r2-pw-rest.txt`); `rerun1` BUG-8 @320/375/1440 and AC27 related @375/1440 passed; `trust-stability` AC27 @375/@1440, X5 passed; axe 14 of 16 pass, the 2 failures are `/cart` `link-in-text-block` (pre-existing, unchanged) |
| 5d | X9 20 reloads | **PASS with note** | 21 loads each: `/forex-ea/mt5` @375/@1440 and `/tools` @1440: 0 issues. `/` @375/@1440: only third-party `www.mql5.com` widget 404/ERR_ABORTED 21/21 (BUG-5, known), 0 first-party. `/tools` @375: first run had 1 first-party SSR 500 plus a client "operation was aborted due to timeout" (store request over the 2.5 s SSR cap while the single-threaded `php -S` store was busy); three re-runs of the same test: 0 issues each. See R1 |
| 5e | ENV-3 real DBs untouched | **PASS** | `qa-p1r2-env3-before-info.txt` vs `-after-info.txt` identical (46 tables, rows and `update_time`); exact `COUNT(*)` of all 46 tables after = identical to the re-run 1 after-snapshot (`qa-p1r2-env3-after-counts.txt` vs `qa-p1r1-env3-after-counts.txt`). The "before" counts file of this run was invalid (CR in table names, kept as `*-INVALID.txt`), so the count baseline is the re-run 1 after-snapshot. Throwaway runs used sqlite env vars for every artisan command (`qa-p1r2-env-migrate-*.txt` show the sqlite path) |
| 6 | AC1-AC27 | see table | below |

### Status of all P1 acceptance criteria after re-run 2
| AC | Status | Basis |
|---|---|---|
| AC1 | PASS | golden G1-G5 re-run |
| AC2 | PASS | S6, S6b, G7, S8 re-run |
| AC3 | PASS | G7 pairs cleared |
| AC4 | PASS | S9 + hub republish: categories `[]`, text kept |
| AC5-AC8 | PASS | `header.spec` 10 passed |
| AC9 | PASS | header axe passed |
| AC10 | PASS (carried) | hub unchanged, 64 passed |
| AC11 | PASS (carried) | store/hub code unchanged, Pest 93/64 |
| AC12 | PASS (carried) | migrations run clean on fresh sqlite |
| AC13 | PASS (carried, not re-run live) | hub unchanged |
| AC14 | PASS (limited, as before) | carried |
| AC15 | PASS (limited, as before) | carried |
| AC16 | PASS | seed script run twice (idempotent, 32 public products), golden republish keeps state |
| AC17 | PASS | scalar filters and paging via listing specs |
| AC18 | PASS | `listing` AC18, G10 |
| AC19 | PASS | `listing` AC19 |
| AC20 | **PASS** (was FAIL for SSR store-down) | items 1, 3, 4 |
| AC21 | PASS (carried) | SEO output unchanged; X9, axe |
| AC22 | PASS | sitemap contains/omits golden record; store down -> 503 in 0.003 s |
| AC23 | PASS | `listing` AC23 |
| AC24 | PASS (carried) | Pest 93 / 64 |
| AC25 | PASS | 93 / 64+1 / 19 / build ok / tsc 9 identical / lint no new category / pint both |
| AC26 | PASS (carried) | `listing` N8 |
| AC27 | PASS | `trust-stability` AC27 and `rerun1` related products |

### Bugs after re-run 2
| ID | State |
|---|---|
| BUG-6 | **closed** (verified, item 1) |
| BUG-1/2/3/4/7/8 | closed (re-run 1) |
| BUG-5, BUG-10 | separate tickets, not counted. BUG-5 still seen on `/` (21/21) |
| BUG-9 | not urgent, not counted |
| BUG-11+ | none |

### Observations and risks (not bugs)
- R1 (minor, trade-off already noted by dev): SSR never retries now, so one store response over 2.5 s (SSR timeout) or a blip returns the 500 error page instead of recovering. Seen once in about 1,500 store-up page loads on a single-threaded dev PHP server; not reproducible in 3 reruns plus 500 sequential GETs. Worth watching on staging with a real PHP-FPM store.
- `/`, `/cart`, `/setting-reviews` still return 500 (not 200) with the store down: main parity, unchanged, open question stays with PM.
- Test-side flakes (not product): G1+G2 failed once while I ran Pest in parallel (timing on the Filament Delete button; passed on a clean run); S10 timed out once at login (`waitForURL`), passed on retry. An earlier all-in-one Playwright run in file order had order artefacts (S8, G5 after G10) because the golden specs are step-wise; I reset the throwaway DBs and re-ran stepwise (`qa-p1r2-golden-aborted-run-contention.txt` is the aborted attempt).

### Not verified in re-run 2
Live DeepSeek smoke test; real MySQL 8; AC14/AC15 JSON diffs vs main; old-store rollout order; hung (accept-but-never-answer) API timing; Lighthouse; a 4xx variant of BUG-3 (product decision: stays 200); store-down timing behind a real reverse proxy/PHP-FPM.

### Cleanup (re-run 2)
Servers stopped: web 3101 (node), hub 8101 (php), store 9101 (php); 0 listeners on 3101/8101/9101. Scratch removed: `_qa_p1r1`, `_qa_p1r2`, worktrees `_qa_wt_fe` and `_qa_wt_main` (`git worktree remove`, then dirs deleted); qa branch kept at 0916f59, unpushed. No MariaDB schemas created. App repos clean (`git status` empty in ea-store, ea-hub-backend, ea-store-frontend).

## Re-check REV-01 (review fix cycle 1) - 2026-12-02

Author: qa (independent). Evidence prefix `evidence\qa-p1rev1-*`. Fresh throwaway stack: real ea-store 3082581 on sqlite (port 9101, migrated by the app's own migrations, 43 products seeded via tinker, all category heading/meta_title null), production build of ea-store-frontend 762dbe7 with `VITE_API_URL=http://127.0.0.1:9101` on 3101. A second build of 2e8a880 on 3102 against the same store was used only for text comparison. Hub not needed (not started).

### Re-check verdict: PASS (REV-01, REV-08, REV-09, REV-10 all fixed; no regression; no new bug)

### Code under test
| Repo | Branch @ commit |
|---|---|
| ea-store-frontend | `feature/2026-12-nav-categories-bundles-frontend` @ 762dbe7 (no edits) |
| ea-store | @ 3082581 (no edits), ea-hub-backend @ 6588af3 (no edits) |
| QA specs | ea-store-frontend `feature/2026-12-nav-categories-bundles-qa` rebased onto 762dbe7: 5e7ca88, 7613de9, f552b5c, new **ced1498** (`tests/e2e/p1/rev1.spec.ts`). Not pushed |

### Result per item
| # | Item | Result | Evidence |
|---|---|---|---|
| 1a | REV-01 SSR title / h1 / description / fallback intro on the real store, seed headings null | **PASS** | `qa-p1rev1-ssr-real-store.txt` (section B). `/forex-ea/mt4` "Forex EA - Meta Trader 4 — Top10EA", `/low-drawdown-ea/mt4` "Low Drawdown EA - Meta Trader 4 — Top10EA", `/forex-ea/mt5` "Forex EA - Meta Trader 5 — Top10EA", `/low-drawdown-ea/mt5` "Low Drawdown EA - Meta Trader 5 — Top10EA": 4 distinct titles; h1 equals the heading (one h1 per page); description and fallback intro are both "Browse the published {heading} reviewed on Top10EA." Before the fix (2e8a880, same store) `/forex-ea/mt4` was "Meta Trader 4 — Top10EA" (`qa-p1rev1-rev09-baseline-titles.txt`) |
| 1b | Top-level leaf keeps its name | **PASS** | `/myfxbook-ea` "Myfxbook EA — Top10EA", h1 "Myfxbook EA"; `/live-signal-ea` "Live Signal EA" |
| 1c | Explicit heading / meta_title / intro win | **PASS** | `qa-p1rev1-ssr-real-store.txt` section A, `qa-p1rev1-ssr-explicit.txt`: `low-drawdown-ea-mt4` heading "Safer MT4 Low Drawdown Robots", meta_title "Custom Meta Title QA", intro "Custom intro QA." -> h1, title "Custom Meta Title QA — Top10EA", description and intro use them. `forex-ea-mt5` with heading only -> title and h1 "Explicit MT5 Heading", fallback intro built from that heading. Untouched `/forex-ea/mt4` still "Forex EA - Meta Trader 4" |
| 1d | Pages list the right products | **PASS** | SSR card counts vs API `meta.total`: mt4 3/3, low-drawdown mt4 2/2, mt5 24 on page 1 of 31 (23 "QA REV1" names + "QA Baseline MT5 01"), low-drawdown mt5 4/4, myfxbook 2/2, pairs/xauusd 24 (page cap), live-signal 0. AC19 spec (24 cards, page 2 = total - 24) passed |
| 1e | New spec `rev1.spec.ts` | **PASS** | 6 passed (`qa-p1rev1-pw-rev1.txt`): exact distinct titles/h1/intro, risk-warning testid count equals text count on 5 paths, axe x4 |
| 2 | REV-08 /tools intro and fallback intro unchanged vs 2e8a880 | **PASS** | `qa-p1rev1-rev08-intro-compare.txt`: `/tools`, `/myfxbook-ea`, `/live-signal-ea`, `/pairs/xauusd` title, h1, intro and description identical between 762dbe7 (3101) and 2e8a880 (3102). `/tools` intro "Browse every published Expert Advisor and trading tool reviewed on Top10EA. Filter by platform, category or currency pair." |
| 3 | REV-09 every risk warning has `data-testid="risk-warning"`, footer included | **PASS** | `qa-p1rev1-rev09-rev10.txt`: on 762dbe7 risk text count equals testid count on `/` 2/2, `/tools` 2/2, `/forex-ea/mt5` 2/2, `/nope` 1/1, `/cart` 1/1; on 2e8a880 the footer had none (2/1, 2/1, 2/1, 1/0, 1/0). AC27 @375 and @1440 passed |
| 4 | REV-10 DESIGN_SYSTEM.md quote equals RISK_WARNING_TEXT | **PASS** | same file: `grep -F` of the exact `RISK_WARNING_TEXT` sentence in `docs/DESIGN_SYSTEM.md` = 1 match; the old wrong sentence = 0 |
| 5a | vitest / build / tsc / lint | **PASS** | vitest `Test Files 4 passed, Tests 22 passed`; build exit 0; tsc 9 errors in the same 4 files as baseline (`qa-p1rev1-fe-vitest-tsc.txt`); eslint rule categories on 762dbe7 and 2e8a880 are the same two, `prettier/prettier` and `react-refresh/only-export-components`, warnings 9 = 9; error totals differ only by CRLF checkout noise (`qa-p1rev1-lint.txt`) |
| 5b | Playwright header + listing + trust (+X5, +axe pages) | **PASS** | `qa-p1rev1-pw-specs.txt`: 34 passed, 2 failed. Both failures are `axe /cart @375` and `@1440` `link-in-text-block`, the pre-existing /cart finding from re-run 2 (not in the 762dbe7 diff). Header 10/10, listing 7/7 (AC19, AC20a, AC20, AC23, AC18, N8, 375), AC27 x2, X5 |
| 5c | BUG-6 store down, 5 paths | **PASS** | `qa-p1rev1-bug6-store-down.txt` (0 listeners on 9101): cold parallel 0.009-0.031 s, warm parallel 0.006-0.017 s, sequential 0.005-0.007 s; status codes same as re-run 2 (`/`, `/forex-ea/mt4`, `/tools`, `/cart` 500; `/nope` 404) |
| 5d | axe `/forex-ea/mt4` and `/tools` at 375 and 1440 | **PASS** | `qa-p1rev1-pw-rev1.txt`: all four `[none]` (0 violations of any impact) |
| 5e | ENV-3 real DBs untouched | **PASS** | `qa-p1rev1-env3-result.txt`: information_schema rows and update_time, and exact COUNT(*) of all 46 tables, identical to the re-run 2 snapshot. Queries were read-only (PDO); no artisan command touched the real DBs |

### Test-data notes (not app bugs)
- The first spec pass on a thin seed gave 3 failures that were all data: AC20a needs `/low-drawdown-ea/mt4` empty (I detached its 2 products for that spec, after capturing item 1), X5 axe landed on the 404 page because `qa-baseline-mt5-01` was missing, and AC9 axe open-menu `color-contrast` hit `buy-unavailable` because seeded products had no `checkout_product_id`. After fixing the data all pass. The AC9 contrast result was identical on 2e8a880.
- `/forex-ea` (group with children) returns 404 on 762dbe7: the group is breadcrumb text only by design. Not changed by this fix.
- The dev's `evidence\rev1-titles.txt` used a stub API. This re-check used the real ea-store, so REV-01 is now verified end to end.

### Bugs
| ID | State |
|---|---|
| BUG-1..4, 6..8 | closed |
| REV-01, 08, 09, 10 | **closed** (verified, items 1-4) |
| BUG-5, BUG-10 | separate tickets, not counted. BUG-9 deferred |
| BUG-11+ | none |

### Overall P1 verdict after re-check: PASS
AC1-AC27 all PASS. AC21 is now clean: the duplicate-title observation is gone, the four sub-category pages have distinct titles. The review verdict was REQUEST CHANGES only for REV-01, now fixed and verified.

Not tested: live DeepSeek, real MySQL app flow, hub (unchanged), Lighthouse, X9 20-reload (not requested, unchanged since re-run 2), store-down behind real PHP-FPM.
Servers started and stopped: node web 3101 and 3102, php store 9101 (0 listeners on 3101/3102/9101/8101 at end). Scratch removed: `_qa_p1rev1`, worktrees `_qa_wt_fe` and `_qa_wt_base` (`git worktree remove`), temporary node_modules junctions. App repos clean (`git status` empty in ea-store, ea-store-frontend, ea-hub-backend).
