# Request (verbatim from caller)

Small feature for ea-hub (Laravel 12 + Filament 5). New feature branch off `dev-test` (`feat/image-name-notes`) in its own worktree, dev-backend implements, qa verifies independently, reviewer reviews. Never touch main, never merge, never push. Leave the main checkout and its files alone.

## Why
`app/Actions/GenerateEaContent.php` `substitute()` builds `{{supplied_images}}` lines as `URL | type: <type> | note: ` with an empty note. The prompt (DB PromptTemplate 11) uses the note as the only source of what an image shows, so with empty notes the model guesses alt texts and captions (on The Anomaly EA it labelled images "Monte Carlo validation" that were really "risk discipline", "working accounts"). Editors already give each uploaded image a descriptive Spatie media `name` (e.g. "The Anomaly EA MQL5 Live signals 126% gain", "The Anomaly EA Fixed Lot Backtest results").

## Change
- In `{{supplied_images}}`, fill `note:` with the media's `name` (trimmed). If the name is empty or equals the original file name without its extension (i.e. the editor never named it; Spatie defaults name to the uploaded file's base name), leave the note empty. Keep the rest of the line format unchanged.
- Strip `|` and newlines from the note so it cannot break the line format.
- Same treatment for `{{set_file_screenshots}}` only if it uses the same `URL | ... | note:` format; if it is bare URLs, leave it alone (do not change its format).
- Also follow-up from the last review, same file, small: switch the final `str_replace` in `substitute()` to `strtr()` so placeholder-like text inside pasted vendor text is not substituted again. Keep behaviour otherwise identical.

## Tests
Feature tests in the existing style (RefreshDatabase, mocked DeepSeekClient), extending `tests/Feature/GeneratorRealInputsTest.php` or a new file: named image -> note is the name; unnamed image (name == file base name) -> empty note; name containing `|` or newline is sanitised; pasted vendor_description containing `{{ea_specs}}` is passed through literally. Run full `php artisan test` and `./vendor/bin/pint --test`.

## Do NOT
No migrations, no prompt template / DB edits, no ea-store or frontend changes, do not edit CLAUDE.md.

## Report back
Branch, worktree path, commits, files changed, full test summary line, pint result, qa and reviewer verdicts, leftover processes.
