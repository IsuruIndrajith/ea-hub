# Handoff 08 - dev-frontend - 2026-12-nav-categories-bundles (NCB-P1-07 + NCB-P1-08)
Status: done (qa to verify independently).
Summary: typed client for taxonomy + paginated/filtered products; `/tools` (server-side filters/sort/pagination); `/shop` is a real SSR 301 keeping the query string; category pages via one lowest-priority splat route `/$` and `/pairs/$pair`; header labels fed from the API with NAV_ITEMS fallback; SEO head (title, description, canonical, og/twitter, noindex when empty); `/sitemap.xml` server route; robots Sitemap line.

Repo / branch: ea-store-frontend, `feature/2026-12-nav-categories-bundles-frontend`
```
$ git log --oneline main..HEAD
ac496e2 feat: sitemap.xml server route and robots Sitemap line; routeTree regenerated (NCB-P1-08)
ac7367f feat: API client, /tools, /shop 301, category and pair listing routes, API-fed header (NCB-P1-07)
2b0d411 fix(ui): shared RiskWarning ... (NCB-P1-06 fix 1)
ac388b9 feat(ui): config-driven header ... (NCB-P1-06)
```
Note: `src/lib/seo.ts` (used by P1-07 routes) is in the P1-07 commit; `routeTree.gen.ts` (generated, includes the sitemap route) is in the P1-08 commit, so P1-07 alone needs one `npm run build` to regenerate it. Nothing committed in ea-hub or ea-store.

Files: new `src/routes/{tools,$,pairs.$pair,sitemap[.]xml}.tsx`, `src/components/ListingView.tsx`, `src/lib/{seo,nav-api}.ts`; changed `src/lib/api.ts`, `src/routes/{shop,__root,index,category.$slug,account,cart,blog.$slug,product.$slug}.tsx`, `src/components/SiteHeader.tsx` (footer links only), `src/test/app-routing.test.tsx`, `public/robots.txt`, `src/routeTree.gen.ts`. uiux components untouched except the footer `to="/shop"` -> `/tools`.

Behaviour
- API client (`api.ts`): `getEaCategories`, `getCurrencyPairs`, `getProductsPage` (always sends `page` and `per_page=24`, so `meta` is present), query options with staleTime; GETs retried twice with backoff on network/5xx.
- `/shop` and `/shop?x` -> 301 `Location: /tools?x` (server route, GET and HEAD).
- Category pages: `/$` finds the category by `path`; unknown/inactive, group parent (has children) -> `notFound()`; `page > last_page` (page>1) -> 404 (also `/pairs/$pair`, `/tools`). Static routes win over `/$` (regression test below).
- Header: root loader builds items with `buildNavItems(NAV_ITEMS, cats, pairs)`; labels/children from the API, items missing from the API hidden, API failure -> seed unchanged.
- Title `{meta_title ?? heading} — Top10EA` (em dash like the other routes; page N adds " - Page N"), description `meta_description ?? intro ?? fallback` clipped to 160, canonical `https://top10ea.com{path}` (page>1 adds `?page=N`; `/tools` with any filter/sort -> `/tools`), `noindex` when `meta.total === 0`.
- Sitemap: `/`, `/tools`, active leaf categories and pairs with product_count>=1, active products, published set reviews; 503 + Retry-After if any API call fails (no partial sitemap).
- Disclosure/risk: `RiskWarning` added above the grid on homepage "Top Expert Advisors" and legacy `/category/$slug` (listing pages already have it). Product-page "related" grid not changed.
- Internal `/shop` links (header footer, home, account, cart, blog, product, category 404) -> `/tools`.

