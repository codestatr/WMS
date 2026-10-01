# Environment Variables Reference

All variables are read from the `.env` file in the project root.
Copy `.env.example` to `.env` and fill in your values.
The installer wizard generates a `.env` automatically.

---

## Application

| Variable | Default | Description |
|---|---|---|
| `APP_ENV` | `production` | `production` or `local` (enables debug output) |
| `APP_URL` | `http://localhost` | Full base URL, no trailing slash |
| `APP_KEY` | — | `base64:` prefixed 32-byte random key for session encryption. **Required.** |
| `SECRETS_KEY` | — | 64-char hex key for `sodium_crypto_secretbox` (tenant secrets encryption). **Required.** |
| `LOG_LEVEL` | `info` | `debug`, `info`, `warning`, `error` |
| `LOG_CHANNEL` | `file` | `file` or `stderr` |

---

## Database

| Variable | Default | Description |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `wms` | Database name |
| `DB_USER` | `root` | Database username |
| `DB_PASS` | _(empty)_ | Database password |

---

## Cron / Background Jobs

| Variable | Default | Description |
|---|---|---|
| `CRON_SECRET` | — | Secret token for the HTTP cron endpoint (`public/cron.php?secret=…`). Required to use HTTP trigger. |

---

## SMS (Africa's Talking)

| Variable | Description |
|---|---|
| `AT_API_KEY` | Africa's Talking API key (set per-tenant via Settings → Integrations) |
| `AT_USERNAME` | Africa's Talking username |
| `AT_SMS_ENV` | `sandbox` or `production` |
| `AT_SENDER_ID` | Alphanumeric sender ID (max 11 chars) |

> These can also be set per-tenant in the admin panel under **Settings → Integrations**.
> The `.env` values act as system-wide defaults.

---

## M-Pesa / Daraja

Configure Daraja per tenant in **Settings → Integrations**. Consumer key, consumer secret, passkey, initiator name, and initiator password are stored encrypted in `tenant_secrets`. Set shortcode, environment (`sandbox` or `production`), and STK transaction type (`CustomerPayBillOnline` for Paybill or `CustomerBuyGoodsOnline` for Till) in tenant settings. Production payouts require the matching Safaricom certificate in `storage/certs/`.

---

## KRA eTIMS (Kenya)

| Variable | Description |
|---|---|
| `KRA_ETIMS_DEVICE_SERIAL` | Assigned device serial number |
| `KRA_ETIMS_TAXPAYER_PIN` | KRA taxpayer PIN |
| `KRA_ETIMS_PRIVATE_KEY_PATH` | Absolute path to PEM private key on the server |
| `KRA_ETIMS_SANDBOX` | `true` or `false` |

> [VERIFY] all eTIMS credentials with the KRA developer portal.
> Set `KRA_ETIMS_SANDBOX=false` only after successful sandbox testing.

---

## Email (SMTP)

| Variable | Default | Description |
|---|---|---|
| `SMTP_HOST` | — | SMTP server hostname |
| `SMTP_PORT` | `587` | SMTP port (587 = STARTTLS, 465 = SSL) |
| `SMTP_USER` | — | SMTP username |
| `SMTP_PASS` | — | SMTP password |
| `SMTP_FROM_EMAIL` | — | From address for system emails |
| `SMTP_FROM_NAME` | `WMS` | From display name |
| `SMTP_ENCRYPTION` | `tls` | `tls` or `ssl` |

> The `NotificationDispatcher` currently uses PHP's `mail()` function.
> Set these variables and update the dispatcher to use PHPMailer for production.

---

## IoT

| Variable | Description |
|---|---|
| `IOT_ENABLED` | Global default for `iot_enabled` feature flag (`true`/`false`) |

Per-tenant IoT settings are managed via feature flags in the admin panel.

---

## Feature Flags (global defaults)

Override global feature flag defaults via environment:

```env
# These set global defaults — tenant overrides take precedence
FEATURE_IOT_ENABLED=false
FEATURE_EPR_MODULE=true
FEATURE_LOW_DATA_DEFAULT=false
```

> Feature flags are also manageable from **Platform Admin → Feature Flags**.

---

## Full `.env.example`

```env
# Application
APP_ENV=production
APP_URL=https://wms.yourdomain.com
APP_KEY=base64:CHANGE_ME_32_BYTES
SECRETS_KEY=CHANGE_ME_64_HEX_CHARS
LOG_LEVEL=info
LOG_CHANNEL=file

# Database
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=wms
DB_USER=wms
DB_PASS=

# Cron
CRON_SECRET=CHANGE_ME

# SMS (Africa's Talking)
AT_API_KEY=
AT_USERNAME=sandbox
AT_SMS_ENV=sandbox
AT_SENDER_ID=WMS

# M-Pesa
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_SHORTCODE=
MPESA_PASSKEY=

# KRA eTIMS [VERIFY before production]
KRA_ETIMS_DEVICE_SERIAL=
KRA_ETIMS_TAXPAYER_PIN=
KRA_ETIMS_PRIVATE_KEY_PATH=
KRA_ETIMS_SANDBOX=true

# SMTP
SMTP_HOST=
SMTP_PORT=587
SMTP_USER=
SMTP_PASS=
SMTP_FROM_EMAIL=noreply@yourdomain.com
SMTP_FROM_NAME=WMS
SMTP_ENCRYPTION=tls
```
