# Handoff 01 - dev-backend - 2026-12-set-review-workflow
Status: done (store + hub tests); MIGRATION_PLAN.md proof attached; frontend untouched.
Summary: Set reviews now use the product draft workflow. Product's status logic moved into shared traits
(`HasPublishWorkflow`, `HasWorkflowActions`) and SetReview reuses them. Sync rewritten (external_id required, linked draft,
locks, freeze, 422 when the product is missing). Orphan set reviews attach when their product arrives. Row 4 fix is a separate
artisan command with --dry-run.

Repo / branch / commits (feature/set-review-workflow):
- ea-store-srw: a4ebdba refactor: extract the product status workflow into HasPublishWorkflow and HasWorkflowActions;
  d678c19 feat: draft workflow for set reviews (status, gate, sync freeze, orphan linking, auto-unpublish)
- ea-hub-srw: 9dc3aa4 test: set review send payload, frozen and 422 reporting (+ this docs folder, added with git add -f)

Files changed (store):
- new app/Models/Concerns/HasPublishWorkflow.php, app/Filament/Concerns/HasWorkflowActions.php
- app/Models/Product.php (uses trait; auto-unpublish hook in `updated`), app/Models/SetReview.php (trait, gate, casts)
- app/Filament/Resources/ProductResource/Pages/EditProduct.php (uses HasWorkflowActions, behaviour unchanged)
- app/Filament/Resources/SetReviewResource.php (Toggle removed, status badge + filter, /setting-reviews/ slug column, counters, slug lock, canEdit admin-only)
- app/Filament/Resources/SetReviewResource/Pages/EditSetReview.php (header actions, lock detection, subheading)
- app/Http/Controllers/Api/SetReviewSyncController.php (rewrite), ProductSyncController.php (orphan attach)
- database/migrations/2026_12_07_100000_add_workflow_columns_to_set_reviews.php
- app/Console/Commands/LinkPublishedOrphanSetReviews.php (`set-reviews:link-published-orphans {--dry-run}`)
- tests: new SetReviewWorkflowTest; edited SetReviewContractTest (sync now needs external_id + product) and SlugVersionTest r1
  (unknown external_id now 422 and writes nothing, was 200 with an unlinked new row). No product test was edited.
Files changed (hub): tests/Feature/SetReviewStoreContractTest.php only. No hub code change.

Criteria covered: 1-2 migration + backfill (SQLite test + MariaDB proof); 3 derived flag; 4 transitions/admin-only;
5 gate message and order (plus GATE 1 additions "Linked product not published", "Risk disclaimer"); 6 slug lock + counters;
7 list badge/filter, /setting-reviews/ column; 8 locks + release; 9 public visibility; 10-15 sync; 16 hub tests;
GATE 1: auto-unpublish (product `updated` hook, covers every status path), orphan linking (product sync, also on the frozen path),
row 4 data step. 17 (end to end) is for QA. 18 proven on the DB copy.

Evidence:
- store `php artisan test`: Tests: 281 passed (1541 assertions); `./vendor/bin/pint --test`: {"tool":"pint","result":"passed"}
- hub `STORE_API_URL=https://store.test STORE_API_TOKEN=t php artisan test`: Tests: 1 skipped, 145 passed (678 assertions);
  `./vendor/bin/pint --test`: {"tool":"pint","result":"passed"}
- Migration proof on a throwaway MariaDB copy: see MIGRATION_PLAN.md (before/after, diff, rollback, re-migrate, DB dropped).
  Rows 1-3 unchanged and still 200; row 4 draft with product_id=31, gone from API and sitemap.

Not done / not verified:
- Step 17 end to end through the browser (QA).
- No API_CONTRACT.md: no frontend change; response keeps `is_published`, adds `ignored_fields`, `skipped_locked`, `frozen` only on sync.
- Lock detection for repeaters (set_files, faqs, load_set_steps) compares sorted-key JSON; rows with extra hub-only keys could lock on first save.
- Hub UI text is not changed: the 422 message reaches the editor through the existing failure path (tested).

Risks and follow-ups:
- On deploy the row 4 fix does NOT happen by migrating. Run `php artisan set-reviews:link-published-orphans --dry-run`, then without the flag.
  Until then row 4 stays live and unlinked.
- Migrated rows get `published_at = created_at` (approximation); the slug of every migrated published row is therefore locked in the editor, as for live products.
- Legacy products with `external_id` null make set review sends return 422 until the product page is re-sent.
- SetReviewResource is now admin-only for edit (matches ProductResource); non-admin editors lose edit access to set reviews.
- Auto-unpublish moves in_review set reviews to draft too (as decided at GATE 1).
- The srw worktrees hold uncommitted, gitignored .env files (store: a copy of the dev .env, never migrated; hub: from .env.example). Delete with the worktrees.
- A first attempt at writing MIGRATION_PLAN.md used an unquoted heredoc; it ran harmless shell lines (no DB access, no password) and left two empty stray files, which were removed.

NEEDS: none. (dev-frontend: none, contract unchanged.)
OPEN QUESTIONS: 1. Should row 4 keep `published_at` (2026-12-05 06:07:31) or be cleared so its slug is editable again? Currently kept.

## Fix cycle 1
Store commit b4ae9c7. Fixes (each has a test in SetReviewWorkflowTest):
- B1: ProductResource returns set_review_data null for a set review that is not published (AC9 test extended: draft, in_review; published still shows).
  Note: when no set review row exists the legacy column was already not returned (whenLoaded yields null for a null relation); unchanged.
- M1: lock check `every(fn ($x) => is_scalar($x))`; test saves hub-shaped content (who_should_use array, set_files, faqs, load_set_steps) and locks nothing.
- m1: product-sync slug match only takes orphans with external_id NULL; owned orphans match by their external_id. Test.
- m2: command skips products that already have a set review and orphans owned by another external_id (warning line per skip). Test.
- m3: auto-unpublish also covers a review with no product_id joined by product_slug (original or new slug). Test.
- m4 / M2: new `SetReview::linkTo()` used by the command and the product sync: links, and a published orphan goes to draft with published_at cleared. Tests for both.
- Row 4 now ends with published_at NULL (slug editable). Rows 1-3 keep published_at = created_at.
Evidence: store `php artisan test` 287 passed (1559 assertions), pint --test passed. Hub (STORE_API_URL/TOKEN set) 145 passed, 1 skipped (678 assertions), pint --test passed; no hub change.
GATE 2 proof re-run: MIGRATION_PLAN.md "Fix cycle 1 re-run". Open question 1 above is resolved by item m4.
