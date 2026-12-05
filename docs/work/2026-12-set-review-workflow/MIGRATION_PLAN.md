# MIGRATION_PLAN (GATE 2 proof) - 2026-12-set-review-workflow

Dev-backend, 2026-12-05. Store branch feature/set-review-workflow.

## What changes in the live data
1. Migration `2026_12_07_100000_add_workflow_columns_to_set_reviews`: adds `status` (string 20, default draft, indexed),
   `published_at` (nullable), `external_id` (string 191, nullable, unique), `locked_fields` (json, nullable).
   Backfill: `is_published=1` -> `status=published`, `published_at=created_at`; others stay `draft`.
   `slug`, `product_id`, `product_slug`, `is_published` are not touched. `down()` drops the 4 columns and 2 indexes.
2. Separate, explicit data step (NOT part of the migration): `php artisan set-reviews:link-published-orphans [--dry-run]`.
   For every published set review with `product_id` NULL whose `product_slug` equals an existing product slug: set
   `product_id`, and move it to draft. Generic, no hard-coded id. Dry run lists the rows and writes nothing.
   Order on deploy: migrate, then the command with `--dry-run`, review, then the command without it.

## Method
- Throwaway DB `ea_store_srw_proof` on the local MariaDB 10.4.32, created from `mysqldump ea_store` (read-only dump of the dev DB).
  The dev DB `ea_store` was never migrated or written. The app was pointed at the copy with process env `DB_DATABASE=ea_store_srw_proof`.
- Store served from the srw worktree on 127.0.0.1:9100 (`php -S`, 4 workers), stopped by PID afterwards.
- The copy was dropped at the end (`show databases like 'ea_store%'` returned only `ea_store`).

## BEFORE
```
== product status counts
status	n
draft	2
published	21
== set_reviews
id	slug	is_published	product_id
1	gold-breakout-pro-mt5-settings	1	10
2	hedgehog-mt5-settings	1	15
3	qa-p2fu-ea-a-set	1	24
4	btx-precision-ai-mt5-v2-4-setfiles-settings	1	NULL
== set_reviews status (post-migration only)
== /api/set-reviews slugs
btx-precision-ai-mt5-v2-4-setfiles-settings
qa-p2fu-ea-a-set
hedgehog-mt5-settings
gold-breakout-pro-mt5-settings
== sitemap set_review URLs
['data', 'meta']
/setting-reviews/btx-precision-ai-mt5-v2-4-setfiles-settings
/setting-reviews/gold-breakout-pro-mt5-settings
/setting-reviews/hedgehog-mt5-settings
/setting-reviews/qa-p2fu-ea-a-set
== HTTP of set review pages
gold-breakout-pro-mt5-settings 200
hedgehog-mt5-settings 200
qa-p2fu-ea-a-set 200
btx-precision-ai-mt5-v2-4-setfiles-settings 200
```

## Commands run
```
php artisan migrate --force                              -> 2026_12_07_100000_add_workflow_columns_to_set_reviews DONE
php artisan set-reviews:link-published-orphans --dry-run -> lists row 4 -> product 31 (btx-precision-ai-mt5); "Dry run, would change 1 set review(s)."; row 4 still published / product_id NULL afterwards
php artisan set-reviews:link-published-orphans           -> "Changed 1 set review(s)."
```
Between migrate and the data step (rows 1-4 all published, product_id unchanged, row 4 still an orphan, published_at = created_at):
```
id  slug                                         is_published  status     published_at         product_id
1   gold-breakout-pro-mt5-settings               1             published  2026-11-14 10:30:06  10
2   hedgehog-mt5-settings                        1             published  2026-11-14 10:55:36  15
3   qa-p2fu-ea-a-set                             1             published  2026-12-02 08:45:41  24
4   btx-precision-ai-mt5-v2-4-setfiles-settings  1             published  2026-12-05 06:07:31  NULL
```

## AFTER
```
== product status counts
status	n
draft	2
published	21
== set_reviews
id	slug	is_published	product_id
1	gold-breakout-pro-mt5-settings	1	10
2	hedgehog-mt5-settings	1	15
3	qa-p2fu-ea-a-set	1	24
4	btx-precision-ai-mt5-v2-4-setfiles-settings	0	31
== set_reviews status (post-migration only)
id	status	published_at	external_id
1	published	2026-11-14 10:30:06	NULL
2	published	2026-11-14 10:55:36	NULL
3	published	2026-12-02 08:45:41	NULL
4	draft	2026-12-05 06:07:31	NULL
== /api/set-reviews slugs
qa-p2fu-ea-a-set
hedgehog-mt5-settings
gold-breakout-pro-mt5-settings
== sitemap set_review URLs
['data', 'meta']
/setting-reviews/gold-breakout-pro-mt5-settings
/setting-reviews/hedgehog-mt5-settings
/setting-reviews/qa-p2fu-ea-a-set
== HTTP of set review pages
gold-breakout-pro-mt5-settings 200
hedgehog-mt5-settings 200
qa-p2fu-ea-a-set 200
btx-precision-ai-mt5-v2-4-setfiles-settings 404
```

