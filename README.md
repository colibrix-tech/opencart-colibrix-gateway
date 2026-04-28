# Colibrix Gateway for OpenCart 4.1

Payment extension for OpenCart 4.1.x.x with Colibrix Gateway card and APM checkout.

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

1. Build or take the ready package `build/colibrix_gateway.ocmod.zip`.
2. In Admin, open `Extensions -> Installer` and upload `build/colibrix_gateway.ocmod.zip`.
3. In `Extensions -> Installer`, click `Install`.
4. In `Extensions -> Extensions -> Payments`, install `Colibrix Gateway`.
5. Open module settings and set:
   - API Base URL
   - Project ID
   - API Key
   - Signature Key
   - enabled payment methods
   - pending, paid, and failed order statuses
6. Enable the extension.

## Webhook URL

- OpenCart 4.1.x.x: `https://example.com/index.php?route=extension/colibrix_gateway/payment/colibrix_gateway.notify`

## Notes

- Production mode requires an HTTPS API Base URL.
- Target release: OpenCart `4.1.0.3` (released March 24, 2026).
- The gateway request signature follows the existing PrestaShop reference: `sha256(json_body + signature_key)`.
- Webhook signature verification follows the same `sha256(raw_body + signature_key)` format.
- The OpenCart core does not expose one consistent authenticated refund hook across all supported installs, so this package does not trigger gateway refunds automatically.
