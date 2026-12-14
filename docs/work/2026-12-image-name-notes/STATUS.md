# STATUS - 2026-12-image-name-notes

Request: fill `note:` in `{{supplied_images}}` from the Spatie media `name` (empty when unnamed), sanitise `|`/newlines; switch substitute() to strtr().
Pipeline: E (content pipeline change), shortened: spec given in 00-request.md -> dev-backend -> qa -> reviewer -> GATE 3.
Repo: ea-hub. Branch: feat/image-name-notes (off dev-test bd3ce4f). Worktree: D:/EA_FOREX/Development/Top10EA.com/ea-hub-inn
Current step: dev-backend
Fix cycles: 0/3

## Acceptance criteria
| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | Named image -> `note: <trimmed name>`, rest of line unchanged | pending | |
| 2 | Unnamed image (name empty or == original file base name) -> empty note | pending | |
| 3 | `|` and newlines stripped from note | pending | |
| 4 | `{{set_file_screenshots}}` format unchanged (it is bare URLs) | pending | |
| 5 | substitute() uses strtr(); `{{ea_specs}}` inside vendor_description passes through literally | pending | |
| 6 | Full php artisan test green, pint --test clean | pending | |
| 7 | No migrations, prompt/DB edits, ea-store/frontend, CLAUDE.md changes | pending | |

## Decision log
- 2026-12-14: Spec supplied in full by caller; treated as approved spec. GATE 3 remains with the human.
- {{set_file_screenshots}} is bare URLs in substitute() -> leave unchanged (per request).
