# Handoff 01 - dev-backend (T1) - feat/image-name-notes

## Done
- `{{supplied_images}}` note = trimmed Spatie media `name` (app/Actions/GenerateEaContent.php, private `imageNote()`).
- `|` replaced by space, whitespace/newlines (\r \n) collapsed, so a note never breaks `URL | type: x | note: y`.
- `{{set_file_screenshots}}` is bare URLs: unchanged.
- Final replace is now `strtr()`; vendor_description containing `{{ea_specs}}` reaches the prompt literally.
- Tests added in tests/Feature/GeneratorRealInputsTest.php: named / unnamed / sanitised notes; literal `{{ea_specs}}`.

## Decision to review (AC2)
Empty note rule: name blank OR name == pathinfo(file_name, FILENAME). In this app Filament uploads store a
hashed/random `file_name` (existing comment in substitute() says so), so for real uploads the comparison
rarely matches and an unrenamed image would show its original upload name (e.g. "Screenshot 2026-01-01")
as the note. The original base name is not stored anywhere else, so it cannot be detected without
a change to uploads (custom property) - out of scope. Rule works fully when file_name is not hashed (tests).

## Evidence
- `php artisan test`: Tests: 1 skipped, 164 passed (779 assertions) (with STORE_API_URL/TOKEN set in env).
  Without them CheckoutFieldsTest "publish throws when checkout product id missing" fails (needs STORE_API_URL;
  env-dependent, unrelated; .env.example has it empty).
- `./vendor/bin/pint --test`: {"tool":"pint","result":"passed"}
- Setup: composer install + .env copied from .env.example (not committed). No servers started.

NEEDS: none.
