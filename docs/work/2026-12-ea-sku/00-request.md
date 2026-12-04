# 00 - Request: EA SKU / EA ID (2026-12-ea-sku)

Pipeline: pm (short spec, GATE 1) -> dev-backend -> dev-frontend -> lean qa -> reviewer -> GATE 3. MODE: fast.
Branches: feature/ea-sku (ea-store, ea-hub from fix/slug-version-backend: store 2b0bfeb, hub 8ec475e;
ea-store-frontend from main 41597b0). Worktrees: ea-store-sku, ea-hub-sku (feature/ea-sku-backend),
ea-store-frontend-sku (feature/ea-sku-frontend).
Merge order: admin hotfix -> hub-images -> draft-workflow -> slug-version -> ea-sku.
Read first: docs/work/2026-12-fix-audit/AUDIT.md (question 7), draft-workflow and slug-version 00-request.md.

## Request (verbatim)
Change request: a unique SKU / EA ID for every EA, set in the content
edit site before publishing and stored in the database.

1. Database (top10ea-backend): add `sku` to the EA table: string, unique, indexed,
   nullable (so existing rows keep working). Do not confuse it with the ea-hub
   external_id or the bestforextool checkout product ID. Keep those separate and
   say so in the Filament helper text.
2. Filament: an "EA ID (SKU)" field in the EA form. Format validation (propose one,
   for example T10EA-0001, in the spec; format in config). A "Suggest next ID"
   button that fills the next free number. Editable while draft/in review, locked
   (with an admin override) after publishing. Show it in the table and make it
   searchable.
3. Publish guard: an EA cannot be published without a SKU (config flag, default on).
4. Existing EAs: an artisan command with --dry-run that assigns sequential SKUs
   to existing EAs in creation order. Run for real only after I approve the list.
5. ea-hub import: the SKU is never overwritten by a re-import. ea-hub may pass a
   SKU suggestion, but the editor's value always wins.
6. API: return `sku` in the product resource. Frontend: show "EA ID: <sku>" in the
   key-details area of the product page, and add `sku` to the Product JSON-LD.
   Ask me first if you think showing it publicly is a bad idea.

Lean checks: duplicate SKU is rejected; suggest-next works; publish without SKU is
blocked; the dry-run assigns unique IDs; a re-import keeps the SKU; the API and
the page show it.

## Orchestrator notes
- Public display: not judged a bad idea (no secret); only reveals catalogue size via sequential numbers. Noted to user.
- Context: store has only admins (draft-workflow GATE 1), so "admin override" = an explicit unlock action with a confirmation, not a role difference.

## GATE 1 decisions (user, 2026-12-04) - spec approved with:
- JSON-LD: `offers.sku` (page stays SoftwareApplication; no SKU in JSON-LD when there is no offers block).
- Format final: `T10EA-` + 4-digit zero pad (grows to T10EA-10000+).
- Add a **model-level lock guard**: Product refuses to change a locked SKU except through the explicit "Change EA ID" override path.
- Backfill `--apply` on production waits for the user's approval of the dry-run list (GATE 2).
