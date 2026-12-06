# Regeneration drafts: verification (2026-12-06)

Verify only. No application code changed. Diagnosis: `docs/debug/regeneration-drafts.md`.

Code under test:
- ea-store `ea-store-rgd-backend` @ `fix/regeneration-drafts-backend` (3e8257c, 4e5bcd4, 2888cda)
- ea-hub `ea-hub-rgd-backend` @ `fix/regeneration-drafts-backend` (9858dfb)
- ea-store-frontend `main` with the user's uncommitted changes, read only (dev server only, env var only)

Result: **FAIL (1 bug, product page drafts only)**. Every other check PASSED.

## Environment and seeded data

- Throwaway SQLite DBs in the scratchpad (`store.sqlite`, `hub.sqlite`). Both apps get their env from shell variables. There is no `.env` in either worktree, and the dev MySQL/MariaDB DBs were not touched.
- Store served from its worktree on `127.0.0.1:9100` (`php -S` + Laravel `server.php`, `PHP_CLI_SERVER_WORKERS=4`). On Windows PHP prints `forking is not supported on this platform`, so it ran as **one worker**. Hub to store traffic is sequential, so this did not matter here.
- Hub: the real `GenerateEaContent` and `PublishToStore` / `PublishSetReviewToStore` actions ran from a CLI script against the hub worktree. DeepSeek was mocked by binding a `DeepSeekClient` subclass that returns a fixture file. The send was a real HTTP POST to :9100. The hub UI send buttons were also run with no `Http::fake` (Livewire `ViewEa::callAction`) against the same store.
- Fixtures G1, G2 and G3 (each value tagged with its generation) for set reviews: SEO block plus all 16 content sections (`seo_introduction`, `specs_table`, `set_comparison_table`, `requirements_table`, `customization_guidance`, `customization_cautions`, `config_strengths_limitations`, `who_should_use`, `final_verdict`, `product_page_cta`, `review_methodology`, `risk_disclaimer`, `load_set_steps`, `detailed_parameter_analysis`, `set_profiles`, `faq`). For product pages: title, description, short, long, key features, telegram line, FAQ.
- Hub seed: 1 EA `QA Gold EA` (MT5, XAUUSD, checkout 4242/4243) and 2 active prompt templates.
- Store-side editor additions after the first import: users `qa-admin` (is_admin) and `qa-editor` (not admin); SKU `T10EA-0042`; `checkout_variation_id` 9999 (the hub sends 4243); category `editor-cat` (the hub sends gold-ea/forex-ea); EA category `qa-scalping`; pair `xauusd`; product thumbnail + gallery image; set review thumbnail + `content.images`.
- Store-side admin UI steps ran as Livewire tests on the same DB (`QaRgdScenarioTest.php`, steps 01-10, `APP_ENV=testing`). The live API and sitemap were read with `curl` from the running server.

Scratch files (not committed): `C:\Users\isuru\AppData\Local\Temp\claude\s\028961852065\scratchpad\rgd\` (`hub.php`, `QaRgdScenarioTest.php`, `QaHubSendTest.php`, `QaDbgTest.php`, `fx\*.json`, `live_*.json`, `sm*.json`, `page_*.html`).

## Results

| # | Check | Set review | Product page |
|---|---|---|---|
| 1 | Hub has no publish action | PASS | PASS |
| 2 | Send arrives as draft, all sections filled, editor shows them | PASS | n/a |
| 3 | Edit + publish, live API + page show it | PASS | PASS |
| 4 | Regenerate published: live byte-identical, pending draft with SEO data, badge | PASS | PASS |
| 5 | Edit + publish pending draft: live updates, updated_at/lastmod move, slug kept, confirmation | PASS | **FAIL** (see Bug 1) |
| 6 | Discard: live unchanged | PASS | PASS |
| 7 | Regenerate after editing draft: edits kept and flagged | PASS | **FAIL** (wrong fields flagged, see Bug 1) |
| 8 | SKU, checkout IDs, categories, pairs, images unchanged | PASS | PASS |
| 9 | status=published payload stays draft / pending, logged | PASS | PASS |
| 10 | Review and guide | N/A (do not exist) | N/A |
| + | Publish gate messages | PASS | PASS |
| + | Editors cannot publish or discard | PASS | PASS |
| + | `migrate:rollback` content_drafts on SQLite | PASS | |
| + | MariaDB 10.4.32 up/down (throwaway DB) | PASS | |
| + | Full suites | store 302 OK; hub 146 OK, 1 skipped | |

## Evidence

### 1. No publish action in the hub
```
grep -rhoE "Action::make\('[a-z_]+'\)" app | sort | uniq -c
  generate_content x2, open, preview_in_store, product_page, send_product_page, send_set_review, set_review, test_checkout_link x2