## Diff (before vs after, raw `diff` output)
```
10c10,15
< 4	btx-precision-ai-mt5-v2-4-setfiles-settings	1	NULL
---
> 4	btx-precision-ai-mt5-v2-4-setfiles-settings	0	31
> id	status	published_at	external_id
> 1	published	2026-11-14 10:30:06	NULL
> 2	published	2026-11-14 10:55:36	NULL
> 3	published	2026-12-02 08:45:41	NULL
> 4	draft	2026-12-05 06:07:31	NULL
12d16
< btx-precision-ai-mt5-v2-4-setfiles-settings                       (row 4 gone from /api/set-reviews)
18d21
< /setting-reviews/btx-precision-ai-mt5-v2-4-setfiles-settings      (row 4 gone from the sitemap)
26c29
< btx-precision-ai-mt5-v2-4-setfiles-settings 200
---
> btx-precision-ai-mt5-v2-4-setfiles-settings 404
```
Result: rows 1-3 published, same slugs, same product_id, pages still 200, sitemap set-review list identical minus row 4.
Row 4: draft, product_id=31, gone from the API and the sitemap, page 404. Product status counts unchanged (draft 2, published 21).
SUPERSEDED by Fix cycle 1 below: row 4's published_at is now cleared.

## Rollback and re-migrate (same copy)
```
migrate:rollback --step=1  -> 2026_12_07_100000_add_workflow_columns_to_set_reviews DONE
columns after rollback: id product_id slug product_slug h1 meta_title meta_description focus_keyword thumbnail_url is_published content created_at updated_at robots og_image
rows after rollback: 1,2,3 is_published=1 product_id 10/15/24; 4 is_published=0 product_id=31 (visibility unchanged by rollback)
migrate                    -> DONE
indexes: set_reviews_external_id_unique (unique), set_reviews_status_index
rows after re-migrate: 1,2,3 published; 4 draft, product_id=31
columns: status varchar(20) NO MUL draft | published_at timestamp YES | external_id varchar(191) YES UNI | locked_fields longtext YES
```
Rolling back does not put row 4 back live (is_published stays 0, product_id stays 31). An admin publishes it in the editor once its content is filled in.

## Also proven by tests (SQLite)
`SetReviewWorkflowTest::test_ac2_migration_backfills_status_and_keeps_urls_and_links` (rollback + migrate with seeded rows) and
`SetReviewWorkflowTest::test_link_published_orphans_command_dry_run_then_real_and_generic`.

## Fix cycle 1 re-run (fresh throwaway copy `ea_store_srw_proof2`, dropped afterwards; dev `ea_store` untouched)
Changes since the first run: the data step (`set-reviews:link-published-orphans`) now goes through `SetReview::linkTo()`, which
sets product_id, moves a published orphan to draft and clears published_at. It also skips products that already have a set
review and orphans owned by another external_id. The product API returns no set_review_data for a non-published set review.
Rows 1-3 keep published_at = created_at. The leftover QA DB `ea_store_srw_qa` did not exist (checked with `show databases like 'ea_store%'`).

Migrate -> `DONE`; dry run listed only row 4 -> product 31 and wrote nothing; real run: "Changed 1 set review(s)."

Before / after for rows 1-4 (is_published, status, published_at, product_id):
```
BEFORE (pre-migration)  1 gold-breakout-pro-mt5-settings 1 -> product 10 | 2 hedgehog-mt5-settings 1 -> 15 | 3 qa-p2fu-ea-a-set 1 -> 24 | 4 btx-...-settings 1 -> NULL
AFTER
1  published  2026-11-14 10:30:06  10
2  published  2026-11-14 10:55:36  15
3  published  2026-12-02 08:45:41  24
4  draft      NULL                 31     (is_published 0)
```
`/api/set-reviews`: 4 slugs before, 3 after (row 4 gone). Sitemap set-review URLs: 4 before, 3 after (row 4 gone). Pages 1-3: 200 before and after; row 4: 200 -> 404.

Product 31 API (`/api/products/btx-precision-ai-mt5`):
```
BEFORE: set_review_slug = btx-precision-ai-mt5-v2-4-setfiles-settings | set_review_data = {specs_table: ..., "not specified in available documentation" ..., suggested_h1: ..., images: [...]}   <- leak
AFTER:  set_review_slug = None | set_review_data = None
```
Rollback (`migrate:rollback --step=1`) -> DONE; columns back to the original 14; rows 1-3 is_published=1, row 4 is_published=0 product_id=31.
Re-migrate -> DONE: 1-3 published with their published_at, row 4 draft, published_at NULL, product_id 31.
Server on :9100 stopped by PID (curl -> 000). DB dropped: `show databases like 'ea_store%'` -> only `ea_store`.
