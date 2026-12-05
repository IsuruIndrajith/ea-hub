# 00 - Request: clear send from the EA page (2026-12-ea-send-buttons)

Pipeline: Bug/change (diagnosis done) -> dev-backend -> lean qa -> reviewer -> GATE 3. MODE: fast.
Branch: feature/ea-send-buttons in ea-hub from main 2ae3aa9 (worktree ea-hub-send). Store unchanged unless proven necessary.

## Request (user, verbatim)
"two buttons Send to Top10EA on the EA page sends the product page, set review and set files together and
shows whether it succeeded. Also currently available send to top10EA did not appear in the edit content of
ea store with the drafts, check that and fix."

## Diagnosis (orchestrator, evidence)
- "Send to Top10EA" exists only on the hidden ProductPage View page (ViewProductPage.php:24; ProductPageResource
  `$shouldRegisterNavigation = false`; EditEa "Product Page" button opens the Edit page, which has no send).
- It only dispatches `SyncProductToStore` to the database queue. No `queue:work` was running, so the user's two
  clicks sat in `jobs` (attempts 0, 12:42 and 12:44). After `php artisan queue:work --stop-when-empty` both ran
  (5s, 0.5s) and store product #31 `btx-precision-ai-mt5-v24-setfiles` appeared as draft, external_id ea-hub:ea:23.
- Failures are only in laravel.log (e.g. "Checkout product ID is required before sending."); the user never sees them.
- Set review: "Send Set Review to Top10EA" on ViewEa is synchronous; ViewSetReview still has the old
  Submit for review / Reject / Publish Set Review / Unpublish actions (hub status + queued sync with is_published,
  which the store now ignores).

## Scope agreed
1. EA page (View and Edit header) gets two buttons:
   - "Send Product Page to Top10EA": asks original/sale price (cents) + hue, prefilled from the last send if stored.
   - "Send Set Review to Top10EA": sends the set review including set files/profiles.
2. Both run synchronously (no queue), show a success notification with a link to the store admin edit page of the
   draft, or a danger notification with the exact error. Record last send result per type on the hub
   (time, ok/failed, message) and show it on the EA page.
3. Remove the hidden ProductPage "Send to Top10EA" and the old Set Review page actions
   (submit_for_review, reject, publish_set_review, unpublish). Remove the now-unused queued jobs only if nothing else uses them.
4. Product-page send stays unavailable until the product page is generated; disabled with a reason, not hidden.
