# 00 - Request: draft workflow (2026-12-draft-workflow)

Pipeline: pm (short spec, GATE 1) -> dev-backend -> lean qa -> reviewer -> GATE 3. MODE: fast.
Branches: feature/draft-workflow in ea-hub and ea-store, created from fix/2026-12-hub-images-backend
(ea-hub 3a841d3, ea-store 09dfabf). Agent branches: feature/draft-workflow-pm, -backend, -qa.
Read first: docs/work/2026-12-fix-audit/AUDIT.md.

## Request (verbatim)
Rule: ea-hub only GENERATES and DRAFTS. Publishing happens only in the Top10EA
content edit site (top10ea-backend Filament).

1. ea-hub: remove or disable every publish action, button and status. Its statuses
   are limited to: generating, generated (draft), sent.
2. Generation also produces the SEO data as part of the draft: seo_title,
   meta_description and a suggested slug (and any other SEO fields that exist).
3. Sync sends the full draft (content + SEO data) to top10ea-backend. The import
   always lands as the first backend status ("draft"), whatever status the payload
   carries. A payload asking for "published" is ignored and logged, and the import
   token cannot publish.
4. top10ea-backend: the editor opens the draft and edits the content, images and the
   SEO data (with character counters), then moves it draft -> in_review -> approved
   -> published. Publishing is possible only here. Draft cannot jump straight to
   published. Publishing is blocked while seo_title, meta_description or the slug is
   empty, with a clear message.
5. A re-import of the same external_id may update untouched draft fields, but it never
   overwrites fields an editor changed and never changes the status of an in-review,
   approved or published item.
6. Existing published products stay exactly as they are (status and URLs).

Lean checks: generate an EA in ea-hub, confirm no publish option exists; sync it;
confirm it is a draft with SEO data in the backend; edit the SEO title; try to
publish with an empty description (blocked); publish properly; re-import and
confirm the edits and status are kept; send a payload with status=published and
confirm it stays a draft.

## Answers to open questions (user, 2026-12-04)
- Who may publish: **admins only**. Editors edit and move draft -> in_review; only admin approves and publishes.
- ea-hub records currently "published" (and in_review): **map to `sent`**. No change in the backend or on the site.
- Base branch: **build on the hub-images fix branch**; merge that fix first, then this.
