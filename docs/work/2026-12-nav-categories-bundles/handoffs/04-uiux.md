# Handoff 04 - uiux - 2026-12-nav-categories-bundles (NCB-P1-06)
Status: done (qa to verify independently)
Summary: Config-driven `SiteHeader` (desktop dropdown row + mobile Sheet), presentational `ListingPage` (H1, intro, breadcrumbs, ProductCard grid, `?page=N` pagination, skeleton/error/empty), affiliate line removed, risk line added to BuyButton primary/sticky. Verified with Playwright + axe against a temporary fixtures route (deleted, not committed).

Repo / branch / commits: ea-store-frontend, `feature/2026-12-nav-categories-bundles-ux`
```
ac388b9 feat(ui): config-driven header with mobile menu, ListingPage template, remove affiliate line (NCB-P1-06)
```
(`git log --oneline main..HEAD` shows only this commit.) Nothing committed in ea-hub.

Files changed: src/components/SiteHeader.tsx, src/components/ListingPage.tsx (new), src/config/nav.ts (new), src/components/BuyButton.tsx, src/components/ui/sheet.tsx (close button 44px), src/styles.css (tokens), docs/DESIGN_SYSTEM.md.

## Props for dev-frontend
```ts
// src/config/nav.ts
interface NavChild { label: string; href: string }
interface NavItem { label: string; href?: string /* omit for group parents */; children?: NavChild[]; hidden?: boolean }
export const NAV_ITEMS: NavItem[]   // all 13; P2/P3 five have hidden: true

// SiteHeader (root already renders <SiteHeader />, no change needed)
interface SiteHeaderProps { items?: NavItem[] /* default NAV_ITEMS */; currentPath?: string /* default router pathname */ }

// ListingPage
interface ListingCrumb { label: string; href?: string }          // no href = plain text; last = current page
interface ListingPagination { currentPage: number; lastPage: number; buildHref: (page: number) => string } // page 1 -> no ?page
interface ListingPageProps {
  heading: string; intro?: string | null;     // null -> "Browse the published {heading} reviewed on Top10EA."
  breadcrumbs: ListingCrumb[];                // [{Home,"/"},{Forex EA},{Meta Trader 5}] or [{Home,"/"},{All Tools}]
  products: Product[]; pagination?: ListingPagination;
  state?: "ready" | "loading" | "error";      // ready + products=[] => empty state
  onRetry?: () => void; errorMessage?: string;
}
```
Note: the listing renders its own `<h1>`; ListingPage does not set meta/noindex (dev-frontend P1-08). Hrefs are cast for TanStack `Link` (routes `/tools`, `/pairs/*` etc. do not exist yet; they resolve once P1-07 adds them).

Criteria covered (measured at 1440 Chrome, Playwright + axe, run output in session):
- AC5: Tab order Account, Cart, All Tools ... Source Code; Enter and Space open the dropdown (aria-expanded true), Tab moves into children, Esc closes and focus returns to "Currency Pairs", Enter on BTCUSD navigated to /pairs/btcusd. Focus ring screenshot: header-focus-visible-1440.png.
- AC6: hamburger at 375, Currency Pairs expanded, XAUUSD tapped -> URL /pairs/xauusd, panel closed (count 0). scrollWidth == clientWidth at 320, 375, 768, 1024, 1280, 1440, also with all 13 items visible (13 items wrap to a second line at 1024/1280). Breakpoint: `lg` (1024).
- AC7: labels in order; 16 anchors in DOM while dropdowns closed (children are `hidden`, not unmounted), hrefs exactly per spec section 4 with "/tools" for All Tools, no "?"; logo href "/".
- AC8: on /forex-ea/mt5 only "Meta Trader 5" has aria-current="page"; "Forex EA" trigger is primary-coloured and bold.
- AC9: axe serious/critical = 0 for header closed and open at 375 and 1440; no header target under 24px (all >= 36px; icon buttons and mobile rows 44px).
- AC20: skeleton (8 cards), error (role=alert + "Try again" button), empty ("No EAs here yet" + "Browse All Tools" -> /tools); axe 0 serious/critical on all states at 375 and 1280.
- Listing: 1 H1, breadcrumbs Home linked / group plain text, pagination real `<a href="...?page=N">` with aria-current on current.
- Disclosure: `grep -rn "may earn a commission" src` -> 0 hits. Listing template has no disclosure line, but shows "Trading involves significant risk. Past performance does not guarantee future results." under the grid; BuyButton primary/sticky show "Trading involves risk. Past results do not guarantee future results."; footer risk warning untouched. `rel` attributes untouched.

Evidence (screenshots, all under D:\EA_FOREX\Development\Top10EA.com\ea-hub\docs\work\2026-12-nav-categories-bundles\evidence\):
header-closed-375.png, header-closed-1440.png, header-open-375.png, header-open-375-forexea-expanded.png, header-open-1440.png, header-focus-visible-1440.png, header-all13-1024.png, header-all13-1280.png, header-all13-open-320.png, listing-{ready,loading,error,empty}-{375,1280}.png
Commands:
- `npm run build` -> "built in 3.02s", success.
- `npx tsc --noEmit` (no `typecheck` script exists in package.json): 9 errors, all pre-existing (BuyButtonSticky exactOptionalPropertyTypes, product/setting-reviews `search` params); none in files I touched.
- `npm run lint`: 8000+ errors, all pre-existing `prettier/prettier Delete ␍` (CRLF checkout); zero non-prettier errors, only pre-existing react-refresh warnings. My new files are LF so they will also flag CRLF on this machine.

