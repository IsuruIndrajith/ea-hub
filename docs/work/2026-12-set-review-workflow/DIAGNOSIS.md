# DIAGNOSIS: store set_reviews row 4 (BTX Precision AI MT5) is published with product_id NULL

Debugger, 2026-12-05. Read-only: SELECTs on dev `ea_store` / `ea_hub`, logs, git, curl. No code, config or data changed.
All DB and log times are UTC (app timezone UTC). Git and file times are IST (+05:30). 06:07 UTC = 11:37 IST.

## Symptom
- `ea_store.set_reviews` id 4, slug `btx-precision-ai-mt5-v2-4-setfiles-settings`: `is_published=1`, `product_id=NULL`.
- The sync controller creates new rows with `is_published=false`, so something else published it.

## Repro steps
In-memory SQLite, ea-store main @ 580ebdb. Scratch test outside the repo:
`C:\Users\isuru\AppData\Local\Temp\claude\s\914255284959\scratchpad\Row4ReproTest.php`, run with
`php vendor/bin/phpunit <that file>`. It replays the real order of events:
hub sends the set review (no product yet) -> admin saves it in Filament with Published on -> product 31 arrives with
external_id `ea-hub:ea:23` -> hub resends (frozen) -> store renames the product slug.
```
after sync: published=false product_id=NULL
after admin save: published=true
end: published=true product_id=NULL product_slug=btx-precision-ai-mt5 product->setReview=1
.control: published=false product_id=1
.resend unpublished: product_id=1
OK (3 tests, 12 assertions)
```
Result: the bug state is reproduced exactly. It goes away when the product exists first (control), or when the review is
resent while still unpublished.

## Evidence

### Current dev rows
```
ea_store.set_reviews:
4  btx-precision-ai-mt5-v2-4-setfiles-settings  product_id NULL  is_published 1  created 2026-12-05 06:07:31  updated 09:22:29
   product_slug = btx-precision-ai-mt5
   thumbnail_url = /images/eas/btx-precision-ai-mt5-v24-setfiles/set-review/qMsxf5x0....png
ea_store.products:
31 btx-precision-ai-mt5  external_id ea-hub:ea:23  status published  created 07:19:40  published_at/updated 09:24:04
products AUTO_INCREMENT = 32 (no product 32 was ever inserted in dev)
redirects: empty
ea_hub.eas 23: slug btx-precision-ai-mt5-v24-setfiles (created 05:37:57 by hub user 4)
ea_hub.set_reviews 3 (ea 23): created 06:06:25, last_sent_at 09:21:12, last_send_ok NULL,
   "It is already in review or published there; move it back to draft to update it."
ea_hub.product_pages 11 (ea 23): last_sent_at 09:21:05, ok
ea_hub jobs = 0, failed_jobs today = none; hub activity_log today = only "created Ea 23"
```
Note: the request says product 31's slug is `...-v24-setfiles`. It is now `btx-precision-ai-mt5`. The rename is what
bumped row 4's `updated_at` to 09:22:29 (see Q1).

### Store laravel.log, non-`testing` lines after 05:11 UTC
```
06:35:02 local.ERROR Maximum execution time of 30 seconds exceeded {"userId":5,...} at storage/framework/views/322db947...php
         (compiled filament/tables text-column view: user 5 "admin" was browsing the store Filament panel)
07:37:18 product sync: unowned live product claimed by slug {"product_id":27,"external_id":"ea-hub:ea:22"}   <- QA copy DB
07:38:12 Hub image download failed http://127.0.0.1:8005/...                                             <- QA copy DB
07:40:00 set review sync: re-import skipped, set review is published {"set_review_id":4}                 <- QA copy DB
07:43:53 product sync: re-import skipped {"product_id":32,"status":"published"}                           <- QA copy DB
09:21:12 set review sync: re-import skipped, set review is published {"set_review_id":4}                 <- dev (user's send)
```
- There is no line at 06:07:31 (creating a row logs nothing).
- There is no `local` line "set review sync: ignored publish fields" anywhere today, so the hub never sent `is_published`.

### File on disk (Filament upload)
```
2026-12-05 12:06:45 IST (= 06:36:45 UTC)  ea-store/public/images/eas/btx-precision-ai-mt5-v24-setfiles/set-review/qMsxf5x0....png
```
- The hub payload has no `thumbnail_url`. `/images/eas/<product_slug>/set-review/` is the store Filament FileUpload
  directory: `SetReviewResource.php:85`, which uses `$record->product_slug`. `EditSetReview::mutateFormDataBeforeSave`
  then writes `/images/eas/...`.
