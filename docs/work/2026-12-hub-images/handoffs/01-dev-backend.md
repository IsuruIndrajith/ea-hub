# Handoff 01 - dev-backend - 2026-12-hub-images

Branches: fix/2026-12-hub-images-backend in ea-store (3d3a606) and ea-hub (see git log).

## Done
- ea-store `App\Services\HubImageLocalizer` (new): downloads hub images to `ea_images` disk, `{slug}/gallery/hub-<sha1(path)[:16]>.<ext>` (markdown: `{slug}/content/`, thumbnail: `{slug}/thumb/`). Stable name -> re-sync skips download and creates no second file. Allow-list host = `services.hub.url` (env `EA_HUB_URL`, in .env.example, empty = nothing is downloaded). 15s timeout, no redirects, 5 MB max, finfo mime must be png/jpeg/webp/gif. Failure -> warning log, original URL kept, sync continues.
- `ProductSyncController::store`: localizes `extended.images[].url`, `thumbnail_url` (if not locked), markdown images in every string of `extended` and `set_review_data`. Runs before the lock merge, so a locked `extended.images` / `extended.description_md` keeps the editor's stored value.
- Markdown gets ABSOLUTE local URLs (`APP_URL/images/eas/...`) because the frontend renders it; gallery/thumbnail get `/images/eas/...` (API absolutizes).
- `ProductResource::absUrl`: only re-bases absolute URLs whose path starts `/images/`; other absolute URLs are returned untouched.
- `EditProduct`: kept the `hiddenImages` carry-over (still needed for failed downloads), but it no longer appends a hidden row whose URL is already in the saved gallery.
- Command `products:localize-hub-images {--slug=} {--apply}` (dry run default): downloads hub rows, drops rows with identical content (keeps first), drops dead hub rows (404/invalid) only when a local row with same alt_text+section exists, rewrites description_md.
- ea-hub: `Ea::registerMediaConversions` adds `web` (width 1600, non-queued; GD present, `php -m` shows gd). `Ea::storeUrl($media)` returns conversion URL if generated, else original; used in PublishToStore and PublishSetReviewToStore. Existing media not regenerated (they fall back to the original).

## Tests (data used)
ea-store `tests/Feature/HubImageLocalizeTest.php`, Http::fake + Storage::fake('ea_images') with a real 1x1 PNG:
- sync twice -> 2 gallery rows, 3 files (2 gallery + 1 markdown), 3 HTTP downloads total, API URL `https://api.test/images/eas/img-ea/gallery/...`, markdown rewritten, foreign markdown host untouched.
- foreign host not requested; 5MB+1 body, HTML body and 404 rejected; sync returns 201, original URLs kept, no files.
- backfill seeded 3 local + 3 hub rows (hub1 same bytes as local1, hub2/3 404): dry-run leaves 6, --apply leaves 3.
ea-hub `tests/Feature/MediaWebConversionTest.php`: real fake-image upload 2400px -> `web` 1600px URL; pdf (no conversion) -> original.

Results: ea-store `php artisan test` 148 passed before adding nothing else (713 assertions), pint --test passed. ea-hub `php artisan test` 87 passed, 1 skipped (pre-existing), pint --test passed.

## Not verified / risks
- No automated Filament test for AC2/AC4 (gallery hydration, save without changes); the logic is only the small dedupe filter in EditProduct. QA must check in the browser: seed/sync a product, open Edit Product > Gallery, save unchanged, add one image, save.
- Existing hub media only gets the `web` conversion when regenerated (`media-library:regenerate`); not run.
- Relative hub URLs (`/storage/...` without host) are not handled (hub sends absolute).
- Backfill --apply not run on any real DB. Needs `EA_HUB_URL` set in the store env first; run production only with user approval.
- gif is downloaded but the Filament gallery FileUpload only accepts jpeg/png/webp.
- Pint normalised line endings (CRLF->LF) on touched files.

## NEEDS
- Ops: set `EA_HUB_URL=https://ea-hub.top10ea.com` in the store production env (GATE).

## Fix cycle 1
- M1: backfill `--apply` now writes a hub row's file only after the duplicate check passes; test `test_backfill_apply_leaves_no_orphan_file_for_dropped_duplicate` asserts only the original local file remains.
- M2: sync validates `slug` with `alpha_dash:ascii` (422, no HTTP, nothing written); test `test_hostile_slug_is_rejected_with_422`.
- M3: `HubImageLocalizer::isHubUrl` compares scheme + host + port (default 80/443) against `EA_HUB_URL`; test `test_allow_list_requires_same_scheme_host_and_port`.
- Committed QA's `QaHubImagesFilamentTest.php` (4 Livewire EditProduct tests for AC2/AC4) unchanged.
- Results: ea-store `php artisan test` 155 passed (760 assertions); `pint --test` passed. Commit on ea-store branch (see git log).
- Note: `EA_HUB_URL` must include the right scheme/port; http hub on a different scheme is now refused.

## Fix cycle 2
- B1: `tests/report.md` removed from git (hub commit bc31dbd). Nothing in phpunit.xml/composer regenerates it, so no .gitignore entry.
- M1: `web` conversion is now `fit(Fit::Max, 1600, 1600)->keepOriginalImageFormat()`; new test: 800px PNG stays 800px PNG (the 2400px case still gives 1600).
- m1: store downloads moved out of the DB transaction (`ProductSyncController::localizeImages`), `connectTimeout(5)` added; hub `syncProduct` and `syncSetReview` use `timeout(120)`.
- m2: locked `extended.*`/`short_description`/`thumbnail_url` are skipped before download; test `test_locked_fields_are_not_downloaded` (Http::assertNothingSent).
- Results: ea-store 156 passed (763 assertions), ea-hub 88 passed + 1 skipped (385 assertions); pint --test passed in both.

## Fix cycle 3
- N1: `web` conversion is now `fit(Fit::Max, 1600, null)` (width cap only, no upsize, aspect and format kept). Test `test_only_width_is_capped_tall_images_keep_their_height`: 1200x3000 PNG stays 1200x3000 PNG; 2400x6000 becomes 1600x4000 PNG (test raises memory_limit to 1G for the GD bitmaps).
- Results: ea-hub 89 passed, 1 skipped (387 assertions); pint --test passed.
