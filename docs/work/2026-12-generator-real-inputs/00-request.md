# 00 - Request (verbatim from caller, 2026-12-14)

Feature request for ea-hub (Laravel 12 + Filament 5). Branch feat/generator-real-inputs off dev-test. dev-backend implements, qa verifies, reviewer reviews. Never touch main, never merge, do not push.

## Why
AI-generated product pages and set reviews contain invented facts because the generator receives almost no input. Proven on NYX Liquidity Reactor MT5 (Ea id 24): vendor says XAUUSD H1 only; generated set review says 5 pairs on M5/M15 and invents parameters (UseAutoLot, MaxOpenTrades) and a SET file name. Root causes in `app/Actions/GenerateEaContent.php` `substitute()`:
- `'{{supplied_contents}}' => ''` hard-coded empty.
- `'{{set_file_data}}' => ''` hard-coded empty.
- Ea spec fields (supported_pairs, recommended_timeframe, strategy_type, account_type, min_deposit, recommended_deposit, recommended_leverage, vps_requirement) are never passed.
- `{{supplied_images}}` is bare URLs; prompt expects `URL | type: <type> | note: <note>`.
- `{{set_file_names}}` uses media `file_name`, which is a random hash, so the model made up a .set name.

## The five changes
1. `vendor_description` (nullable longText) on `eas`: migration, `$fillable`, Textarea in EaForm (label "Vendor description (paste from vendor page)"), shown in EaInfolist if that is where the other text fields appear. Substitute into `{{supplied_contents}}`.
2. New placeholder `{{ea_specs}}`: one `Label: value` line per NON-EMPTY Ea spec field (Supported pairs (array, comma-joined), Recommended timeframe, Strategy type, Account type, Minimum deposit, Recommended deposit, Recommended leverage, VPS requirement, Version). Empty fields omitted.
3. Images: `{{supplied_images}}` lines become `URL | type: <type> | note: ` (live_signal_images->live_signal, myfxbook_review_images->myfxbook_review, other_result_images->other_result). Note stays empty; do not add a note field. `{{set_file_names}}` uses the media's original name, not hashed file_name.
4. `{{set_file_data}}`: built from the EA's SetReview SetFile rows (name + values/parameters) when any exist, else ''. Guards in `run()` BEFORE DeepSeek and before status `generating`:
   - set_review: RuntimeException if set_file_data, setReview->vendor_docs and setReview->config_notes all empty ("Add SET file contents to Vendor docs or Config notes before generating").
   - product_page: throw if vendor_description empty ("Paste the vendor description first").
   - After json_decode, if decoded has key `error` (e.g. `{"error":"insufficient_input"}`): restore page status and throw, no GeneratedContent upsert.
   Filament action calling GenerateEaContent shows the exception message as a danger notification (reuse existing handling).
   Relabel SetReview `vendor_docs` Textarea helperText so editors paste .set file text / vendor settings docs there.
5. `review_notes` (nullable longText) on `eas`: migration, fillable, Textarea in EaForm ("Top10EA review notes: own backtest/demo observations, verdict"), substituted into `{{review_notes}}`. Optional, no guard.

One migration for both columns. Prove on MariaDB/MySQL (local `ea_hub` at 127.0.0.1:3306) and SQLite. No migrate:fresh/refresh/rollback on dev DB; plain `php artisan migrate` OK.

## Placeholder contract (do not rename)
{{supplied_contents}} = Ea.vendor_description
{{ea_specs}} = spec lines
{{review_notes}} = Ea.review_notes
{{supplied_images}} = `URL | type: x | note: `
{{set_file_names}} = original names, comma-joined
{{set_file_data}} = from SetFile rows
All existing placeholders keep working.

## Tests
Feature tests (RefreshDatabase, in-memory SQLite), mocking DeepSeekClient: each new placeholder (incl. empty spec fields omitted), both guards throw + no DeepSeek call + status unchanged, `{"error":...}` throws and creates no GeneratedContent. Full `php artisan test` and `./vendor/bin/pint`.

## Do NOT
Do not edit PromptTemplate records or prompt text in DB. Do not touch ea-store or frontend.

## Report back
Branch, commits, files changed, test summary, pint output, MySQL migration output, qa and reviewer verdicts, leftover processes.