- So a person saved row 4 in the store Filament edit form at about 06:36:45 UTC, while `product_slug` was still the hub
  slug `btx-precision-ai-mt5-v24-setfiles`. This was 1.5 minutes after user 5's 06:35:02 request in the panel.

### Code in effect (ea-store reflog: main checked out 10:39:34 IST = 05:09 UTC, next change 13:43 IST)
- `SetReviewSyncController` at 3c7aa54:
  - Drops `is_published`, `status` and `published_at` and logs them.
  - Lookup order: `external_id` -> `products.slug` -> `Redirect::claimableBehind`.
  - `$setReview->exists || $setReview->is_published = false;`
  - If the existing row is published, it returns `frozen` with no changes.
- Only one code path in ea-store sets `set_reviews.is_published = true`: `Toggle::make('is_published')` in
  `app/Filament/Resources/SetReviewResource.php:70` (the "SEO & Meta" tab of the edit form). It is not admin-gated.
  No command, seeder or observer writes it (grep of app/, database/seeders, routes).
- `Product::booted()` updated hook, `app/Models/Product.php:186-188`: on a slug change it runs
  `SetReview::where('product_slug', old)->update(['product_slug' => new])`. This builder update also sets `updated_at`.
  It never sets `product_id`.
- `Product::setReview()` (`Product.php:222-224`) is `hasOne(SetReview::class, 'product_slug', 'slug')`. The public
  product API joins on slug, not on `product_id`.
- `ProductSyncController` has no reference to SetReview. A product that arrives after its set review never back-links it.
- Hub at that time (main 2ae3aa9):
  - `PublishSetReviewToStore` payload = `external_id` `ea-hub:ea:23`, `product_slug` = ea slug, with no `is_published`.
    389f29b removed it on 2026-12-04.
  - The old `SyncSetReviewToStore($ea, $sr, true)` job passed `$isPublished` to `run()`, but `run()` ignored it.
  - `jobs` and `failed_jobs` are empty, and the hub log has no non-test lines today.

### Agent runs vs the dev DB
- The ea-send-buttons QA (`ea-hub/docs/work/2026-12-ea-send-buttons/QA_REPORT-2026-12-05.md`) used mysqldump copies
  `ea_hub_send_qa` / `ea_store_send_qa`, with the store on :9005 served from the `ea-store` main folder. That is why its
  lines (07:37-07:43, product 32) appear in `ea-store/storage/logs/laravel.log`.
  - Product 32 does not exist in dev (AUTO_INCREMENT 32).
  - The report says "store review 4 un-published in the copy". So row 4 was already published in dev when the dump was
    taken (after 13:00 IST = 07:30 UTC).
- No commits in any repo between 10:40 and 12:50 IST, so no agent task was running at 06:36 UTC.
- The current dev store sessions for user 5 use a normal Chrome UA, not HeadlessChrome.
- No evidence that any agent wrote to dev `ea_store`.

## Hypotheses (ranked, with result)
1. **A person published it in the store Filament SetReview edit form. CONFIRMED.**
   - The Toggle is the only writer of `true`.
   - The thumbnail upload at 06:36:45 UTC proves a Filament save of row 4. User 5 was active at 06:35:02.
   - The row was already published before the QA dump (~07:30 UTC) and at the 09:21:12 send.
   - The repro switches it on with the form save and off without it.
2. The hub sync set it (old job with publish=true). **REJECTED.**
   - The payload has no `is_published`.
   - The store drops the field and would have logged "ignored publish fields". There is no such `local` line.
   - New rows are forced to false.
   - Hub set_review status is `generated`, not `published`.
3. An agent QA run touched dev `ea_store`. **REJECTED.** QA used dumped copies, and product 32 is absent from dev.
4. The 09:22:29 update was the publish. **REJECTED.**
   - At 07:30 (the dump) and 09:21:12 (frozen) it was already published.
   - 09:22:29 is the `Product` slug-rename hook. It changed `product_slug` to `btx-precision-ai-mt5` and bumped
     `updated_at`.
   - The Filament form has no product_slug field, and no redirect was created because product 31 was not published
     until 09:24:04.

## Confirmed root cause

