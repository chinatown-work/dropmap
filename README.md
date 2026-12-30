# Dropmap

**Version 0.1.1** (early release)

Open-source, self-hosted QR tracking for takeaway leaflets.

Print a QR on a menu, log where distributors drop flyers, then watch scans on an owner heatmap. This is an operations tool, not an ads platform.

**Public repo:** [github.com/chinatown-work/dropmap](https://github.com/chinatown-work/dropmap) (MIT).

## Routes

| Path | Purpose |
| --- | --- |
| `/` | Generate a QR code and check out |
| `/s/<code>` | Customer scan link printed on leaflets |
| `/d/<token>` | Driver link for logging drops |
| `/heatmap.html` | Dashboard with every QR code on this install |
| `/heatmap.html?demo=1` | Dashboard with sample data |
| `/admin/` | Operator console |
| `/webhook.php` | Stripe webhook |

Short URLs **`/s/`** (scan) and **`/d/`** (driver) are part of the public contract — do not rename them.

## Before you expose it

Dropmap has **no login**. Anyone who can reach the site can open `/heatmap.html` and `/admin/`, see owner emails and driver links, edit or delete accounts, and issue Stripe refunds when a Stripe key is set.

Keep it on a private network, or put access control in front of `/admin/`, `/heatmap_api.php`, `/dashboard.php` and `/qr_download.php` at your web server or reverse proxy. Leave `/s/` and `/d/` reachable by customers and drivers.

## Requirements

- PHP 8.1+ with `mysqli`, `curl`, `mbstring` and `openssl`
- MySQL 8 or MariaDB
- Apache with `mod_rewrite`, or nginx
- Outbound HTTPS to `api.postcodes.io` (postcode lookup) and `api.qrserver.com` (QR images)

Dropmap expects UK postcodes and phone numbers, and must be served from the root of a domain.

## Local by Flywheel

1. Create a site in Local, for example `drop-map` (domain `drop-map.local`).
2. Put this repository in the site's `app/` folder, so `app/public/` is the document root.
3. Create `config/.env`:

```bash
cp config/.env.example config/.env
```

Set `DB_USER=root`, `DB_PASS=root`, `DB_NAME=local` and `SITE_URL=http://drop-map.local`.

4. Start the site, choose **Open site shell**, and import the schema once:

```bash
mysql -u root -proot local < sql/schema.sql
```

5. **Open site** shows the homepage. **Dashboard** in the site nav opens `/heatmap.html`.

To make Local's **WP Admin** button open the operator console, add `public/wp-admin/index.php` (ignored by git):

```php
<?php header('Location: /admin/index.php');
```

## Self-host

```bash
cp config/.env.example config/.env
# edit DB_*, SITE_URL
mysql -u USER -p DATABASE < sql/schema.sql
```

Point the web root at `public/`. Keep `config/` outside it.

Apache uses `public/.htaccess`. On nginx, send unknown paths to `index.php`:

```nginx
index index.php index.html;
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### Billing

- `BILLING=off` (default) issues QR codes without payment. Checkout asks for an owner email.
- `BILLING=stripe` charges £20 per QR code. Set `STRIPE_SECRET_KEY`, add a webhook to `https://your-domain/webhook.php` for the `checkout.session.completed` event, and set `STRIPE_WEBHOOK_SECRET`. Without the signing secret the webhook accepts unsigned requests.

### Email

Dropmap builds the receipt email but ships without a production mail provider.

- Local mode (`localhost`, `127.0.0.1`, `*.local`, or a path under `/Local Sites/`) sends to an unauthenticated SMTP server such as Mailpit via `SMTP_HOST` and `SMTP_PORT`. If that fails, messages are saved under `public/_mail_out/`.
- Everywhere else, no email is sent. To deliver mail, edit `public/email_template.php`: implement `cw_send_email()` with your own provider, then return `true` from `cw_mail_enabled()`. Keep credentials in `config/.env`.

QR codes are still issued when email is not set up. Pages mention receipt emails only when `cw_mail_enabled()` returns `true`.

Preview the email layout at `/email_template.php`.

### Your contact details

Pages show `support@example.com` and sample terms. Replace them in `public/index.html`, `public/heatmap.html`, `public/legal.js` and `public/checkout_success.php`.

## Layout

```
public/          web root
config/          .env, database.php, algo/insights.php
sql/schema.sql   empty tables only
```

## Security

To report a vulnerability, see [SECURITY.md](SECURITY.md). Please do not report it in a public issue.

## Running your own instance

If you deploy Dropmap, you operate that instance and are responsible for it. In particular:

- Follow the data protection laws that apply to you, such as the UK GDPR. Dropmap stores owner email addresses, postcodes, drop locations and browser user agents.
- Replace the sample terms and privacy text in `public/legal.js` with your own.
- Follow the terms of any third-party services your instance uses, including postcodes.io, goQR.me (`api.qrserver.com`), Google Fonts, jsDelivr and Stripe.

## License

Copyright (c) 2026 Chinatown Work Ltd. Released under the [MIT License](LICENSE).

No customer data or API keys are included.

### Name and logo

The MIT License covers the code. It does not grant rights to the Chinatown Work name or logo. You are welcome to say that your project is based on Dropmap, but please do not present a fork or hosted instance as official or endorsed by Chinatown Work Ltd.
