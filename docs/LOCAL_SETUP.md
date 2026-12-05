# Local setup: sending to Top10EA

"Send Product Page / Set Review to Top10EA" runs inside one web request. The store then downloads every hub
image back from the hub (`APP_URL/storage/...`). `php artisan serve` handles one request at a time on Windows,
so the hub cannot answer the store while it waits for the store. Each image times out (15 s) and the send
fails with "Maximum execution time of 30 seconds exceeded", or the store keeps the hub image URLs.

## Fix: serve /storage from a second server

1. In ea-hub: `php artisan storage:link` (if `public/storage` is missing).
2. Terminal 2, from the ea-hub root: `php -S 127.0.0.1:8006 scripts/local-static-server.php`
   (not `-t public`). The script serves existing files under `public/` only, never runs PHP, and adds
   `Access-Control-Allow-Origin` for `HUB_ADMIN_ORIGIN` (default `http://127.0.0.1:8000`; set the env var if your
   admin runs elsewhere). Without that header the admin on :8000 cannot load existing images from :8006 and the
   previews on the EA edit form break.
3. ea-hub `.env`: `APP_URL=http://127.0.0.1:8006`. Restart `php artisan serve`, then `php artisan config:clear`.
   Keep using the admin at http://127.0.0.1:8000/admin; only the generated image URLs point to 8006 (the second
   server supplies the CORS header the admin needs to display them).
4. ea-store `.env`: `EA_HUB_URL=http://127.0.0.1:8006`. Restart the store, then `php artisan config:clear`.
   Scheme, host and port must match the hub `APP_URL` exactly (the store compares origins and silently
   skips images from any other origin).
5. Check: `curl -I http://127.0.0.1:8006/storage/<media-id>/<file>` must return `200`.

QA proved the two-server idea (with `-t public`; the router script adds only the CORS header): a send with 3 images finished in 2.4 s and one with about 14 images in 1.9 s. With only one of
the two values changed, or both left at 8000, the send fails after about 36 s.

Images you added by hand (Product Page / Set Review "Images" relation, `images.url`) are typed-in URLs, not generated
from `APP_URL`. A URL typed with the old origin (for example `http://127.0.0.1:8000/storage/...`) is not a hub URL for
the store any more, so it is skipped silently and not counted as failed. After changing `APP_URL`, re-check those URLs
and resend. (Media uploaded on the EA form is safe: its URL is built from `APP_URL` at send time.)

## Reading the result

- Green "sent": the draft is in Top10EA and all images were copied.
- Yellow "sent with a problem": N images could not be copied; the draft still links to the hub copy. Fix image
  access (above) and send again. Sending again is safe (matched by external_id).
- Yellow "Not changed in Top10EA": the product is in review or published there. Move it back to draft to update it.
- Red: the exact error. After a timeout or connection error the store may still have saved the draft.

## Production

- The hub `APP_URL` must be the public origin of the hub and equal the store's `EA_HUB_URL` (same scheme, host, port,
  no `www` mismatch): one public origin.
- A send can take up to 120 s. Set the proxy read timeout (nginx `proxy_read_timeout` / `fastcgi_read_timeout`) to at
  least 130 s for the hub admin, and PHP-FPM `request_terminate_timeout` to 0 or at least 300 s on the hub.
  Cloudflare's default 100 s limit is too short for the admin location.
- The store's own proxy needs the same: nginx `fastcgi_read_timeout` / `proxy_read_timeout` of at least 120 s (use 130 s)
  on `/api/internal/*/sync`, and PHP-FPM `request_terminate_timeout` of 0 or at least 150 s on the store. Otherwise the hub
  shows "HTTP 504 from EA Store." (the draft may still have been saved; resend is safe).
- The store sync endpoints raise their own PHP limit to 120 s.
