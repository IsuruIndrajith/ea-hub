# Handoff 01 - dev-backend (GRI-1)

Branch: feat/generator-real-inputs (worktree ea-hub-gri). Not pushed.

## Done
1-5 and 4a-4f per 00-request.md.
- Migration 2026_12_14_100000_add_vendor_description_and_review_notes_to_eas (nullable longText x2, reversible down).
- GenerateEaContent: guardInputs() runs after the template check, before status `generating` and before chat(); `error` key in decoded JSON restores status and throws (no upsert, no draft apply); new placeholders {{supplied_contents}}, {{ea_specs}}, {{review_notes}}, typed {{supplied_images}}, original-name {{set_file_names}}, {{set_file_data}}.
- {{set_file_names}} = Spatie `name` (original name, no extension; Filament's uploader sets it) + extension from file_name, so `NYX_Gold.set.png` for an upload of that name.
- {{set_file_data}} = per SetFile: name, purpose/differences/limitations, values/groups/risk_params as JSON, plus SetParameter rows (name = value, group).
- 4e: EditEa and ViewEa already catch \Throwable and send a danger "Generation failed" notification with the message; unchanged.
- 4f: SetReviewForm vendor_docs helperText. EaForm textareas + EaInfolist entries (hidden when blank).
- Existing tests given valid input (vendor_description / SetReview vendor_docs) in GoldenPathTest and DraftWorkflowTest; guards not weakened.

## Tests
New: tests/Feature/GeneratorRealInputsTest.php (6 tests). Full suite: `Tests: 1 skipped, 152 passed (704 assertions)`. `pint --test`: `{"tool":"pint","result":"passed"}`.

## MySQL (ea_hub, plain `php artisan migrate`)
Ran `2026_12_14_100000_add_vendor_description_and_review_notes_to_eas ... DONE`; migrate:status shows `Ran` [12].
SHOW COLUMNS: vendor_description longtext YES NULL; review_notes longtext YES NULL.

## Notes / risk
- Parameter output format in {{set_file_data}} is my choice (spec said "whatever columns exist").
- The `error` check treats any `error` key as refusal.
- .env copied into worktree, gitignored. No servers started. No leftover processes (a backgrounded `composer install` finished).
- Untested: live DeepSeek, Filament UI rendering of new fields (no browser run).

NEEDS: qa, reviewer.
