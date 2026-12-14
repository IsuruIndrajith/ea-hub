# STATUS - 2026-12-image-name-notes

Request: fill `note:` in `{{supplied_images}}` from the Spatie media `name` (empty when unnamed), sanitise `|`/newlines; switch substitute() to strtr().
Pipeline: E (content pipeline change), shortened: spec given in 00-request.md -> dev-backend -> qa -> reviewer -> GATE 3.
Repo: ea-hub. Branch: feat/image-name-notes (off dev-test bd3ce4f). Worktree: D:/EA_FOREX/Development/Top10EA.com/ea-hub-inn
Current step: GATE 3 (awaiting human merge decision)
Fix cycles: 0/3

## Acceptance criteria
| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | Named image -> `note: <trimmed name>`, rest of line unchanged | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 2 | Unnamed image (name empty or == original file base name) -> empty note | PASS (tests only; never fires for real Filament uploads, see log) | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 3 | `|` and newlines stripped from note | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 4 | `{{set_file_screenshots}}` format unchanged (it is bare URLs) | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 5 | substitute() uses strtr(); `{{ea_specs}}` inside vendor_description passes through literally | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 6 | Full php artisan test green, pint --test clean | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |
| 7 | No migrations, prompt/DB edits, ea-store/frontend, CLAUDE.md changes | PASS | handoffs/02-qa.md, handoffs/03-reviewer.md |

## Decision log
- 2026-12-14: Spec supplied in full by caller; treated as approved spec. GATE 3 remains with the human.
- {{set_file_screenshots}} is bare URLs in substitute() -> leave unchanged (per request).
- dev-backend 01: 164 passed/1 skipped (with STORE_API_URL set), pint pass.
- qa 02: PASS all 7; 166 passed/1 skipped (805 assertions), orchestrator re-ran: same, pint pass. CheckoutFieldsTest fails without STORE_API_URL env; predates branch (reasoned from code, not run on dev-test).
- Finding: Filament stores file_name = hashName(), name = original base name, so AC2 rule never fires for real uploads; IMG_1234-style names become notes. Follow-up ticket proposed.
- reviewer 03: APPROVE, no must-fix. Nit: inline \stdClass in ImageNameNotesQaTest.php:20.
