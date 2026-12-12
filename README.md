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

1. **Servers → Pterodactyl**: panel URL + Application API key → *Save & test*.
2. **Products → New**: pick server type, choose nest/egg/node/allocation from the live
   dropdowns, set per-cycle prices.
3. **Gateways → Stripe**: restricted key (`rk_…`) + publishable key (`pk_…`) → *Test
   connection*. Grant **Write** on: Checkout Sessions, Setup Intents, PaymentIntents,
   Webhook Endpoints (+ Refunds for panel refunds).
4. **Settings**: company details (printed on invoices), currencies, taxes, SMTP mail,
   notifications (Discord/Telegram), referral %, Turnstile keys.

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

Jobs: suspend expired (every 5 min), renewal invoices + auto-charges (daily),
terminate after grace (daily), panel sync (hourly).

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
It runs weekly via the scheduler — back up `storage/app/public`
(product images) alongside it, e.g.:

```bash
php artisan db:show # sanity check
php artisan billing:backup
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
