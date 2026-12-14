# Handoff 03 - reviewer (T1) - feat/image-name-notes vs dev-test
VERDICT: APPROVE. No must-fix items.

Reviewed: `git diff dev-test..HEAD` for app/Actions/GenerateEaContent.php, tests/Feature/GeneratorRealInputsTest.php, tests/Feature/ImageNameNotesQaTest.php. Re-ran: `php artisan test --filter "GeneratorRealInputsTest|ImageNameNotesQaTest"` -> 10 passed (58 assertions); `pint --test` on the 3 files -> passed.

AC check
- Note = trimmed name, empty when blank or == file base name: GenerateEaContent.php:250-254 (blank: trim -> '' falls through to final trim -> ''). OK.
- `|`/newlines stripped: :257 replaces `|` with space, collapses `\s+` (covers \r \n \t), trims. QA regex proves 9 lines stay one-line (ImageNameNotesQaTest.php:52-54). OK.
- Line format unchanged: :209 only appends the note. Existing empty-note regex test still passes (GeneratorRealInputsTest.php:66). OK.
- set_file_screenshots unchanged: :212-214 not in diff; asserted bare URL (ImageNameNotesQaTest.php:64). OK.
- strtr(): :244. Keys all `{{...}}` (:222-241), so none is a prefix of another; strtr longest-match cannot change which key matches. Null values: `php -r 'strtr("a{{x}}b{{y}}",["{{x}}"=>null,"{{y}}"=>5])'` -> "ab5", so null/int are tolerated like str_replace. media.name is NOT NULL (media migration line 17), so trim() at :250 is safe. Only behaviour change is the intended one (no re-substitution), tested at GeneratorRealInputsTest.php:87-97 and ImageNameNotesQaTest.php:65-67.
- Scope: diff touches only the 3 files + docs/work. No migrations, prompt/DB, CLAUDE.md, ea-store or frontend. OK.
- Tests meaningful: real media rows via UploadedFile::fake, captured prompt, exact line assertions plus a count (GeneratorRealInputsTest.php:80-84); not passing on empty data.

Nit (optional): ImageNameNotesQaTest.php:20 `\stdClass` inline FQCN; house style imports. Not worth a cycle.

Known finding (hashName): confirmed in logic. Filament stores file_name = hashName(), name = original base name, so :252 never matches for real uploads and "IMG_1234" / "Screenshot 2026-01-01" become notes (ImageNameNotesQaTest.php:71-77). Low harm: the prompt calls it a note, not ground truth. Smallest follow-ups (pick one, separate ticket):
1. Store the client original name as a custom property at upload (`customProperties(fn ($file) => ['original_name' => ...])` on the SpatieMediaLibraryFileUpload fields) and compare against that in imageNote(). Exact, no migration.
2. Cheaper heuristic: treat camera/screenshot defaults as unnamed (regex like `^(IMG|DSC|PXL|Screenshot)[ _-]?\d`). Approximate.
3. Editor-side: make the media name required/visible in the upload UI so editors always name images.

Not reviewed: rest of the full suite (relied on 01/02 handoffs; CheckoutFieldsTest env failure is pre-existing per QA), prompt template 11 content, live UI uploads. Leftover processes: none started.
