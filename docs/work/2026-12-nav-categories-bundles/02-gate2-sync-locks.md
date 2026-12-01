# GATE 2 plan - editor-field locks on product sync (P1-02)

Repo: ea-store. Branch: `feature/2026-12-nav-categories-bundles-backend` (from main).
Verified by orchestrator on 2026-12-01 by reading code.

## What happens today (live data loss)
`ProductSyncController.php:44-79` does `updateOrCreate` with every field. On each ea-hub publish:
| Field editors change in ea-store (`EditProduct.php`) | What sync does today |
|---|---|
| `short_description` (column) | ea-hub never sends the top-level key -> set to null |
| `extended.short_description`, `extended.description_md`, `extended.images` | whole `extended` replaced by ea-hub's copy (hub intro + hub image URLs) |
| `thumbnail_url` | ea-hub never sends it -> set to null |
| `set_review_data` (3 set-review text fields) | ea-hub never sends it -> set to null (not in spec; found now) |

## Proposed change
1. Migration (additive): `products.locked_fields` JSON nullable. No backfill, so every existing product starts unlocked.
2. Lockable keys: `ea_categories`, `currency_pairs`, `short_description` (column + `extended.short_description`), `extended.description_md`, `extended.images`, `thumbnail_url`, `set_review_data`.
3. Lock is set only in `EditProduct::mutateFormDataBeforeSave` (and the new taxonomy tab), only for keys whose value actually differs from the stored value. Opening and saving without edits sets no lock.
4. Sync never writes a locked key. For `extended.*`, the stored sub-key is kept and the rest of `extended` comes from ea-hub. Response adds `skipped_locked: [...]`.
5. Independent of locks: `thumbnail_url`, `short_description`, `set_review_data` are written only when the key is present in the payload (stops the nulling).
6. Never lockable (ea-hub owns): name, version, platform, market, prices, hue, is_active, checkout IDs, legacy `categories`, meta_title/description, features, vendor/myfxbook links.
7. Unlock: "Release to ea-hub" header action on the edit page (choose locked fields, confirm) removes keys; the next publish overwrites them. Edit page shows a "Locked: ..." indicator.
8. Tests (ea-store feature): absent keys untouched; locked key kept and reported; unlocked key overwritten; save-without-change sets no lock; release then sync overwrites; same payload twice gives identical row.

## Behaviour change on live data (what you are approving)
- After deploy, a re-publish from ea-hub no longer nulls thumbnails, short descriptions or set-review text on any product, locked or not.
- Products whose description/images were edited in ea-store BEFORE deploy are not locked (no history to detect it). The first re-publish after deploy still overwrites `extended` for them. Option A (default): accept that. Option B: before deploy, an editor opens and re-saves each such product after a change, or we run a one-off command that locks `extended.description_md` / `extended.images` where the stored value differs from what ea-hub would send (needs ea-hub data; more work).
- Rollback: `down()` drops `locked_fields`; sync code reverts to overwrite-all.

## Questions for the user
1. Approve the plan above?
2. Option A or B for products edited before deploy?
3. Include `set_review_data` as a lockable key and stop nulling it (recommended), or leave it for FU-02?

## Decisions (user, 2026-12-01) - GATE 2 APPROVED
1. Plan approved.
2. Option A: accept the one-time overwrite of pre-deploy editor edits to `extended`.
3. `set_review_data`: OUT of this change. Not lockable, and sync behaviour for it stays as today (FU-02).
   So lockable keys are: `ea_categories`, `currency_pairs`, `short_description`, `extended.description_md`, `extended.images`, `thumbnail_url`; present-only rule applies to `thumbnail_url` and `short_description`.
4. /tools page + 301 from /shop: approved.
5. Affiliate disclosure: removed site-wide; CLAUDE.md trust rule updated by user (risk warning stays near every buy button).
6. ea-store / ea-store-frontend uncommitted files: committed by user, no stash needed.
