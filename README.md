# Devliopay — Hosting Billing & Pterodactyl Automation

Laravel billing system for game hosting: storefront, cart, Stripe, wallet, coupons,
tickets, referrals, Pterodactyl provisioning (create / suspend / unsuspend / terminate / upgrade),
drop-in `gateways/` + `Servers/` + `themes/` extensions, Arabic + English.

## Requirements

- PHP 8.3+ with extensions: curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql/pdo_sqlite, zip
- Composer 2
- MySQL/MariaDB (production) or SQLite (local dev)
- A Pterodactyl panel + Application API key (for provisioning)
- Stripe account with a **restricted key** (`rk_…`)

## Quick Install (Ubuntu / Debian VPS)

Copy and paste this single command on a fresh Ubuntu/Debian server:

```bash
curl -fsSL https://raw.githubusercontent.com/Bebonaiem/devpay/master/install.sh | sudo bash
```

The interactive installer sets up **everything** automatically:
- PHP 8.3 + required extensions, Composer 2, Nginx, Supervisor (queue worker), and Cron (scheduler)
- Choice of **Domain** (with optional free **Let's Encrypt HTTPS SSL**) or **Server IP** (HTTP + custom port)
- Choice of **MariaDB/MySQL** (auto-created with strong random password) or **SQLite**
- Site name, default language (`en` / `ar`), base currency (`USD` / `EUR` / `EGP`)
- Admin email & strong password (never stored in `.env`)
- Optional company details (invoices), SEO meta, referral %, SMTP email, Pterodactyl panel, and Stripe keys
- Runs migrations, seeds, caches config/routes/views, and executes `php artisan billing:doctor`

> To install a specific release tag (e.g. `v1.0.0`):
> ```bash
> curl -fsSL https://raw.githubusercontent.com/Bebonaiem/devpay/v1.0.0/install.sh | sudo DEVLIOPAY_REF=v1.0.0 bash
> ```

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# SQLite (dev default) — for MySQL, set DB_* in .env instead
php artisan migrate --seed
php artisan serve
```

Seeded admin: `admin@devliopay.test` / `password` (override with `ADMIN_EMAIL` / `ADMIN_PASSWORD`
env vars before seeding). Change the password immediately.

## Configuration (Admin panel)

1. **Servers → Pterodactyl**: panel URL + Application API key → *Save & test*. Add the
   panel **Client API key** (`ptlc_…`, root admin recommended) for customer power
   actions (start/stop/restart/kill). Docker image, startup command and egg variables
   always come from the panel egg at provisioning; allocations are auto-assigned.
2. **Products → New**: pick server type (+ optional server instance), egg/location are
   resolved from the live panel, set per-cycle prices, stock, config options and
   custom fields.
3. **Gateways → Stripe**: restricted key (`rk_…`) + publishable key (`pk_…`) → *Test
   connection*. Grant **Write** on: Checkout Sessions, Setup Intents, PaymentIntents,
   Webhook Endpoints (+ Refunds for panel refunds).
4. **Settings**: company details (printed on invoices), currencies + exchange rates,
   taxes, SMTP mail, notifications (Discord/Telegram), referral %, Turnstile keys.

Prices are defined once in the base currency (`DEVLIOPAY_CURRENCY`). Each invoice
freezes in the customer's currency at creation (base amounts + rate kept in
`meta['fx']`); wallet balances are tracked per currency and renewals/upgrades bill in
the service's original currency. Customers can also mint scoped **API clients**
(machine credentials) from Saved cards → API clients.

## Webhooks & renewals

- Stripe sends `checkout.session.completed` / `payment_intent.payment_failed` /
  `charge.refunded` to `/webhooks/stripe`. On a public `https://` domain press
  **Auto-create webhook + secret** in the Stripe settings; locally use
  `stripe listen --forward-to <app-url>/webhooks/stripe`.
- If a webhook never arrives (localhost, delays), the checkout success page verifies
  payment directly with Stripe — fulfillment is not webhook-dependent.
- Saved cards are charged automatically for due renewals by the daily `billing:renew` job.

## Scheduler (production cron)

```
* * * * * cd /path/to/devliopay && php artisan schedule:run >> /dev/null 2>&1
```

Jobs: suspend expired (every 5 min), renewal invoices + saved-card auto-charges
(daily 03:10), terminate after grace (daily 03:30), panel sync (hourly),
provisioning retries (hourly), abandoned-cart reminders (daily 04:00),
database backup with files (weekly, Sunday 02:00), activity/email log
pruning (monthly, older than 90 days).

## Queue worker (production)

Mail + outgoing webhooks are queued. With `QUEUE_CONNECTION=sync` (dev default) they run
inline; in production use database (or redis) and run:

```bash
php artisan queue:work --tries=3
```

Restart the worker after changing settings (it caches config in memory).

## Backups

`php artisan billing:backup` writes a timestamped database dump to
`storage/app/private/backups/` (SQLite file copy, or `mysqldump` for
MySQL/MariaDB) and prunes all but the newest `--keep` (default 7).
Add `--files` to also zip the uploaded files (public product images plus
the private invoice proofs and ticket attachments) as `files-{stamp}.zip`
in the same folder — the weekly scheduled run already includes them:

```bash
php artisan db:show # sanity check
php artisan billing:backup --files
```

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL=https://…`
- MySQL, `SESSION_DRIVER=database` (or redis), cache/config warmed
- Cron + queue worker running (supervisor)
- Stripe **live** restricted key + auto-created webhook endpoint
- SMTP driver (not `log`), test email from Settings
- Backups verified by restoring once

## Testing

```bash
php artisan test --compact   # full suite (billing, provisioning, webhooks, UI, i18n)
vendor/bin/pint --dirty      # code style
```

## Layout

- `app/` — models, controllers, services (`BillingService`, `ProvisioningService`, …)
- `gateways/*/` — payment extensions: `config.json` + `Gateway.php` (see `gateways/Stripe`)
- `Servers/*/` — panel integrations: `config.json` + `Server.php` (see `Servers/Pterodactyl`)
- `themes/*/` — storefront themes: `theme.json` + `views/` + `assets/` (see `themes/default`)
- `routes/` — `web.php` (store), `admin.php` (panel), `api.php` (Sanctum REST)