app/Console/Commands: does not exist; routes/web.php: only "/"; no artisan routes with publish/send
grep "'(status|is_published|published_at)' =>" app/Actions app/Services -> only hub-local 'generating'/'generated'
```
Send actions: `send_product_page`, `send_set_review` (EA View/Edit, `SendsToStore.php`) and `send_to_top10ea` (bundles). Both modals say "...as a draft. It is reviewed and published there." Note: hub bundles still have a hub-local `status` select (Draft/Published, admin only) that triggers an auto-sync on save. The bundle payload has no publish keys (commit 389f29b), so the store decides visibility. This was here before this branch and is outside this change.

### 2. Set review send arrives as a draft with all sections
```
php hub.php <hub> gen set_review fx/sr1.json ; php hub.php <hub> send setreview
{"skipped_locked":[],"ignored_fields":[],"data.id":1}
set_reviews: status=draft slug=qa-gold-ea-settings-guide-g1 h1/meta_title/meta_description/focus_keyword = G1
content keys: seo_introduction specs_table set_comparison_table requirements_table customization_guidance
  customization_cautions config_strengths_limitations who_should_use final_verdict product_page_cta review_methodology
  risk_disclaimer load_set_steps detailed_parameter_analysis set_files faqs images   (all filled with G1 values)
```
Livewire `EditSetReview` (step02, 30 assertions OK): `assertFormSet` on h1, meta, intro, guidance, cautions, strengths, who, verdict, risk, plus the 6 extra sections. The rendered HTML contains "Extra sections", "Specs table", "Requirements table", "Set comparison table", "Detailed parameter analysis", "Product page call to action", "Review methodology". The 3 tables are shown as JSON text (`"value": "MT5 G1"`). set_files, faqs and load_set_steps repeaters are filled. Product edit shows "Open the set review editor" (the legacy tab is now a link).

### 3. Edit and publish (admin)
step04: product `description_md` = "EDITED LIVE BODY" and set review `final_verdict` = "EDITED LIVE VERDICT", saved via the Publish action -> both `published`.
```
curl /api/products/qa-gold-ea              -> contains "EDITED LIVE BODY"
curl /api/set-reviews/qa-gold-ea-settings-guide-g1 -> contains "EDITED LIVE VERDICT"
```
Page (frontend dev server on :8190, `VITE_API_URL=http://127.0.0.1:9100`, pages HTTP 200): see check 5 for the published-draft text on the pages.

### 4. Regenerate published items
```
hub gen G2 + send -> {"pending_draft":true,"draft_id":1,...}  {"pending_draft":true,"draft_id":2,...}
cmp live_p1.json live_p2.json -> identical ; cmp live_s1.json live_s2.json -> identical ; sitemap identical
pending_product:    meta_title "QA Gold EA Review G2", meta_description "Product meta description G2.", slug_suggestion "qa-gold-ea"
pending_set_review: meta_title "QA Gold EA Settings G2", meta_description "...generation 2...", slug_suggestion "qa-gold-ea-settings-guide-g2",
                    keys = h1, meta_*, focus_keyword, slug_suggestion + all 16 content.* sections
ListProducts / ListSetReviews -> assertSee('New draft pending') ; EditProduct -> 'edit_draft' action visible
```
Hub UI (real HTTP, no fake): `send_set_review` and `send_product_page` -> notification "Sent as a new draft in the content editor", `last_send_ok=true`.

