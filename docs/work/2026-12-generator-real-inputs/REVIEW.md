# REVIEW - 2026-12-generator-real-inputs (GRI-REV)

Reviewer: reviewer agent, 2026-12-14. Branch `feat/generator-real-inputs` (worktree ea-hub-gri), diff `dev-test..HEAD` (a9b53d3, 538d74a, 1ed5567, 5de2c0e). Read-only on code.

## Verdict: APPROVE

No blocker or major findings. Three minors and two nits below can go to a follow-up.

## Evidence (commands run)
- `git diff --stat dev-test..HEAD`: 15 files, +598/-12. Code: GenerateEaContent.php, EaForm.php, EaInfolist.php, SetReviewForm.php, Ea.php, one migration. Tests: GeneratorRealInputsTest.php, GeneratorRealInputsQaTest.php, GoldenPathTest.php, DraftWorkflowTest.php. Docs: the work folder.
- `git diff --stat dev-test..HEAD -- database/seeders app/Models/PromptTemplate.php resources`: empty. No changes to PromptTemplate, seeders, ea-store or frontend.
- `php artisan test`: `Tests: 1 skipped, 162 passed (771 assertions)`.
- `./vendor/bin/pint --test`: `{"tool":"pint","result":"passed"}`.
- `grep` in tests: DeepSeekClient is mocked with `$this->mock(...)` (`shouldReceive('chat')->once()` / `shouldNotReceive('chat')`). No `Http::` or live API host in the new tests.
- `grep -r "{{ea_specs}}|{{review_notes}}|{{supplied_contents}}|{{set_file_data}}" database app resources`: found only in `app/Actions/GenerateEaContent.php`. See M3.
- Checked that Filament notifications sanitize the body: `vendor/filament/notifications/src/Notification.php:426` uses `str($body)->sanitizeHtml()`. So a model `error` string shown in the danger notification is not an XSS vector.

## Checklist results
- Placeholder contract: names match exactly at `app/Actions/GenerateEaContent.php:232-238`: `supplied_contents`, `ea_specs`, `review_notes`, `supplied_images`, `set_file_names`, `set_file_data`. The image line format `URL | type: x | note: ` is at :203-209. The existing placeholders are unchanged at :221-231 and :239-240.
- Guards: `guardInputs()` is called at :30, after the template check and before `generating` (:35) and `chat()` (:39). Both messages match the spec text exactly (:77, :84). `blank()` treats whitespace-only input as empty.
- `error` key handling: at :58-62 the status is restored and the action throws before `updateOrCreate` (:64) and `applyDraft` (:69). Tests assert `GeneratedContent::count() === 0` and that the status is still `sent`.
- Migration `database/migrations/2026_12_14_100000_add_vendor_description_and_review_notes_to_eas.php`: two nullable `longText` columns, no index (so the 191-char rule does not apply), and a `down()` that drops them. Adding nullable columns loses no data. MySQL proof is in the dev and QA handoffs (`SHOW COLUMNS` shows both columns as longtext, nullable).
- Mass assignment: both fields were added to `$fillable` (`app/Models/Ea.php:36`). They are free text that editors enter in the admin panel. Both roles can already edit Ea, which is acceptable.
- Authz: no new endpoints or actions. The existing `generate_content` action is unchanged.
- Secrets: no keys, tokens or env values are put into prompts. Only Ea and SetReview columns and media URLs are used.
- Scope: clean. There is no debug code, no TODOs and no commented-out code.

## Findings

### Blocker
None.

### Major
None.

### Minor
- **M1 (QA F1): a SetFile with only a name passes the set_review guard.** At `app/Actions/GenerateEaContent.php:83`, `setFileData()` always emits `SET file: <name>` (:96), so a SetFile row with nothing but a name counts as SET contents. **Ruling: follow-up, not a blocker.** The code matches the spec text ("throw if set_file_data, vendor_docs and config_notes are all empty"). SetFile rows are created only by editors in the admin panel, never by `applyDraft`, so the AI cannot feed its own output back in to get past the guard. Getting there takes a deliberate editor action. It still goes against the purpose of the feature (stop invented parameters), so it should be fixed. Suggested fix: have the guard ignore name-only files. For example, `setFileData()` could return '' for a file whose only line is the name, or the guard could check `$f->values || $f->risk_params || $f->parameters->isNotEmpty()`. Note: `GeneratorRealInputsQaTest::test_setfile_row_with_only_name_passes_guard_probe` currently pins the present behaviour, so it must be inverted when this is fixed.
- **M2: N+1 query and double work in `setFileData()`.** At `app/Actions/GenerateEaContent.php:95`, `setFiles()->get()` runs without `with('parameters')`, and `$f->parameters` (:106) lazy-loads one query per file. For set_review, `setFileData()` also runs twice: in the guard (:83) and again in `substitute()` (:238). The impact is small because an EA has only a handful of SET files and generation is a manual admin action. Suggested fix: `->setFiles()->with('parameters')->get()`, and compute it once in `run()` or memoize it in a local property.
- **M3 (deploy note, not a code defect): the new placeholders have no effect until the DB prompt templates use them.** No template in the repo contains `{{ea_specs}}` or `{{review_notes}}`. The spec forbids editing PromptTemplate, so a human must add these placeholders (and the instruction to return `{"error":"insufficient_input"}`) to the active templates in the admin panel. Until then, `ea_specs` and `review_notes` never reach the model. This should go in the merge notes.

### Nit
- **N1 (QA F2): an upload with no extension gets the stored file's extension.** `app/Actions/GenerateEaContent.php:217` turns `NoExt` into `NoExt.png`. **Ruling: follow-up, cosmetic only.** The `set_file_images` collection holds images, so a stored extension is always present and the result is still a readable, non-hashed name, which is what the spec asks for. The model sees a slightly different filename and nothing else is affected. A fix would need the original client filename, which Spatie does not store separately, so it is not worth the change now.
- **N2 (existing behaviour, now a wider surface): user text can contain placeholders that also get replaced.** At :243, `str_replace` with arrays substitutes keys one after another. If a pasted `vendor_description` contained the literal `{{vendor_docs}}`, that text would be substituted too. The risk is low because editors are trusted. Swapping in `strtr($template, $replacements)` fixes it in one line, since strtr does a single pass and never re-scans text it has already inserted. Prompt injection via pasted vendor text is inherent to the feature. The output only becomes a draft that editors review in the backend workflow, so it is acceptable.

## Tests
New behaviour is covered with seeded data and a mocked DeepSeek client, and the assertions check exact strings: spec lines, image line regex, the guard messages, no `chat()` call when a guard fails, status restored, and no GeneratedContent row on an `error` response. The Filament danger notification is checked with Livewire `callAction` on EditEa and ViewEa. The existing tests were updated to supply valid input, and the guards were not weakened.

## Not reviewed
- Live DeepSeek behaviour, including whether the model actually honours `ea_specs` or returns `error`.
- Browser rendering of the new Textareas and Infolist entries (covered only by Livewire `assertSee`).
- I did not re-run the MySQL migration myself. I relied on the dev and QA `migrate:status` and `SHOW COLUMNS` output.
- The contents of the DB prompt templates on the dev database.
