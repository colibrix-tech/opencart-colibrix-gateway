# Colibrix Gateway for OpenCart 2.3

Payment extension for OpenCart 2.3 with Colibrix Gateway card and APM checkout.

## Included flows

- Card payment via `/payment_page`.
- APM payment via `/apm/payment`.
- Pending order status before customer redirect.
- Signed single-use checkout token.
- Signed return URL to OpenCart `checkout/success`.
- Webhook validation with `X-Signature`.
- Webhook replay protection by raw body digest.
- Monotonic payment status transitions.
- Sanitized storage of payment request/response metadata.
- Admin configuration for credentials, method labels, order statuses, geo zone, test mode, and debug logging.

## Install

1. Copy `admin`, `catalog`, and `system` into the OpenCart store root.
2. In Admin, open `Extensions -> Payments`.
3. Install `Colibrix Gateway`.
4. Open module settings and set:
   - API Base URL
   - Project ID
   - API Key
   - Signature Key
   - enabled payment methods
   - pending, paid, and failed order statuses
5. Enable the extension.

## Local Docker Check

Start a disposable OpenCart 2.3.0.2 shop:

```sh
docker compose up --build
```

Then open:

- Store: `http://localhost:8080/`
- Admin: `http://localhost:8080/admin/`
- Admin login: `admin` / `admin123`

The container downloads OpenCart, installs it against MySQL 5.7, and copies the current plugin files into the shop on every web container start. Install and enable `Colibrix Gateway` under `Extensions -> Payments`.

To reset the local shop and database:

```sh
docker compose down -v
```

## Webhook URL

- OpenCart 2.3: `https://example.com/index.php?route=extension/payment/colibrix_gateway/notify`

## Notes

- Production mode requires an HTTPS API Base URL.
- The gateway request signature follows the existing PrestaShop reference: `sha256(json_body + signature_key)`.
- Webhook signature verification follows the same `sha256(raw_body + signature_key)` format.
- The OpenCart core does not expose one consistent authenticated refund hook across all 2.x installs, so this package does not trigger gateway refunds automatically.
