# Bangla QR Partner API

Create and manage Bangla QR codes for merchants you are linked to, and get notified when they are paid.

* Base URL: `https://<your-host>/api/partner/v1`
* Format: JSON over HTTPS. Amounts are decimal strings in BDT (`"250.00"`), timestamps are ISO 8601.
* Machine-readable spec: `public/openapi/partner-api.yaml` (import into Postman, Insomnia or a code generator).

## 1. Get access

An administrator creates an API client for you (Admin → API clients) and gives you:

1. an **API key** (`bqr_live_…`), shown once. We store only a hash; if you lose it, ask for a rotation,
2. the **merchants** you may issue QR codes for (you can only act for linked merchants),
3. your **permissions** (`qr:create`, `qr:read`, `qr:disable`, `transactions:read`, `merchants:read`),
4. optionally an IP allow-list, a rate limit (default 60 requests/minute) and a webhook URL with its signing secret.

## 2. Authenticate

```
Authorization: Bearer bqr_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

Keep the key on your server. Never ship it in a mobile app or browser code.

## 3. Create a QR code

```bash
curl -X POST https://host/api/partner/v1/qr \
  -H "Authorization: Bearer $BQR_KEY" -H "Content-Type: application/json" \
  -d '{
    "merchant_code": "BQ12345678",
    "type": "dynamic",
    "amount": 1250.00,
    "label": "Order 1042",
    "expires_in": 30,
    "external_ref": "order-1042"
  }'
```

| Field | Required | Notes |
|---|---|---|
| `merchant_code` | yes | A merchant you are linked to, and that is approved. |
| `type` | yes | `static` (payer enters the amount) or `dynamic` (fixed amount, single use). |
| `label` | yes | Up to 80 characters. Shown to the merchant. |
| `amount` | dynamic only | 1 to 500,000. Not allowed for `static`. |
| `expires_in` | no, dynamic only | Minutes, 1 to 10,080. Default 30. |
| `external_ref` | no | Your own ID (letters, digits, `. _ : -`, max 64). Makes the call idempotent, see below. |

Response `201`:

```json
{ "data": {
    "id": "01j9z3k6m8q4v2x7c5b1n0a9rt",
    "type": "dynamic",
    "merchant_code": "BQ12345678",
    "label": "Order 1042",
    "external_ref": "order-1042",
    "reference": "INV7K2M9QX4LA",
    "amount": "1250.00",
    "currency": "BDT",
    "status": "active",
    "expires_at": "2026-12-14T10:30:00+06:00",
    "payload": "00020101021226...6304ABCD",
    "image_url": "https://host/api/partner/v1/qr/01j9z3k6m8q4v2x7c5b1n0a9rt/image",
    "created_at": "2026-12-14T10:00:00+06:00"
} }
```

**Showing the QR:** render `payload` (the Bangla QR / EMV string) with any QR library, or fetch `image_url` (SVG, send your key; optional `?size=128..1024`), or add `?include=svg` to the request to get `image_svg` inline.

### Idempotency

Send an `external_ref` and retries are safe. Repeating a request with the same `external_ref` and the same merchant, type and amount returns the original QR with `200` and the header `Idempotent-Replay: true`. Reusing it with different details returns `409 external_ref_conflict`. Use a unique `external_ref` per order or invoice.

## 4. Other endpoints

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /merchants` | `merchants:read` | Merchants you are linked to and whether each can issue QR codes now. |
| `GET /qr` | `qr:read` | Your QR codes. Filters: `merchant_code`, `external_ref`, `type`, `status` (`active`, `used`, `disabled`, `expired`), `per_page` (max 100), `page`. |
| `GET /qr/{id}` | `qr:read` | One QR code. Includes `payment` once a dynamic QR has been paid. |
| `GET /qr/{id}/image` | `qr:read` | SVG image. |
| `POST /qr/{id}/disable` | `qr:disable` | Stop accepting payments on the QR. A paid dynamic QR returns `409 qr_already_used`. |
| `GET /transactions` | `transactions:read` | Payments made on your QR codes. Filters: `merchant_code`, `qr_id`, `status`, `from`, `to`, `per_page`. |

You only ever see QR codes and payments that your own client created. Other IDs return `404`.

## 5. Webhooks

