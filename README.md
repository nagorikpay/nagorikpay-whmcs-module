<p align="center">
  <img src="https://raw.githubusercontent.com/nagorikpay/nagorikpay/main/assets/logo.png" alt="NagorikPay" width="340" />
</p>

# NagorikPay WHMCS Gateway Module

Accept payments in WHMCS through [NagorikPay](https://nagorikpay.com) (bKash, Nagad, Rocket, Upay and bank).

## Installation

1. Copy `modules/gateways/nagorikpay.php` to your WHMCS installation at `modules/gateways/nagorikpay.php`.
2. Copy `modules/gateways/callback/nagorikpay.php` to `modules/gateways/callback/nagorikpay.php`.
3. In WHMCS Admin, go to **Setup > Payments > Payment Gateways** (or **System Settings > Payment Gateways** on newer versions).
4. Activate **NagorikPay**.
5. Enter your NagorikPay **API Key** (from your brand in the NagorikPay merchant panel).
6. Optional but recommended: generate a **Webhook Secret** in the NagorikPay merchant panel (**Brands > Webhook Secret**) and enter it in the gateway settings so webhook signatures are verified.
7. Set the **Currency Rate** (USD to BDT) if your WHMCS invoices are in USD.
8. Save changes.

## Configuration

| Field | Description |
| --- | --- |
| API Key | Your NagorikPay brand API key |
| Webhook Secret | Optional. Verifies the HMAC-SHA256 signature on NagorikPay webhooks |
| Currency Rate | USD to BDT conversion rate, used only when the invoice currency is USD |

## How it works

- The customer clicks **Pay Now** on the invoice and is redirected to NagorikPay to complete the payment.
- NagorikPay sends a webhook to `modules/gateways/callback/nagorikpay.php`.
- The callback verifies the webhook signature (when a Webhook Secret is configured), then confirms the payment server-to-server with NagorikPay.
- The verified transaction, invoice and amount must all match before the payment is applied to the WHMCS invoice, in the invoice currency.

## Security notes

- The API key is never placed in URLs; the callback reads it from the WHMCS gateway settings.
- Amounts sent to the callback are never trusted — only the amount confirmed by the NagorikPay verify API is used.
- Each payment is bound to its invoice via metadata, so a completed payment cannot be replayed against a different or larger invoice.
- Duplicate transaction IDs are rejected by WHMCS.

## Support

- Website: https://nagorikpay.com
- Email: support@nagorikpay.com
- Developer docs: https://nagorikpay.com/developers
