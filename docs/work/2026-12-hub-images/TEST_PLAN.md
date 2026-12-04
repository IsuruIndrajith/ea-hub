# TEST_PLAN - 2026-12-hub-images (QA, 2026-12-04)

Code under test: ea-store fix/2026-12-hub-images-backend (3d3a606), ea-hub same branch (817e03e). Local MySQL dev DBs only, no destructive commands.

Setup (own processes, stopped afterwards): store instance on :9001 with EA_HUB_URL=http://127.0.0.1:8000 and APP_URL=http://127.0.0.1:9001 in the process env; static server :8001 exposing the hub `storage/app/public` (the hub :8000 has no `public/storage` link in this checkout, so :8000 returns 404 for /storage/*); frontend vite on :8081 with VITE_API_URL=http://localhost:9001 (the user's :8080 points at :9000, which has no EA_HUB_URL). Hub publish run from a one-off PHP script with APP_URL/STORE_API_URL/STORE_API_TOKEN overridden in that process.

Data: hub EA id 22 "QA Hub Images 001" (3 real generated images: 2400x1200 PNG, 800x500 JPG, 400x300 PNG; each gets a 1600px `web` conversion), 1 markdown hub image, plus 2 negative page images (foreign host, dead hub path) and 2 extra markdown images (foreign host, dead hub path).

| ID | Check | How | Expected |
|----|-------|-----|----------|
| T1 | Publish -> files on ea_images disk | script + `find` | `{slug}/gallery|content/hub-*.ext` exist |
| T2 | API image URLs local + 200 | curl each | store host + /images/eas/..., 200; wide image is the 1600px conversion |
| T3 | Markdown image local + 200 | curl | rewritten to local absolute URL, 200 |
| T4 | Re-publish idempotent | md5 of files, row count | identical |
| T5 | Filament Gallery hydrate / save unchanged / add one | browser if login known, else Livewire test | n/a rows = hub images; unchanged = same; +1 |
| T6 | Frontend product page | Playwright 1280 + 375 | each image once, no 404 for localized images |
| T7 | Negative: foreign host, unreachable hub image | payload + log | not requested / original URL kept, sync 200 |
| T8 | Backfill dry-run / apply | counts+hash before/after; seeded product with duplicates | dry-run no change; apply dedupes, idempotent |
| T9 | Suites | `php artisan test`, `pint --test` both repos | green |
| T10 | Locked gallery vs re-publish | Livewire test | editor gallery kept |
| T11 | Allow-list attacks | php one-liner | userinfo/suffix/scheme tricks denied |
| T12 | Hostile slug | localizer call | no write outside disk |

Cannot automate: Filament browser login (no known local admin password; passwords not reset).