### 5. Edit and publish the pending draft
```
published_draft_Product:   updated_at 10:23:38 -> 10:24:49, slug qa-gold-ea -> qa-gold-ea, status published
published_draft_SetReview: updated_at 10:23:39 -> 10:24:51, slug ...-g1 -> ...-g1 (suggestion -g3 not applied)
mountAction('publish_draft') -> modal mounted ("The draft replaces the live page content..."), draft still pending (confirmation needed)
sitemap (GET /api/sitemap, the source of frontend lastmod: ea-store-frontend/src/lib/sitemap.ts:34, src/routes/sitemap[.]xml.tsx:4)
  before: product 10:23:38, set_review 10:23:39  after: product 10:24:49, set_review 10:24:51
live set review: h1 "...Guide G3", final_verdict "DRAFT EDIT VERDICT", intro "Intro G3.", cta "CTA G3."
live product:    meta_title "DRAFT EDIT TITLE"; short_description "Short G1.", faqs "PQ G1?", telegram "TG G1" (STALE, Bug 1)
frontend page /setting-reviews/...-g1: "DRAFT EDIT VERDICT" x2, "Intro G3." x2, "Settings Guide G3" x5
frontend page /product/qa-gold-ea: "DRAFT EDIT TITLE" x4, "Short G1." x4 (stale)
```
Also: product `meta_description` and `extended.description_md` stayed at the live values. Both were locked by the earlier admin edits (checks 3 and gate), and the draft publish skips locked fields that were not edited in the draft. This matches the diagnosis ("respecting locked_fields") and the modal text. UX risk: the draft form shows the regenerated text for those locked fields, but publishing silently keeps the live text.

### 6. Discard
```
hub gen G2 + send -> draft_id 3 / 4 ; live cmp vs live_p4/live_s4 -> identical
mountAction('discard_draft') -> modal, draft still pending ; callAction -> "Draft discarded", status discarded
live after discard: cmp -> identical (product and set review)
```

### 7. Regenerate after editing the pending draft
```
step06 edit: product meta_title "DRAFT EDIT TITLE"; set review final_verdict "DRAFT EDIT VERDICT"
edited_fields: product ["meta_title","extended.short_description","extended.faqs","extended.telegram_support_line"]  <- only meta_title was edited
               set review ["content.final_verdict"]
hub gen G3 + send -> same draft ids 1 / 2 ; live still identical
pd: meta_title "DRAFT EDIT TITLE", meta_description G3, regenerated_fields = all four keys above
sd: final_verdict "DRAFT EDIT VERDICT", intro "Intro G3.", regenerated_fields ["content.final_verdict"]
both draft pages: assertSee('Regenerated text available')
```

### 8. Protected fields after every regeneration, publish and discard
The same snapshot after regen, after the draft publish and after the discard:
`sku T10EA-0042, checkout 4242/9999, categories [editor-cat], ea_categories [qa-scalping], pairs [xauusd], thumbnail /images/eas/qa-gold-ea/thumb.jpg, gallery-1.jpg, sr thumb + s1.jpg, slugs unchanged`.
`og_image` became null at the first admin form save (step03), before any regeneration. The seeded path pointed to a file that does not exist, so the FileUpload drops it. This was not caused by regeneration.

### 9. status=published payloads (raw curl with the import token)
```
products/sync (published row) + status,is_active,published_at,sku -> {"pending_draft":true,"draft_id":5,"ignored_fields":["status","is_active","published_at","sku"]}
set-reviews/sync (published row) + status,is_published,published_at -> {"pending_draft":true,"draft_id":6,"ignored_fields":["is_published","status","published_at"]}
new product qa-raw:new + status=published,is_active -> status draft, is_active 0, published_at null
new set review + is_published,status -> is_published false, status draft
live product + set review: cmp -> identical
laravel.log: WARNING product sync: ignored publish fields {... "keys":["status","is_active","published_at","sku"]} (x2 products, x2 set reviews)
             INFO content draft received {"draft_id":5,...} / {"draft_id":6,...}
```

### 10. Review and guide
There is no Review or Guide model, route or generated type in either app (only `SetReview`, `SetReviewFaq`). Frontend routes: only `setting-reviews*`. N/A.

### Publish gate (admin, via the Publish action)
```
product empty SEO title        -> "Cannot publish. Missing: SEO title."
product empty meta description -> "Cannot publish. Missing: Meta description."
product empty SKU (SKU_REQUIRED_FOR_PUBLISH=true) -> "Cannot publish. Missing: EA ID (SKU)."
product empty slug             -> form validation error on slug (required), still draft; model gate: "Missing: Slug, ..."
set review empty meta description -> "Cannot publish. Missing: Meta description, Linked product not published."
```
The status stayed `draft` after each attempt.