### Q1: why is_published=1
- An editor/admin turned on "Published (live on /setting-reviews/)" while editing row 4 in the store Filament, around
  06:36 UTC. They also uploaded its thumbnail in that save.
- The sync never published it. The 09:22:29 `updated_at` comes from the product slug rename, not from a publish.
- The workflow gap: the store has a bare `is_published` toggle with no status, no admin-only gate and no audit log. The
  row could go live with no linked product and no record of who did it.

### Q2: why product_id NULL
This is an ordering bug, not slug drift.
- The hub sends `external_id` `ea-hub:ea:23` correctly. At 06:07:31 no product had that external_id or slug: product 31
  was created at 07:19:40. So the lookup found nothing and the row stored `product_id=NULL` with
  `product_slug=<hub slug>`.
- Nothing links it later:
  - `ProductSyncController` does not attach orphan set reviews.
  - The slug-rename hook updates only `product_slug`.
  - Once the row was published, every resend (09:21:12) returns `frozen` before the `fill()` that would set
    `product_id`.
- The repro shows a resend while unpublished links it (`product_id=1`).
- Slug drift alone is handled: the external_id lookup wins, and the rename hook keeps `product_slug` in step.
- The public site still pairs product and review, because `Product::setReview` joins on `product_slug`.

### Q3: is it public
Yes. The store on :9000 and the frontend on :8080 were already running; I did not start or stop them.
```
GET http://127.0.0.1:9000/api/set-reviews/btx-precision-ai-mt5-v2-4-setfiles-settings -> HTTP/1.1 200 OK, data.id 4
GET /api/set-reviews -> includes ('btx-precision-ai-mt5-v2-4-setfiles-settings', True, 'btx-precision-ai-mt5')
GET /api/products/btx-precision-ai-mt5 -> set_review_slug 'btx-precision-ai-mt5-v2-4-setfiles-settings'
GET /api/sitemap -> contains btx-precision-ai-mt5-v2-4-setfiles-settings (robots=index)
GET http://127.0.0.1:8080/setting-reviews/btx-precision-ai-mt5-v2-4-setfiles-settings -> 200,
    <title>BTX Precision AI MT5 Settings - SetFiles Configuration Guide | Top10EA</title>, H1 rendered
    (dev frontend emits noindex,nofollow; the store API sends X-Robots-Tag noindex in dev)
```
- `/blog/$slug` is a different route and does not serve set reviews.
- Much of the content is empty or "not specified" because the hub had no set file data.

## Minimal fix
1. **Data (human decision, not an agent):** if this page should not be live yet, an admin unpublishes row 4 in the
   store Filament, then resends from the hub. Once unpublished, the resend finds row 4 through product 31 and sets
   `product_id=31`. This was proven by the third repro test.
2. **ea-store (dev-backend):** in `ProductSyncController`, after a product is created or matched, attach orphan set
   reviews:
   `SetReview::whereNull('product_id')->where('product_slug', $incomingHubSlug)->update(['product_id' => $p->id, 'product_slug' => $p->slug])`.
   Alternatively, in `SetReviewSyncController`, set `product_id` on a frozen row when it is NULL: this links a
   relationship and does not change content. Either way it is about one line.
3. **ea-store (set-review workflow, this feature):**
   - Replace the bare toggle with the product-style status (draft/in_review/approved/published) and make publishing
     admin-only, as `EditBundle` already does.
   - Block publishing when `product_id` is NULL.
   - Add `published_at` and `published_by` so the next case is traceable.
4. **ea-hub (dev-backend, optional):** disable "Send set review" until the product page has been sent OK, which matches
   the button-state pattern already used for "Generate first".

## Regression tests to add (ea-store)
- Send a set review with no product, then send the product with the same external_id. Assert `set_reviews.product_id`
  equals the product id.
- Publish a set review that has `product_id` NULL. Assert it is refused.
- As an editor (non-admin), the publish control is hidden or rejected.

## Risk of the fix
- Back-linking only sets `product_id` when it is NULL, so there is no content change and no slug or URL change.
- The status migration touches public visibility. Rows 1-4 must map to `published` so nothing goes offline.

## NEEDS
- dev-backend (ea-store): fixes 2-3.
- dev-backend (ea-hub): fix 4.
- Human/admin: decide on row 4 (fix 1).

Side effects of this investigation:
- Running the scratch test appended `testing` lines to `ea-store/storage/logs/laravel.log`.
- The scratch file is outside the repo.
- No servers were started or stopped.