Evidence (live: ea-store branch feature/...-backend on `php -S 127.0.0.1:9001` against a throwaway sqlite file with 26 active MT5/XAUUSD products + 1 inactive MT4 product; frontend built with `VITE_API_URL=http://127.0.0.1:9001`, `node .output/server/index.mjs` on :3100; both stopped and the sqlite file deleted; the MySQL DB was not touched; `artisan serve` ignored the env override, so `php -S` was used)
```
$ npx tsc --noEmit | grep -c "error TS"        -> 9   (same 9 pre-existing; none in new/changed code)
$ npm run build                                 -> built in 2.86s / 1.36s / 962ms (client, ssr, nitro), success
$ eslint on 13 changed files: 503 problems = 501 prettier/prettier (CRLF) + 2 react-refresh warnings
  (ListingView exports helper functions); 0 other errors.
$ npx vitest run                                -> Tests 14 passed (14) (routing regression + buildNavItems)
$ curl -sI /shop                                -> HTTP/1.1 301, location: /tools
$ curl -sI "/shop?platform=MT5&q=gold&page=2"   -> HTTP/1.1 301, location: /tools?platform=MT5&q=gold&page=2
status: /forex-ea/mt9 404, /pairs/abc 404, /forex-ea 404, /pairs 404, /pairs/xauusd?page=999 404,
        /tools?page=999 404, /forex-ea/mt5?page=3 404 (2 pages), /pairs/usdjpy 404, /product/hidden-ea (inactive) 404
        /forex-ea/mt5 200, /forex-ea/mt5?page=2 200, /pairs/xauusd 200, /tools 200, /forex-ea/mt4 (empty) 200,
        /myfxbook-ea 200, /cart 200, /account 200, /product/ea-1 200, /setting-reviews 200, / 200,
        /category/foo 404, /blog/foo 404 (unknown slugs, as before)
/pairs/xauusd         <title>XAUUSD — Top10EA</title>            canonical https://top10ea.com/pairs/xauusd
/pairs/xauusd?page=2  <title>XAUUSD - Page 2 — Top10EA</title>  canonical https://top10ea.com/pairs/xauusd?page=2
/tools?platform=MT5   <title>All Tools — Top10EA</title>        canonical https://top10ea.com/tools
/forex-ea/mt4 (empty) <meta name="robots" content="noindex"/>   canonical https://top10ea.com/forex-ea/mt4
$ curl /sitemap.xml -> 200 application/xml; charset=utf-8; python minidom parse OK, 30 urls; contains /, /tools,
  /forex-ea/mt5, /pairs/xauusd, products ea-1..; no /forex-ea/mt4 (empty), no hidden-ea; grep -c /shop = 0
$ curl /robots.txt | tail -1 -> Sitemap: https://top10ea.com/sitemap.xml
$ SSR HTML of /, /tools, /forex-ea/mt5, /product/ea-1: href="/shop" 0, "may earn a commission" 0
$ grep -rl 'href="/shop"' .output/public | wc -l -> 0 ; grep -rho '"/shop"' .output/public | wc -l -> 0
```
Playwright (msedge, scratch script, not committed): at 375 and 1440 the pages /pairs/xauusd, /forex-ea/mt5?page=2, /tools, empty /forex-ea/mt4, 404: no horizontal overflow, one H1, `risk-warning` count 1 on pages with cards (0 on empty/404); /tools Platform select -> `?platform=MT5` (26 products), search "Gold EA 2" added to it -> `?platform=MT5&q=Gold+EA+2` (8 products, matches API total); on /forex-ea/mt5 the active header link has aria-current. Only console error is the 404 resource of the 404 pages. Screenshots: `evidence\p1-07-{pairs-xauusd,forex-ea-mt5-p2,tools,forex-ea-mt4-empty,404}-{375,1440}.png`, `p1-07-tools-filtered-1440.png`.

Criteria: AC1/AC3 (pages render per API, mt4 excludes the item), AC7/AC8 header hrefs and active state (qa to re-run Playwright), AC14 pages, AC18 pages + sitemap, AC19 (24/page, page 2, breadcrumbs), AC20 (empty/404; error state wired to ListingPage, not exercised against a down API), AC21, AC22, AC23, AC25 frontend part, AC26, AC27 (grep + SSR). 

Frontend rollback and cached 301 (spec P1.11): browsers/crawlers that saw `/shop -> /tools` keep going to `/tools`. If the frontend is reverted, add `/tools` -> `/shop` (a 302/301 server route in the old build, mirroring `src/routes/shop.tsx`) or keep the `/tools` route alive; otherwise cached users hit a 404. Reverting only the redirect (keeping `/tools`) is the safest.

Not done / not verified
- AC20 error state ("Try again") and skeleton were not triggered against a down/slow API; only wired.
- No console/network check for 20 homepage reloads; no existing Playwright suite run (Playwright is not a dependency; `tests/e2e` has no `/shop` references).
- No JSON-LD/BreadcrumbList yet (optional per spec); `product/$slug` related grid has no RiskWarning above it.
- Real-MySQL DB untouched; only sqlite tested. `API_URL` is baked at build time from `.env` (`VITE_API_URL`); the dev env must set it correctly.
- Header API data is cached 5 min per browser session; SSR fetches taxonomy per request (2 extra API calls).

Risks and follow-ups
- On `/tools` the filter form is rendered ABOVE the breadcrumb/H1 because ListingPage has no toolbar slot.
- The `/$` splat returns the root 404 for any unknown path; every request to an unknown path now costs one `/api/ea-categories` call (cached 5 min in-process per request only).
- No new dependencies.

NEEDS: uiux: add an optional `toolbar`/`children` slot to ListingPage (between intro and grid) for the /tools filter form and result count; then dev-frontend moves the form in. Optionally a styled filter bar.
NEEDS: qa: P1-09 Playwright specs for AC5-AC9, AC19-AC23, AC26-AC27 with 25+ seeded EAs.
OPEN QUESTIONS: none.
