# MIGRATION PLAN - 2026-12-draft-workflow (GATE 2 input, nothing below has been run on dev or production DBs)

## What runs
| Repo | Migration | Does |
|---|---|---|
| ea-store | `2026_12_05_100000_add_status_and_external_id_to_products` | adds `products.status` varchar(20) NOT NULL default `draft`, indexed; `products.external_id` varchar(191) NULL, unique. Backfill: `is_active=1` -> `published`, everything else stays `draft`. `slug`, `published_at`, `is_active` are not written. |
| ea-hub | `2026_12_05_100000_map_product_page_status_to_generated_sent` | `product_pages.status`: `draft` -> `generated`; `in_review`, `published` -> `sent`; default becomes `generated`. `set_reviews` is NOT touched (follow-up ticket). |

Note: the ea-store dev DB also has two older pending migrations from the hub-images base branch
(`2026_12_03_200000_add_robots_og_image_to_seo_tables`, `2026_12_03_200100_create_redirects_table`). They run first, in the same `migrate`.

## Proven on a throwaway MariaDB copy (10.4.32, local server)
Copies `ea_store_dw_test` and `ea_hub_dw_test` were created from `mysqldump --single-transaction` of the dev DBs, migrated, rolled back, and dropped.
Dev DBs untouched (`show columns from ea_store.products like 'status'` = no rows).

ea-store, before and after (identical hashes = same slugs, same live slugs, same published_at):
```
BEFORE total=22 live=20 inactive=2 all_slugs=c57dfaca... live_slugs=856fa16b... published_at_hash=09a70908...
AFTER  total=22 live=20 inactive=2 all_slugs=c57dfaca... live_slugs=856fa16b... published_at_hash=09a70908...
       draft=2 (active 0), published=20 (active 20), rows where (status='published') <> (is_active=1): 0
       indexes: products_external_id_unique (Non_unique 0), products_status_index
ROLLBACK (migrate:rollback --step=1) DONE
```
ea-hub dev data had only `draft` 8 / `generated` 2. To exercise the mapping, a copy was set to draft 5 / in_review 2 / published 3, migrated: `generated` 5 / `sent` 5; row count and id hash unchanged. Rollback maps `sent` -> `published`, `generated` -> `draft` (lossy by design).

## Counts queries to run on the real DB before and after
ea-store:
```sql
SELECT count(*) total, sum(is_active=1) live, sum(is_active=0) inactive,
  md5(group_concat(slug ORDER BY id)) all_slugs,
  md5(group_concat(if(is_active=1,slug,'') ORDER BY id)) live_slugs,
  md5(group_concat(ifnull(published_at,'-') ORDER BY id)) published_at_hash FROM products;
-- after only:
SELECT status, count(*), sum(is_active) FROM products GROUP BY status;
SELECT count(*) FROM products WHERE (status='published') <> (is_active=1);   -- must be 0
```
All columns of the first query must be identical before and after. Expected after: published = old live, draft = old inactive.
ea-hub: `SELECT status, count(*) FROM product_pages GROUP BY status;` Expect after: generated = old draft+generated, sent = old in_review+published, total unchanged.

## Backup (run first, both servers)
```
mysqldump --single-transaction -u<user> -p ea_store > ea_store_pre_dw_$(date +%F).sql
mysqldump --single-transaction -u<user> -p ea_hub   > ea_hub_pre_dw_$(date +%F).sql
```

## Rollback
- Code: revert the merge. Visibility is unaffected at every step because `is_active` is kept in sync with `status`.
- ea-store: `php artisan migrate:rollback --step=1` drops `status` and `external_id` (external_id links are lost; re-created by the next hub send via the unowned-slug claim). Anything draft/in_review made after the migration is just `is_active=0` again.
- ea-hub: `php artisan migrate:rollback --step=1` (lossy: every `sent` returns as `published`). Restore the dump for exact prior values.

## Deploy order
1. Merge the hub-images fix (ea-hub + ea-store fix/2026-12-hub-images-backend). This branch is based on it; its pending ea-store migrations (robots/og, redirects) run with this one.
2. Back up. Deploy ea-store (this branch), run `php artisan migrate`, run the counts query, smoke-check a live product URL and the sitemap.
3. Deploy ea-hub, `php artisan migrate`, check counts.
Store first is safe: an old hub that still sends `is_active` is ignored and logged. Hub first is NOT safe: the old store would accept the new payload but products would still be published by the old `is_active` path until the store is upgraded.
After deploy, existing live products have `external_id = NULL`: the first hub re-send claims them by slug (identity only; content of published products is not changed, GATE 1).