### Editors (non-admins)
In the store, `User::canAccessPanel` = `is_admin`, so editors cannot open the panel at all. `EditProduct`, `EditSetReview`, `EditProductDraft` and `EditSetReviewDraft` all return 403 for `qa-editor`. `transitionTo('published', editor)` -> "Only admins can change the status." So editors cannot publish or discard. Minor: the `edit_draft` header link has no admin check (`HasWorkflowActions.php`), but only admins can reach the page.

### Migrations
SQLite (copy of the scenario DB): `migrate:rollback --path=.../2026_12_08_100000_create_content_drafts_table.php` -> DONE, table gone, products rows kept (2); `migrate` -> Ran (batch 2).
MariaDB 10.4.32 (same server as dev, separate throwaway database `qa_rgd_tmp_drafts`, created and dropped; `ea_store` and `ea_hub` not touched): full `migrate` DONE, `SHOW CREATE TABLE` OK (varchar 191, index `content_drafts_draftable_status_idx`), rollback -> table count 0, migrate -> 1, `DROP DATABASE` done.

### Full suites (APP_KEY, STORE_API_URL, STORE_API_TOKEN set in the shell)
```
ea-store: php vendor/bin/phpunit -> Tests: 302, Assertions: 1663, PHPUnit Deprecations: 2  (OK)
ea-hub:   php vendor/bin/phpunit --display-skipped -> Tests: 146, Assertions: 675, Skipped: 1  (OK)
  skipped: Tests\Feature\GoldenPathTest::test_live_deepseek_generates_product_page ("Live DeepSeek smoke test - run manually with a real API key")
```

## Bug 1 (FAIL): a product draft publish drops the regenerated short description, FAQs and Telegram line

Symptom: for a product page, the regenerated `extended.short_description`, `extended.faqs` and `extended.telegram_support_line` never reach the live page through the UI. Opening and saving the draft, or just pressing **Publish draft** with no edits (the action calls `$this->save()` first), replaces them with the live values and marks them "edited". Later regenerations then flag them as "regenerated over your edit" and never take them. The live `short_description` column also stays stale.

The bug turns on and off (QaDbgTest, copy of the DB, locks cleared):
```
receive(G9 payload) ; EditProductDraft->callAction('publish_draft') with no edits
LIVE: short_description "Short G1.", ext.short_description "Short G1.", faqs "PQ G1?", telegram "TG G1"   (old)
      meta_title "T9", description_md "Body G9"                                                         (new)
CONTROL: receive(G8) ; ContentDraft::publish() (no form)
LIVE: ext.short_description "Short G8.", faqs "Q8?", telegram "TG G8"  (new) ; column short_description "Short G1." (still stale)
Draft form on open: data.short_description = "Short G1." (live) while draft data has "Short G9."
After a save that changed only meta_title: edited_fields = [meta_title, extended.short_description, extended.faqs, extended.telegram_support_line]
```
Cause (two parts):
1. `ea-store-rgd-backend/app/Filament/Resources/ProductResource/Pages/EditProduct.php:180` uses `$ext = $this->record->extended ?? [];` as the base for the saved `extended`. On the draft page `$this->record` is the `shadow()` only during mount (`app/Filament/Concerns/EditsContentDraft.php:25`). Livewire rehydrates the `record` model from the DB on every later request (save, publish_draft), so the base is the LIVE row. Extended keys that are not form fields (`faqs`, `telegram_support_line`) are therefore copied from live into the draft.
2. `ea-store-rgd-backend/app/Models/ContentDraft.php:53` (`extract`) never fills the top-level `short_description` (the hub sends the short text only as `description` and `extended.short_description`). `EditProduct.php:86` fills the form from the column first. Once an admin has saved the live product, the column holds the old text, so the draft form shows the old short description and saving writes it back over the regenerated `extended.short_description`.

The set review is not affected: every hub content key is a form field, so `EditSetReview.php:65` (same `$this->record->content` pattern) has nothing left to copy back. The same pattern would break any future content key that has no form field.

Minimal fix (dev-backend):
- `EditsContentDraft`: re-apply the shadow on every Livewire request, e.g. `public function hydrate(): void { $this->record = $this->draft->shadow(); }` (or override `getRecord()`), so form packing starts from draft data and not from live.
- `ContentDraft::extract` for Product: also map `extended.short_description` to `short_description` (the same value), so the form, the draft and the live column agree.