If a webhook URL is configured, we `POST` an event when a payment is recorded against a **dynamic** QR code you created.

> Payments on static QR codes are not attributed to a client (the scheme does not tell us which printed code was scanned). Poll `GET /transactions` or use dynamic QR codes for anything you must reconcile per order.

```json
{
  "id": "evt_01j9z3p0c3m8h5d6y2k1w7r4ne",
  "type": "payment.succeeded",
  "created_at": "2026-12-14T10:07:41+06:00",
  "data": {
    "qr_id": "01j9z3k6m8q4v2x7c5b1n0a9rt",
    "external_ref": "order-1042",
    "merchant_code": "BQ12345678",
    "txn_ref": "PSP88123",
    "amount": "1250.00",
    "currency": "BDT",
    "channel": "bkash",
    "status": "success",
    "paid_at": "2026-12-14T10:07:40+06:00"
  }
}
```

Event types: `payment.succeeded`, `payment.failed`. Respond with any `2xx` within 10 seconds. Otherwise we retry up to 5 times with increasing delays (30 s, 2 min, 10 min, 1 h). Events can arrive more than once and out of order: deduplicate on the event `id` (or `txn_ref`).

### Verify the signature

Each request carries `X-BQR-Signature: t=<unix time>,v1=<hex>` where `v1 = HMAC_SHA256(secret, "<t>.<raw request body>")`. Use the raw bytes of the body, reject timestamps older than 5 minutes, and compare in constant time.

```php
// PHP
$header = $_SERVER['HTTP_X_BQR_SIGNATURE'] ?? '';
parse_str(str_replace(',', '&', $header), $p);            // t, v1
$raw = file_get_contents('php://input');
$ok = isset($p['t'], $p['v1'])
   && abs(time() - (int) $p['t']) < 300
   && hash_equals(hash_hmac('sha256', $p['t'].'.'.$raw, $secret), $p['v1']);
```

```js
// Node.js (Express: use express.raw({type: 'application/json'}))
const crypto = require('crypto');
function verify(rawBody, header, secret) {
  const p = Object.fromEntries(header.split(',').map(s => s.split('=')));
  const expected = crypto.createHmac('sha256', secret).update(`${p.t}.${rawBody}`).digest('hex');
  return Math.abs(Date.now() / 1000 - Number(p.t)) < 300 &&
         crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(p.v1));
}
```

```python
# Python
import hmac, hashlib, time
def verify(raw: bytes, header: str, secret: str) -> bool:
    p = dict(part.split("=", 1) for part in header.split(","))
    expected = hmac.new(secret.encode(), p["t"].encode() + b"." + raw, hashlib.sha256).hexdigest()
    return abs(time.time() - int(p["t"])) < 300 and hmac.compare_digest(expected, p["v1"])
```

## 6. Errors

Every error has the same shape:

```json
{ "error": { "code": "validation_failed", "message": "The request is invalid.", "details": { "amount": ["The amount field is required when type is dynamic."] } } }
```

| HTTP | `code` | Meaning |
|---|---|---|
| 401 | `unauthenticated`, `invalid_api_key` | Missing, wrong or revoked key. |
| 403 | `ip_not_allowed` | Request came from an address outside your allow-list. |
| 403 | `insufficient_scope` | Your key lacks the permission for this endpoint. |
| 403 | `merchant_not_linked` | You are not linked to that merchant (or it does not exist). |
| 404 | `not_found` | Unknown ID, or it belongs to another client. |
| 409 | `merchant_not_active` | The merchant is pending, suspended or rejected. |
| 409 | `external_ref_conflict` | `external_ref` already used with different details. |
| 409 | `qr_already_used` | The dynamic QR has been paid. |
| 422 | `validation_failed` | Bad input. See `details`. |
| 429 | `rate_limited` | Slow down. See `Retry-After`. Every response carries `X-RateLimit-Limit` and `X-RateLimit-Remaining`. |

## 7. Operating notes

* Run a queue worker (`php artisan queue:work`) for webhooks. Failed deliveries can be resent from Admin → API clients → the client.
* Rotating a key invalidates the old one at once. Revoking a client stops its key and its webhooks.
* Production webhook URLs must be HTTPS and resolve to a public address.
