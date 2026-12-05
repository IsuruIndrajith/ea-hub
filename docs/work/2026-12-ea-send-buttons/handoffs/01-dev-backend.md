# Handoff 01 - dev-backend (2026-12-ea-send-buttons)

Branch: feature/ea-send-buttons (worktree ea-hub-send, from main 2ae3aa9). Store unchanged.

## What changed
- `app/Filament/Resources/Eas/Pages/SendsToStore.php` (trait, used by ViewEa and EditEa): actions `send_product_page` and `send_set_review`.
  - Run synchronously (`set_time_limit(300)`, then PublishToStore / PublishSetReviewToStore directly).
  - Product page action: disabled + tooltip "Generate the product page first" unless status is generated/sent. Form prefilled from last successful send (prices, hue default 60).
  - Set review action: disabled + tooltip when no set review.
  - Success: notification with "Open in Top10EA admin" link `{STORE_API_URL}/admin/products|set-reviews/{data.id}/edit`; warning style with notes when store says `frozen: true` or returns `ignored_fields`. Product page status -> `sent` only on success.
  - Failure: persistent danger notification with the exact message; status unchanged.
- Migration `2026_12_05_200000_add_last_send_to_product_pages_and_set_reviews`: `last_sent_at`, `last_send_ok`, `last_send_message` on both tables; `last_send_price_cents`, `last_send_sale_price_cents`, `last_send_hue` on product_pages (prefill). All nullable.
- Bookkeeping uses `saveQuietly()` because ProductPage/SetReview `updating` hooks would otherwise flip a sent page to generated (or published review to in_review).
- EA View infolist shows "Product page sent to Top10EA" / "Set review sent to Top10EA": "sent ✓ 05 Dec 12:44", "failed – <message> (time)", or "Not sent yet".
- `PublishToStore` no longer sends its own Filament notification for the missing checkout product id (it still throws; the page shows the message once).
- Removed: ViewProductPage send action; ViewSetReview submit_for_review/reject/publish_set_review/unpublish; jobs SyncProductToStore and SyncSetReviewToStore (grep: only those two pages dispatched them).
- Tests: new `tests/Feature/SendButtonsTest.php` (9 tests); DraftWorkflowTest and GoldenPathTest updated (job tests replaced by direct PublishToStore/PublishSetReviewToStore calls, job-only tests deleted, removed-actions test extended to ViewSetReview).

## Evidence
- `php artisan test`: Tests: 1 skipped, 127 passed (573 assertions). (skip is the existing live DeepSeek test)
- `./vendor/bin/pint --test`: {"result":"passed"}
- MariaDB 10.4.32 proof on throwaway copy `ea_hub_send_proof` (mysqldump of ea_hub, 11 product_pages): migrate added the 6+3 nullable columns, rollback removed them, row count 11 before/after, re-migrate OK, DB dropped; `ea_hub` untouched.

## Notes / risks
- Test env needs STORE_API_URL and STORE_API_TOKEN set (uncommitted worktree .env).
- Pint normalised line endings (CRLF->LF) on touched files.
- set_reviews.status untouched; the hub no longer exposes publish actions.
- Not checked: real browser run against a live store; the store admin paths `/admin/products/{id}/edit` and `/admin/set-reviews/{id}/edit` assume default Filament slugs of ea-store resources.

NEEDS: none.
