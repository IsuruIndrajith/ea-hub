# 00 - Request: version-free slugs (2026-12-slug-version)

Pipeline: Bug (audit done -> dev-backend [-> dev-frontend if needed] -> lean qa -> reviewer -> GATE 3). MODE: fast.
Branches: fix/slug-version in ea-hub and ea-store, based on feature/draft-workflow-backend
(ea-hub c97aa7a, ea-store db50ff2). Work in worktrees ea-hub-slug / ea-store-slug on fix/slug-version-backend.
Merge order: hub-images fix -> draft-workflow -> slug-version.
Read first: docs/work/2026-12-fix-audit/AUDIT.md, docs/work/2026-12-draft-workflow/00-request.md (GATE 1 decisions).

## Request (verbatim)
Bug: product slugs contain the version, for example
/product/one-shoot-ai-mt5-v616 should be /product/one-shoot-ai-mt5.

1. Slug generation (in the single place the audit found): strip version tokens such
   as v616, V6.16, v1.2.3, "version 6" from the generated slug. Keep the pattern in
   config so I can adjust it. Don't strip numbers that are part of the real name.
   The version itself stays stored as its own field and may be shown on the page.
2. The slug is editable in the content edit site (Filament) while the product is a
   draft, with live validation (lowercase, hyphens, unique) and a preview of the
   full URL. After publishing, editing the slug shows a warning.
3. Slug collisions (two versions of the same EA producing the same slug): never
   overwrite silently. Block with a clear message and a suggestion.
4. Existing published products: do NOT change them automatically. Add an artisan
   command with a --dry-run that lists old slug -> proposed new slug and any
   collisions. After I approve the list, run it for real.
5. Whenever a published slug changes (by the command or by an editor), create a
   301 redirect from the old URL to the new one in the redirects table (create the
   table and the frontend handling if missing, covering EA pages and any
   old-slug links). Canonicals, the sitemap and internal links use the new slug.
   No redirect chains or loops.

Lean checks: a new EA named "One Shoot AI MT5 v616" gets the slug one-shoot-ai-mt5;
the editor can change it in draft; the dry-run output is correct; after applying,
the old URL returns 301 to the new one and the new one returns 200; the sitemap
contains only the new URL.

## Answers (user, 2026-12-04)
- New version of an existing EA: **update the existing product** (same product and URL; version field and
  content update). Under the draft workflow a published/in_review product is frozen, so new content waits
  until an admin moves it back to draft.
- Page title: **keep the version in the title** (SEO title / H1). Only the URL is version-free.
- Base: **on top of draft-workflow**.
