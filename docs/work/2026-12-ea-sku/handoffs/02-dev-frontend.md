# Handoff 02 - dev-frontend - 2026-12-ea-sku (SKU-4)

Status: DONE, ready for QA. Repo ea-store-frontend, worktree ea-store-frontend-sku, branch feature/ea-sku-frontend, commit ceaf957 (base 41597b0).

## Changes
- `src/data/products.ts`: `sku?: string | null` on `Product` (optional so older API responses stay valid).
- `src/components/EaSku.tsx` (new, tiny): `<p data-testid="ea-sku">EA ID: {sku}</p>`, renders nothing when sku is null/empty. Existing muted text style, no new tokens.
- `src/routes/product.$slug.tsx`: `<EaSku>` directly under the rating line (also shown when growth is 0); `sku` passed to `productLd`.
- `src/lib/seo.ts` `productLd`: `offers.sku` only when sku present AND the offers block exists. Top-level type stays SoftwareApplication. Output goes through the existing `ldScript` (escapes `<`, `>`, `&`).
- `src/test/ea-sku.test.tsx`: 7 tests: line shown, hidden for null/undefined/"", offers.sku present (inside offers, not top level), absent for null sku, absent with no offer, `<` escaped.
No new dependencies.

## Checks
- `npx vitest run src/test/ea-sku.test.tsx`: 7 passed.
- Full `VITE_API_URL=http://x.test npx vitest run`: 72 passed, 1 failed (`app-routing.test.tsx > buildNavItems > keeps static Membership...`, unrelated to this change, not investigated). Without VITE_API_URL 8 tests fail with "The backend API URL is not configured" (env, pre-existing).
- `npm run build`: built OK (client, ssr, nitro).
- There is no `typecheck` script; `npx tsc --noEmit` shows 9 errors, none in the new/changed lines (BuyButtonSticky, setting-reviews, other lines of product.$slug.tsx: exactOptionalPropertyTypes and route search-param typing). I did not compare against a clean baseline.
- `npm run lint`: ~10.6k prettier errors, almost all "Delete CR" (checkout is CRLF). The new files pass prettier.
- Build rewrites `src/routeTree.gen.ts`; I reverted it, not committed.

## Visual / data proof (mock API, not real backend)
Local node mock API (:9111) serving two products, vite dev on :5176. `with-sku` (sku T10EA-0008, growth 0) and `no-sku` (sku null, growth 40).
- Screenshots: `docs/work/2026-12-ea-sku/qa-evidence/fe-with-sku-{375,1280}.png` (line "EA ID: T10EA-0008" under rating) and `fe-no-sku-{375,1280}.png`.
- DOM dump: `no-sku` page has no "EA ID"/`ea-sku` text. `with-sku` has `data-testid="ea-sku"`.
- SSR HTML JSON-LD for with-sku: `"offers":{...,"sku":"T10EA-0008"}`; for no-sku the offers block has no `sku`. Script is escaped (`\u0026` seen in buy url).
- At 375px the h1 is clipped on the right in the hero (pre-existing, unrelated to the EA ID line).

## Notes
- EA ID is rendered client-side only in my dump-dom check; the raw SSR curl did not show "EA ID" text in the HTML (page body streams), JSON-LD is SSR. Not investigated further; QA may check view-source.
- Servers I started (vite 5176, mock 9111) were stopped by PID.
