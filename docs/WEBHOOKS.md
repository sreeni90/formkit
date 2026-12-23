# Webhooks

FormKit can post every new response to up to three addresses per form, for example to a CRM, a spreadsheet script or a chat bot. Managers set them up on the form's **Webhooks** tab.

## What is sent

One `POST` per response and address, with a JSON body, sent after the response is saved:

```http
POST /hooks/formkit HTTP/1.1
Content-Type: application/json
User-Agent: FormKit-Webhooks/1
FormKit-Event: response.created
FormKit-Delivery: 3b0c1c2e-6f1e-4a53-9a43-6e1d2c3b4a5f
FormKit-Signature: t=1766484000,v1=5f2b…(64 hex characters)
```

```json
{
  "id": "3b0c1c2e-6f1e-4a53-9a43-6e1d2c3b4a5f",
  "type": "response.created",
  "created_at": "2026-12-23T10:00:00+00:00",
  "form": { "id": 1, "slug": "request-a-quote-ab12cd", "title": "Request a quote", "url": "https://forms.example.com/f/request-a-quote-ab12cd" },
  "response": {
    "receipt": "K3PX-9QWE-ZT4M",
    "received_at": "2026-12-23T10:00:00+00:00",
    "version": 2,
    "answers": [
      { "key": "f_email", "label": "Email", "type": "email", "value": "lead@example.com", "text": "lead@example.com" },
      { "key": "f_budget", "label": "Budget", "type": "single", "value": "o_large", "text": "$5k or more" },
      { "key": "f_plan", "label": "Site plan", "type": "file", "value": { "name": "plan.pdf", "size": 182044, "type": "application/pdf", "sha256": "9f86…" }, "text": "plan.pdf (178 KB)" }
    ]
  }
}
```

- `answers` lists only the fields that were answered, in form order, with the labels of the version the visitor saw. `value` keeps option keys and numbers as stored; `text` is what the inbox shows.
- Files are described, never sent. A manager downloads them from the response page.
- **Send a test event** posts `"type": "ping"` with `"response": null` and `"test": true`.
- `id` (also in `FormKit-Delivery`) stays the same across retries of one delivery. Use it to ignore a delivery you already processed.

## Check the signature

Each address has its own secret, starting `whsec_`. It is shown once when the webhook is added or the secret is replaced. The signature is an HMAC-SHA256 of the timestamp, a dot and the raw request body:

```
v1 = hex( HMAC_SHA256( secret, t + "." + raw_body ) )
```

Compare in constant time and refuse old timestamps so a captured request cannot be replayed later. PHP:

```php
$secret = getenv('FORMKIT_WEBHOOK_SECRET');
$body = file_get_contents('php://input');
parse_str(str_replace(',', '&', $_SERVER['HTTP_FORMKIT_SIGNATURE'] ?? ''), $sig);

$expected = hash_hmac('sha256', ($sig['t'] ?? '').'.'.$body, $secret);
if (! hash_equals($expected, $sig['v1'] ?? '') || abs(time() - (int) ($sig['t'] ?? 0)) > 300) {
    http_response_code(400);
    exit;
}
$event = json_decode($body, true);
// … store $event['response'] …
http_response_code(204);
```

Node.js:

```js
import crypto from 'node:crypto';

function verify(rawBody, header, secret) {
    const parts = Object.fromEntries(header.split(',').map((p) => p.split('=')));
    const expected = crypto.createHmac('sha256', secret).update(`${parts.t}.${rawBody}`).digest('hex');
    const fresh = Math.abs(Date.now() / 1000 - Number(parts.t)) <= 300;
    return fresh && expected.length === parts.v1?.length
        && crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1));
}
```

Use the raw body exactly as received; parsing and re-encoding the JSON changes it.

## Answers, retries and the log

Any `2xx` answer counts as delivered. Anything else, a redirect, a timeout (5 seconds, 3 to connect) or a connection error counts as failed. A failed delivery is retried after 1, 5, 15, 60 and 180 minutes, so six tries in about four and a half hours, as long as cron runs `schedule:run` every minute. After that it is marked failed; **Retry now** in the log tries once more. Test events are not retried.

A delivery for a response that has since been deleted, or is past the form's retention period, is cancelled rather than sent. Pausing an address cancels its waiting deliveries at their next try, and responses that arrive while it is paused are not sent to it. Removing an address deletes its log.

The log on the **Webhooks** tab shows the last 50 deliveries with their HTTP status, number of tries and a plain-words reason. Rows older than 30 days are deleted daily. Response bodies from the receiver are not stored.

## Which addresses are allowed

- `https://` only, on port 443 or 8443, with no user name or password in the address.
- The host name must resolve to public addresses. Loopback, private (10/8, 172.16/12, 192.168/16, fc00::/7), link-local (169.254/16, fe80::/10), carrier-grade NAT (100.64/10), multicast and other reserved ranges are refused, including IPv4 written inside IPv6. This keeps a manager from pointing FormKit at the server's own network or a cloud metadata address.
- The check runs when the address is added and again before every delivery, and the request goes to the exact IP that was checked, so a DNS change between the check and the request cannot redirect it.
- Redirects are not followed.

For local development only, `.env` can allow plain http and private addresses:

```dotenv
FORMKIT_WEBHOOKS_ALLOW_HTTP=true
FORMKIT_WEBHOOKS_ALLOW_PRIVATE=true
```

Never set these on a server that other people use.

## Limits and settings

All in `config/formkit.php` under `webhooks`: addresses per form (3), timeouts, the retry delays, allowed ports and the log period.
