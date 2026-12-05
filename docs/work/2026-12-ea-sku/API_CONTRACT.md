# API contract changes (2026-12-ea-sku)

## Public API (no auth, published products only)
`GET /api/products` and `GET /api/products/{slug}` (inside `data` as before) gain one field:

| field | type | notes |
|---|---|---|
| `sku` | `string \| null` | Public EA ID, e.g. `"T10EA-0008"`. Format `T10EA-` + 4-digit zero pad (grows: `T10EA-10000`). `null` until an admin sets or backfills it. Nothing else changes. |

```json
{"data":{"id":8,"slug":"gold-breakout-pro-mt5","sku":"T10EA-0008","name":"Gold Breakout PRO MT5", "...": "..."}}
{"data":{"id":9,"slug":"no-id-yet","sku":null, "...": "..."}}
```
The frontend must be null-safe. JSON-LD: put `sku` in `offers.sku` only (not top level) and omit when null or no offers; escape `<` as before.

## Hub import `POST /api/internal/products/sync` (bearer internal key)
New optional body field `sku_suggestion` (`string|null`, max 32).
- Used only when the product is new or a draft AND its `sku` is still null AND the normalized value (trimmed, uppercased) matches the format AND is not taken by another EA.
- Otherwise ignored silently (response still success, info log). A re-import never changes an existing `sku`.
- In review / published products: nothing changes (`frozen: true`), as today.
- A raw `sku` key in the payload is never written; it is listed in the response `ignored_fields` (`["sku"]`) and logged.
- Response `data.sku` shows the stored value. Validation error on `sku_suggestion` (not a string, over 32 chars): 422 `{"message":..., "errors":{"sku_suggestion":[...]}}`.
