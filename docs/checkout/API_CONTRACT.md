# BFX Checkout API Contract

## `GET /api/products/{slug}`

The product JSON response includes `buy_url` (built by `CheckoutUrlBuilder`) and never exposes the raw `checkout_product_id` or `checkout_variation_id`.

### `buy_url` populated

```json
{
  "slug": "gold-titan-ea-v20",
  "name": "Gold Titan EA",
  "buy_url": "https://bestforextool.com/checkout/?add-to-cart=1261&utm_source=top10ea&utm_medium=product_page&utm_campaign=gold-titan-ea-v20",
  "is_purchasable": true
}
```

### `buy_url` null (no checkout ID set)

```json
{
  "slug": "new-ea-v10",
  "name": "New EA",
  "buy_url": null,
  "is_purchasable": false
}
```

`checkout_product_id` is NEVER present in the public API response.

---

## `POST /api/products/{slug}/buy-click`

Records a checkout button click for analytics. Throttled to 10 requests/minute per IP.

### Request

```
POST /api/products/gold-titan-ea-v20/buy-click
Content-Type: application/json

{ "medium": "product_page" }
```

`medium` is optional (defaults to `product_page`). Allowed values: `product_page`, `listing_card`.

### Response — 204 No Content (success)

No response body.

### Response — 404 Not Found

```json
{ "message": "No query results for model [App\\Models\\Product] gold-titan-ea-v20" }
```

### Response — 422 Unprocessable Entity (invalid medium)

```json
{
  "message": "The selected medium is invalid.",
  "errors": { "medium": ["The selected medium is invalid."] }
}
```

### Response — 429 Too Many Requests (throttled)

No body. Retry after the interval in the `Retry-After` header.

---

## Click stats widget (ea-hub)

Click counts live in ea-store (`checkout_clicks` table). ea-hub does not yet expose a column for this.
See `TODO(BFX-clicks)` in `app/Filament/Resources/Eas/Tables/EasTable.php`.
Implement once ea-store adds a `/api/internal/products/click-stats` endpoint.