Regression test to add (ContentDraftTest): a live product whose `short_description` column is set and whose `extended` has `faqs` + `telegram_support_line`. Receive a payload with new values, run `callAction('publish_draft')` with no edits, then assert that live `short_description`, `extended.short_description`, `extended.faqs` and `extended.telegram_support_line` equal the new values and that `edited_fields` was empty before publish. The existing tests miss this because their live product has only `extended.description_md`.

Risk of the fix: low. It is limited to the draft page. `hydrate()` runs before Livewire actions, so check that `fillForm` on mount still uses the shadow and that the live Edit page is unchanged (it does not use the trait).

## Not checked / leftovers
- No browser. The frontend pages were checked by SSR HTML grep only.
- The store ran single-worker (Windows has no `PHP_CLI_SERVER_WORKERS`).
- All servers I started were stopped by their PIDs: store `php -S` (31448/13812), the first `artisan serve` attempt (26196 tree) and the frontend vite (360 tree). Ports 9100 and 8190 are closed. The frontend `node_modules/.vite` dep cache was rebuilt by vite (untracked). `git status` is clean in both worktrees, and the frontend still has the user's 2 uncommitted entries.
- Test-harness note: Filament `fillForm([...=> ''])` did not clear fields in this setup (`set('data.x', '')` did). This is a test tooling quirk, not a product bug.

---

# Fix cycle 1 re-verification (ea-store e240436)

Same rules and seeded setup as above. I rebuilt the store DB from scratch (`migrate:fresh` on the scratch SQLite) and served it again on :9100 (one worker). The hub regenerated G1, then G2, then G3 with the DeepSeek mock and sent each over real HTTP. The scenario steps 01-09 were re-run, plus two new steps: `step07b` (locked fields) and `step08b` (product live values). Locks present on the live product came from the admin edits in steps 03/04: `["meta_title","meta_description","extended.description_md"]`.

**Result: PASS.** Bug 1 is fixed. No regressions found.

| Check | Product | Set review | Evidence |
|---|---|---|---|
| 5 publish pending draft | PASS | PASS | Live product after "Publish draft": meta_title "DRAFT EDIT TITLE", short_description and extended.short_description "Short G3.", faqs "PQ G3?", telegram "TG G3", description_md "DRAFT BODY EDIT". updated_at 10:34:39 -> 10:35:08 (product), 10:34:41 -> 10:35:10 (set review). Sitemap lastmod moved by the same amount. Slugs unchanged. Confirmation modal is mounted before the action runs. |
| 7 regenerate after editing draft | PASS | PASS | Product `edited_fields` after the meta_title-only edit = `["meta_title"]` (was 4 keys before the fix). After G3: meta_title kept and flagged; faqs, telegram and short take G3. Set review: final_verdict kept and flagged, intro G3. |
| Locked field in draft | PASS | — | Draft data and form show the live values (meta_description "Product meta description G1.", description_md "EDITED LIVE BODY"), and `regenerated_fields` includes `meta_description` and `extended.description_md`. A draft edit of description_md -> "DRAFT BODY EDIT" goes live on publish. meta_description, locked and not edited, stays live. |
| 4 regenerate published | PASS | PASS | `{"pending_draft":true,"draft_id":1}` / `2`; `cmp` of live product, live set review and sitemap -> identical; "New draft pending" badge. |
| 6 discard | PASS | PASS | Regenerate -> drafts 3/4; live identical; discard -> live identical (`cmp`). |
| 8 protected fields | PASS | PASS | After regen, publish and discard: SKU T10EA-0042, checkout 4242/9999, categories [editor-cat], ea_categories [qa-scalping], pairs [xauusd], thumbnails and gallery images, slugs: all unchanged. |
| 9 status=published payload | PASS | PASS | Published rows -> pending_draft 5/6 with `ignored_fields`; new product/set review -> draft / is_published 0; live identical; 4 "ignored publish fields" warnings in laravel.log. |

Full suites (APP_KEY, STORE_API_URL, STORE_API_TOKEN in the shell):
- ea-store: Tests 304, Assertions 1683, OK (2 PHPUnit deprecations)
- ea-hub: Tests 146, Assertions 675, OK, Skipped 1: `GoldenPathTest::test_live_deepseek_generates_product_page`

