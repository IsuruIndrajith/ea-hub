# 00 - Request: set review draft workflow (2026-12-set-review-workflow)

Pipeline: debugger (in parallel) + pm (spec, GATE 1) -> dev-backend -> lean qa -> reviewer -> GATE 3.
Branches: feature/set-review-workflow in ea-hub (worktree ../ea-hub-srw) and ea-store (worktree ../ea-store-srw), from main
(ea-hub 574de91, ea-store 580ebdb).

## Request (user, 2026-12-05, verbatim)
"Still there are some issues, the generated set review is not drafted in the ea-store content edit and in the content
edit there is no such a publish workflow for the setting review in the ea-store content edit. I need the same workflow
for the set review publishing like the product page publishing"

## Product workflow to mirror (already on main, see docs/work/2026-12-draft-workflow)
- Store statuses draft -> in_review -> published; backward in_review -> draft, published -> draft (Unpublish).
  Draft cannot jump straight to published. Admins only (no editor/admin split, no approval step).
- Publishing blocked while SEO title, meta description or slug is empty, with a clear message.
- Sync: a new item lands as draft whatever the payload says; publish fields in the payload are ignored and logged.
  Re-import of a draft updates untouched fields only (editor-changed fields are locked); in_review/published are frozen.
- Existing published items stay exactly as they are (status and URLs).
- Hub only generates and drafts; its "Send Set Review to Top10EA" button reports success / not changed / failure.

## Current state (orchestrator, read-only DB check 2026-12-05)
- ea-store `set_reviews` has only `is_published` (bool); no status, no published_at, no external_id, no locked fields.
- Store rows: 1-3 published and linked to products 10, 15, 24. Row 4 `btx-precision-ai-mt5-v2-4-setfiles-settings`
  is_published=1, product_id NULL, created 2026-12-05 06:07:31, updated 09:22:29.
- Store product #31 (the BTX draft) slug is `btx-precision-ai-mt5-v24-setfiles` (external_id ea-hub:ea:23); the hub sends
  product_slug = ea slug, so the set review did not link to it. Hub set_review 3 (EA 23) last send = "not changed" (frozen).
- SetReviewSyncController: lookup external_id -> product slug -> Redirect::claimableBehind; freezes if is_published;
  new rows land is_published=false. So row 4 being published needs a root cause (debugger).
