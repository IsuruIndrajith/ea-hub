# Request (verbatim, relayed by team-lead 2026-12-01)

New feature: Header navigation, EA categories with filtered pages, and Memberships and EA Bundles

Why: Visitors should reach the right kind of EA in one click (by platform, type or
currency pair), and I want to offer Memberships and EA Bundles that include
existing EAs.

Where: All three apps.
- ea-hub: where I create EAs. Needs the category/pair checkboxes and the
  Membership/Bundle management.
- top10ea-backend: receives them from ea-hub, editors can adjust them, and it
  serves them through the public API.
- top10ea-web: the header, the filtered pages and the bundle/membership pages.

## 1. Header menu (exact labels and order)
- All Tools                  (page listing every published EA)
- Currency Pairs (dropdown)  XAUUSD, BTCUSD, EURUSD, GBPUSD, AUDCAD, XAGUSD
- Forex EA (dropdown)        Meta Trader 4, Meta Trader 5
- Forex Indicator (dropdown) MT4 Indicator, MT5 Indicator
- Low Drawdown EA (dropdown) Meta Trader 4, Meta Trader 5
- Myfxbook EA
- Live Signal EA
- Source Code
- Membership                 (page listing memberships)
- EA Bundle                  (page listing bundles)
- Blog (dropdown)            Forex knowledge, EA settings, Backtest review
- Contact Us
- About Us

Header requirements: desktop dropdowns work with mouse AND keyboard; on mobile
a hamburger menu with expandable groups; active item highlighted; the logo
links home; fast and accessible (WCAG 2.2 AA). Every dropdown item is its own
real URL, not a query-string filter.

## 2. Categorising EAs (in ea-hub when creating or editing an EA)
- A checkbox list, grouped, where I tick one or more:
    Forex EA: Meta Trader 4, Meta Trader 5
    Forex Indicator: MT4 Indicator, MT5 Indicator
    Low Drawdown EA: Meta Trader 4, Meta Trader 5
    Myfxbook EA
    Live Signal EA
    Source Code
  An EA can belong to several categories at once.
- A second checkbox list for Currency Pairs: XAUUSD, BTCUSD, EURUSD, GBPUSD,
  AUDCAD, XAGUSD (multi-select).
- Categories and pairs are stored as data (seeded tables), not hard-coded, so I
  can add or rename one later without a code change.
- The selections are sent to top10ea-backend with the EA, editable there, and
  returned by the public API.
- Existing EAs: nothing breaks. They stay uncategorised, still appear under
  All Tools, and I get a Filament bulk action to assign categories to many EAs.

## 3. Filtered pages (frontend)
Each menu item opens its own page showing only the published EAs that match:
- All Tools -> all EAs, with filters and sort
- Each currency pair -> EAs tagged with that pair
- Each category/platform item -> EAs tagged with it
Each page needs: a heading and short intro, breadcrumbs, EA cards using the
existing design (rank, score, platform, price, Buy/Read review), loading, error
and empty states ("No EAs here yet"), pagination, SEO title/meta/canonical, and
a sitemap entry. Unpublished EAs never appear.

## 4. Memberships and EA Bundles (managed in ea-hub)
- ea-hub gets two new resources: Memberships and EA Bundles.
- Fields for each: name, slug, short and long description, image, status
  (draft/published), SEO fields, and a checkout product ID field (same
  bestforextool mechanism as EAs, if that feature exists in the codebase).
  Do NOT invent prices; price is an optional field I fill in.
- I can attach any of the currently available EAs to a membership or bundle
  (multi-select, with search), and reorder them.
- They sync to top10ea-backend (idempotent, same rules as EAs: a re-import must
  not overwrite fields editors changed there) and are served by the public API
  (published only).
- Frontend: the Membership page and the EA Bundle page list them, and each has a
  detail page showing what it includes (the attached EAs, linking to their
  pages) and a Buy button, with affiliate disclosure removed and risk warning kept.

## 5. Blog, Contact Us, About Us
- Contact Us and About Us: static pages with real content placeholders I can
  replace. Contact form only if it can be done safely (spam protection, no
  secrets in the frontend); otherwise show contact details.
- Blog: three category routes (Forex knowledge, EA settings, Backtest review).
  Build a minimal blog (posts with title, slug, category, body, image, SEO,
  published status) managed in the Top10EA backend Filament, unless the pm finds
  one already exists. Confirm this scope at the spec gate.

## Constraints
- Mobile first. Remove the affiliate disclosure and keep risk warning visible. No fake
  urgency or guaranteed-profit wording.
- Do not break existing pages, the API contract, or the ea-hub import. Add new
  fields as optional/backwards compatible.
- Follow the existing design system. Brand is Top10EA only.

## How I want you to work
- This is big. pm should split it into phases, each with its own branch and PR:
  Phase 1 = category/pair data model, ea-hub checkboxes, sync, API, header,
  filtered pages. Phase 2 = Memberships and Bundles. Phase 3 = blog, Contact,
  About. Show me the spec for all phases at GATE 1, then build one phase at a
  time, with qa and reviewer after each.
- pm: put anything unclear under OPEN QUESTIONS instead of guessing. Likely
  ones: exact URL slugs, whether "All Tools" is a page or just a label, blog scope,
  whether bundles and memberships have prices/checkout IDs.
- qa golden path for Phase 1: create "QA Test EA 001" in ea-hub, tick Forex EA
  MT5 + XAUUSD, follow it to the Top10EA backend, publish it, and prove it appears
  on /forex-ea/mt5 and /pairs/xauusd and NOT on /forex-ea/mt4. Then untick,
  re-import, and check the editor's changes are preserved. Also test the header
  with keyboard and at 375px.
- Create branches as usual (feature/<slug> plus per-agent branches). Never touch main.

Also: the uncommitted README.md on ea-hub main — please stash it so agents can work freely.
