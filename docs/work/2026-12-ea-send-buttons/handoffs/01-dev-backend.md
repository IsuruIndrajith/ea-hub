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

## Fix cycle 1
- Store (ea-store-send, branch feature/ea-send-buttons): `HubImageLocalizer` counts `localized` and `failedUrls`; ProductSyncController adds `images: {localized, failed, failed_urls}` (max 20 urls) to the response and calls `set_time_limit(120)`; SetReviewSyncController calls `set_time_limit(120)` (it does not localize images, so no report there). Frozen responses carry no `images` key (hub treats missing as 0).
- Hub: failed images -> warning "Sent, but N image(s) could not be copied to Top10EA. The store still links to the hub copy. Resend after fixing image access." and stored in last_send_message.
- Frozen: title "Not changed in Top10EA", status untouched, `last_send_ok = NULL` (tri-state, means "not changed"); EA page reads "not changed (in review/published) – time".
- m1: status -> sent only if the row's `updated_at` is unchanged since the send started.
- m2: price maxValue 99999999; bookkeeping is inside the try (DB errors become a danger notification).
- m4: EditEa saves the form first (`beforeSend` hook); a validation error stops the send.
- m5: timeout/connection/max-execution errors append "The store may still have saved it; it is safe to resend."; timeouts also append the LOCAL_SETUP.md hint.
- docs/LOCAL_SETUP.md added.
- Not done: m3 (STORE_ADMIN_URL), nits n1-n3.

## Fix cycle 2
- R1: `scripts/local-static-server.php` (router for `php -S`, run from hub root). Serves existing files under public/ from an extension allow-list (php/phtml/phar/dotfiles/unknown -> 404, never executed), `..` and realpath containment, CORS header for `HUB_ADMIN_ORIGIN` (default http://127.0.0.1:8000), answers OPTIONS with 204. Tests: `tests/Unit/LocalStaticServerTest.php` (serve + CORS, preflight, traversal incl. encoded and backslash, .php not served, missing/dir). Also smoke-tested on a real `php -S`: txt 200 + CORS, .php 404, traversal 404, OPTIONS 204.
- R3: LOCAL_SETUP production section now says the store needs read timeout >= 120s (130 suggested) and FPM terminate >= 150s/0. `withHints()` regex includes `HTTP 50[234]`; test `test_gateway_errors_get_the_resend_hint_but_a_422_does_not`.
- R2: chose the doc note, not a store change. `images.url` is a free-text URL typed by editors (TextInput->url() in both ImagesRelationManagers), not generated from APP_URL, so only a human can know it is stale; counting every non-hub-origin URL as failed would also flag legitimate external images. Media uploads are built from APP_URL at send time and are safe.

## Fix cycle 3
- B1: `scripts/local-static-server.php` allowed only realpath(public), so files behind the `public/storage` junction (resolved to storage/app/public) were 404. Now exactly two roots: realpath(public) and realpath(public/storage), the latter only for request paths under `/storage/`. A link in public/ pointing elsewhere (or a second name pointing at the storage folder) stays 404. Extension allow-list still applies to the resolved file.
- Nit: any path segment starting with a dot is refused (`.x.json`, `.hidden/a.png`, `..`).
- Tests (`tests/Unit/LocalStaticServerTest.php`, 8 tests): a real directory link (junction via `mklink /J` on Windows, symlink elsewhere; skipped if it cannot be created) serves a png with 200 + CORS + image/png; a second link name -> 404; a link to an outside folder -> 404; dot segments -> 404.
- Real check: `public/storage` link present, real file in storage/app/public, `php -S 127.0.0.1:8007 scripts/local-static-server.php` -> `curl -I` gave 200, `Content-Type: image/png`, `Access-Control-Allow-Origin: http://127.0.0.1:8000`; `/storage/_cycle3/.env` 404. Server stopped by PID, test file removed.
