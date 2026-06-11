# api-school-managment

Laravel API for the school management SaaS (Mexico-focused, money-led wedge): tuition billing, collections, caja, payment links (Mercado Pago/Conekta-ready), CFDI 4.0 with complemento IEDU + REP (PAC driver, Facturama sandbox-ready), WhatsApp reminders (Meta Cloud driver), admissions, reinscripción, Excel/CSV migration engine, CONTPAQi-friendly póliza export and a KPI dashboard.

Multi-tenant: one tenant = one school. `Authorization: Bearer` (Sanctum) + `X-Tenant` header on every authenticated request. ULID primary keys. All external integrations sit behind per-tenant drivers (`fake` drivers make the full flow work with zero credentials).

## Stack

Laravel 13 · PHP 8.3+ · Postgres 16 · Redis (queues via Horizon) · Pest · Pint

## Local setup

```bash
composer install
cp .env.example .env && php artisan key:generate
# Postgres on 127.0.0.1:5433 (dev cluster), databases school_api + school_api_test
php artisan migrate:fresh --seed
php artisan serve            # http://localhost:8000
php artisan horizon          # queues
```

Demo login (seeder): `director@demo.mx` / `password` (Owner) and `secretaria@demo.mx` / `password` (Secretary).

## Tests

```bash
php artisan test
```

Conventions: `docs/conventions.md`. Deployment: `docs/deployment.md`.

## Scheduled jobs

`charges:generate {period}` (monthly), `charges:apply-late-fees` (daily), `reminders:dispatch` (daily 9:00) — see `routes/console.php`; requires the cron `schedule:run` entry in production.
