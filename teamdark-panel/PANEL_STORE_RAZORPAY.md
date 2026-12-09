# Team Dark Panel Store + Razorpay QR

## Server `.env`

Add these values to the existing `teamdark-panel/.env` file. Never commit live secrets.

```env
RAZORPAY_KEY_ID="rzp_test_REPLACE_ME"
RAZORPAY_KEY_SECRET="REPLACE_ME"
RAZORPAY_WEBHOOK_SECRET="REPLACE_WITH_RANDOM_WEBHOOK_SECRET"
```

Use `rzp_live_...` credentials for real UPI QR payments.

## Razorpay webhook

Configure this public HTTPS endpoint in Razorpay:

```text
https://YOUR_PANEL_DOMAIN/razorpay/panel-store-webhook
```

Use the exact same webhook secret as `RAZORPAY_WEBHOOK_SECRET` and enable QR/payment events used by the account. The handler verifies `X-Razorpay-Signature` with HMAC-SHA256 before doing anything. Checkout polling also independently fetches the QR payment list from Razorpay and only fulfils an exact-amount `captured` INR payment.

## Public flow

1. Login page shows **Buy Panel**.
2. Buyer selects 1/2/3 months.
3. Server creates a fixed-amount, single-use Razorpay UPI QR.
4. Browser polls the server; Razorpay is queried server-side.
5. After an exact captured payment, the server atomically creates:
   - one dedicated random `/connect/<token>` App API,
   - one one-use **Admin** referral attached only to that API,
   - the rental expiry timestamp.
6. Buyer uses the referral on the existing registration page.
7. Auth detects accounts created from paid-store referrals and denies web/API login after the rental expiry.

## Owner controls

Open:

```text
/owner/store
```

Owner can enable/disable purchases and change all three prices. Defaults are:

- 1 month: ₹49
- 2 months: ₹100
- 3 months: ₹150

The page also shows the latest 50 purchase records and whether Razorpay/webhook configuration is present, without exposing secrets.
