# Bank of Maldives (BML Connect v2) for WooCommerce

**New & Updated for BML Connect API v2 (2026)** — A lightweight, zero-dependency WooCommerce payment gateway plugin for the **Bank of Maldives (BML Connect)** Redirect Integration API.

## Features
- **Updated BML Connect API v2** (`POST /public/v2/transactions`) — supports both **UAT Sandbox** and **Live Production** environments (plus a Local Simulation mode for offline dev testing).
- **SHA-256 Webhook Verification + Authoritative Re-Query** — uses webhooks (`/?wc-api=bml_connect_webhook`) as the primary confirmation method, verifies `X-Signature` (`SHA-256(nonce + timestamp + apiKey)`), and re-queries `GET /public/v2/transactions/{id}` before marking orders paid.
- **MVR & USD Support** — automatically uses your WooCommerce store currency and converts totals to minor units.
- **BML Compliance Ready** — includes official full-color card brand marks (American Express, Visa, Mastercard, Maestro, UnionPay) and optional Merchant Outlet Country (Republic of Maldives) & Currency disclosure on Checkout.
- **WooCommerce HPOS Compatible** — declares full compatibility with High-Performance Order Storage.

## Installation
1. Download `bml-connect-woocommerce.zip` from the [Releases](https://github.com/alymahryn/bml-connect-woocommerce/releases) page.
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**, upload the ZIP file, and click **Activate**.
3. Go to **WooCommerce → Settings → Payments → Bank of Maldives (BML Connect v2)**.
4. Select **UAT Sandbox** (for testing) or **Live Production**, paste your **BML Connect API Key** (from BML Merchant Portal → **Connect → Apps**), and click **Save changes**.

## Webhook URL
The plugin sends the webhook URL automatically on every transaction. If you also configure a global webhook in the BML Merchant Portal, use:
```
https://your-domain.com/?wc-api=bml_connect_webhook
```

## License
GPL-2.0-or-later