Notes:
- I stopped the cycle 2 store server by its PID (nohup 8980 / php 20000). Port 9100 is closed. Worktrees are git-clean.
- This file is matched by `.gitignore:29 *.md`, so commit it with `git add -f`.
- Not re-run this cycle: frontend page HTML, MariaDB up/down, SQLite rollback (no migration change in e240436).

---

# Final verification (ea-store 86afa61)

Same rules and setup as above. Fresh scratch SQLite store on :9100 (one worker). The hub regenerated G1, then G2, then G3 with the DeepSeek mock and sent each over real HTTP. Scenario steps 01-10 plus three more: `step04b` adds a `short_description` lock to the live product (as an editor edit would), `step07c` covers the guards, and `step08b` checks the product's live values. Live locks: `meta_title, meta_description, extended.description_md, short_description`.

**Result: PASS.**

| Check | Product | Set review | Evidence |
|---|---|---|---|
| 4 regenerate published | PASS | PASS | pending_draft 1/2; `cmp` of live API (product and set review) and sitemap, 1 vs 2 -> identical. |
| 5 publish pending draft | PASS | PASS | updated_at and sitemap lastmod: product 10:42:11 -> 10:42:52, set review 10:42:11 -> 10:42:54. Slugs unchanged. Live product: meta_title "DRAFT EDIT TITLE", description_md "DRAFT BODY EDIT" (locked, edited in draft -> applied), faqs "PQ G3?", telegram "TG G3". Set review: "DRAFT EDIT VERDICT", "Intro G3.". |
| 6 discard | PASS | PASS | Regenerate -> drafts 3/4; live 4==5; discard; live 4==6. |
| 7 regenerate after editing | PASS | PASS | Product edited_fields `["meta_title"]`; after G3, meta_title is kept and flagged. Set review: final_verdict kept and flagged. |
| 8 protected fields | PASS | PASS | Snapshot unchanged after regen, publish, discard and the raw payloads: SKU, checkout 4242/9999, categories, ea_categories, pairs, images, slugs. |
| 9 status=published | PASS | PASS | ignored_fields returned, drafts 5/6, new rows are draft / is_published 0, live 4==7, 4 log warnings. |
| Guard: editor publish/discard | PASS | PASS | If the session switches to the editor after mount, both actions are hidden and the drafts stay pending. Calling the action closure directly (`getAction()->call()`, which skips the visibility check) -> HTTP 403 for both `publish_draft` and `discard_draft`. Editors still get 403 when mounting the page. |
| Guard: set review slug in draft | PASS | — | `assertFormFieldIsDisabled('slug')` on EditSetReviewDraft. The live slug stays `...-g1` after publish. Observation: the disabled field displays the hub suggestion `qa-gold-ea-settings-guide-g3` (from `shadow()`), while its helper text says the URL is locked. Showing the live slug there would be clearer. |
| Guard: locked short_description | PASS | — | The draft shows the live "Short G1." for `short_description` and `extended.short_description`, and both are flagged in regenerated_fields. Live after publish: both are "Short G1.". Observation: the top-level `description` column carries the same hub short text and is not covered by the lock, so live `description` became "Short G3." This was already true for the direct sync (`store()` always writes `description`). |

MariaDB 10.4.32, throwaway DB `qa_rgd_tmp_drafts3` (created, then dropped; dev DBs not touched):
- migrate -> DONE; `migrate:rollback --path=...content_drafts` -> table count 0; migrate -> 1.
- A published product was seeded. Two real HTTP syncs to a second store instance on :9101 (MariaDB env) both returned `{"pending_draft":true,"draft_id":1}` (one draft, merged). A direct `ContentDraft::receive` with `DB::listen` ran `select * from products where products.id = ? limit 1 for update` without error -> draft 1 pending, meta_title "Listen T". The live product stayed `published` / "Live".

Full suites: ea-store Tests 308, Assertions 1700 OK. ea-hub Tests 146, Assertions 675 OK, Skipped 1 (`GoldenPathTest::test_live_deepseek_generates_product_page`).

Servers stopped by PID: store :9100 (nohup 3288 / php 14172) and MariaDB store :9101 (nohup 29592 / php 25252). Both ports are closed and the worktrees are git-clean. This file still needs `git add -f`.
