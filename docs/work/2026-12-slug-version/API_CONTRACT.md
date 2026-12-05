# API contract changes (2026-12-slug-version)

Public API: unchanged shape. `/api/products` and `/api/products/{slug}` expose only the current `slug`.
Old product URLs are served through the existing `GET /api/redirects` (`{data:[{from,to,status}]}`), e.g.
`{"from":"/product/one-shoot-ai-mt5-v616","to":"/product/one-shoot-ai-mt5","status":301}`. Single hop, no chains, no loops.

Hub import `POST /api/internal/products/sync` (bearer internal key): slug owned by another external_id returns 422:
```json
{"message":"The slug \"x\" is already used by another product (Name, ea-hub:ea:9). Nothing was changed. ... Suggested free slug: x-2.",
 "errors":{"slug":["Slug already used by another product."]},"suggested_slug":"x-2"}
```
`suggested_slug` is always present on this 422. Nothing is written.