Not done / not verified:
- Light mode (site is dark only). Screenshots only 375/1280/1440 plus all-13 at 320/1024; 768 verified by overflow check only.
- No committed Playwright spec (Playwright is not a dependency); my script lived in scratchpad. qa should write the real one.
- Active state tested via a 404 route (/forex-ea/mt5 does not exist yet); re-test once P1-07 routes exist.
- Hover-open behaviour checked only by code, not by pointer test.

Risks and follow-ups:
- Desktop nav is a custom disclosure menu, not shadcn `navigation-menu`: Radix emits aria-hidden focusable proxy spans when open, failing axe `aria-hidden-focus` (serious) required by AC9. `ui/navigation-menu` unused.
- Global token changes for AA: `--muted-foreground` L .57 -> .64, `--destructive` L .63 -> .52 (ProductCard discount badge was 3.67:1; ProductCard itself unchanged). Visual drift site-wide is slight.
- BuyButton aria-label changed to "Buy now: {name} on bestforextool.com" (axe label-content-name-mismatch). Any test matching the old label must update.
- Header is now two rows at >= lg (about 108px sticky). Footer still has "Guides"/"Reviews" links to /shop and "Expert Advisors" to /shop; footer not in scope.
- CLAUDE.md trust rule still mentions the disclosure; user decision overrides, human edit pending (already noted in STATUS).
- Pagination uses plain `<a>` (full page load); can be swapped for `Link` by dev-frontend.

NEEDS: dev-frontend: create /tools route (and 301 /shop), category/pair routes, pass breadcrumbs/pagination/state to ListingPage, set noindex on empty, optionally feed `items` from API (set `hidden` for inactive).
OPEN QUESTIONS: none.

## Fix cycle 1 - shared RiskWarning (P1-AC27)
Commit: 2b0d411 (ea-store-frontend, feature/2026-12-nav-categories-bundles-ux).
- New `src/components/RiskWarning.tsx`: exports `RISK_WARNING_TEXT` (footer sentence verbatim, the only copy) and `<RiskWarning className?>` rendering `<p data-testid="risk-warning">`.
- Used in: BuyButton `primary` (below button), `BuyButtonSticky` (inside the sticky bar block, below the row; the BuyButton `sticky` variant itself no longer renders it because its flex-shrink-0 wrapper would overflow), ListingPage directly ABOVE the grid (old line under the grid removed). Footer uses `RISK_WARNING_TEXT` (no testid).
- `grep -rn "risk-warning" src` -> `src/components/RiskWarning.tsx:7: <p data-testid="risk-warning" ...>` (single definition; rendered via `<RiskWarning />` in BuyButton.tsx:47, BuyButtonSticky.tsx, ListingPage.tsx:153).
- `grep -rn "may earn a commission" src` -> 0 matches.
- `npm run build` tail: "built in 1.47s ... You can preview this build using npx vite preview".
- axe + overflow (temporary fixtures route with listing, BuyButton primary, sticky; deleted, not committed): 375: scrollWidth 375/375, 0 serious/critical, 3 risk-warning elements (listing, primary, sticky), listing one precedes the grid. 1280: 1280/1280, 0 serious/critical, risk-warning in listing and primary visible (sticky is lg:hidden). 1440 not re-run (1280 used per screenshot names; 1440 passed in an earlier run before this change only for the header).
- Screenshots refreshed: evidence\listing-ready-375.png, evidence\listing-ready-1280.png.
- Note for qa: product page now has two risk-warning elements on mobile (primary + sticky) plus footer; sticky bar grows ~48px at 375.

## Follow-up: toolbar slot (NCB-P1-06)
Commit: 343b05e on feature/2026-12-nav-categories-bundles-frontend (ea-store-frontend). Files: `ListingPage.tsx` (optional `toolbar?: ReactNode`, rendered between intro and body; the risk warning stays directly above the grid), `ListingView.tsx` (pass-through of `toolbar`, needed because /tools renders ListingPage via ListingView), `routes/tools.tsx` (form + count moved into `toolbar`; logic, params, loader untouched; only layout classes changed: card container, grid 1/2/6 cols, `w-full min-w-0` fields with focus ring). api.ts, loaders and other routes untouched.

Order check (element top in px, 1440): breadcrumb 158, H1 194, intro 246, filter bar 318, risk warning 460, grid 492 -> correct at all 6 widths (320: 97/133/181/301/723/787).
Overflow (scrollWidth - innerWidth): 0 at 320, 375, 768, 1024, 1280, 1440.
Labels: all filter inputs/selects have aria-label (0 unlabeled). Placeholder-only search keeps its aria-label; no visible labels added (selects show their "All ..." value).
Filters: selecting Platform=MT5 -> URL `/tools?platform=MT5`, count "7 products" (14 seeded, alternating MT4/MT5).
axe serious/critical: 0 at 375 and 1440, 0 console errors at all widths. Note: with seed products lacking a checkout id, the card "buy-unavailable" state fails color-contrast (2.27, opacity-50 text, ProductCard, not this change); seed was given a checkout_product_id for the final run. Real products without a buy_url would show that state: flag for ProductCard follow-up.
`npm run build` tail: `built in 1.19s ... nitro Generated .output/nitro.json` (success)
`npx tsc --noEmit | grep -c "error TS"` -> 9 (unchanged)
`npm run lint`: still reports prettier CRLF errors in the touched files (pre-existing style, e.g. ListingView line 35); not fixed.
Screenshots: evidence\p1-06-tools-375.png, evidence\p1-06-tools-1440.png
Data: ea-store (branch untouched) via `php -S 127.0.0.1:9001` on a throwaway sqlite file, 14 products; servers stopped, file deleted, MySQL untouched. Test scripts lived in the session scratchpad (playwright-core + axe-core installed there only).
