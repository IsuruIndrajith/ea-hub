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
