# WMS

**Multi-tenant, multilingual Waste Management System** for East African operators, county governments, and platform owners.

Built by [Dev Reggy](https://reggydevelopers.com) · PHP 8.2+ · MySQL 8 / MariaDB 10.6 · No framework dependency

---

## Features at a Glance

| Area | What's included |
|---|---|
| **Multi-tenancy** | Operator / County / Platform tenant hierarchy, per-tenant settings, feature flags |
| **Customers & Billing** | Customers, properties, subscriptions, invoices, M-Pesa STK Push, wallet ledger |
| **Operations** | Zones, routes (with optimiser), schedules, vehicles, drivers, bins/QR, collection tasks with GPS/photo/customer confirmation proof and offline sync |
| **Waste Chain** | Waste records, hazard manifests, chain-of-custody, aggregation centres, buyback |
| **EPR** | Producer registry, EPR reports, compliance certificates |
| **USSD & SMS** | Session engine, multilingual menus, keyword routing, simulator, Africa's Talking |
| **Customer Portal** | Phone+OTP login, invoices, payments, service issue tickets, pickup requests |
| **REST API** | Bearer-token API for mobile/integration, 17 scopes, webhook delivery |
| **IoT** | Device management, telemetry ingestion, alert rules, firmware OTA |
| **Rewards** | Points rules, catalogue, redemptions |
| **Translations** | 11 locales (en/sw/rw/am/so/…), DB-driven with tenant overrides, glossary |
| **Reports** | Revenue, aging, collection performance, waste tonnage, route efficiency |
| **Privacy** | Data export (GDPR Art. 15), erasure (Art. 17), consent log |
| **County mode** | Aggregate cross-operator KPIs, compliance, expiring permits |
| **Platform mode** | Platform owner: all tenants, impersonation, global feature flags, health |
| **Fleet Maintenance** | Vehicle service logs, upcoming and overdue maintenance alerts, fuel logs, insurance and inspection expiry alerts |
| **Cron** | Invoice auto-gen, dunning, scheduling, notifications, webhooks, IoT roll-up |
| **Low-data mode** | Inline-CSS layout, no external assets — safe for 2G/EDGE |

---

## User Roles and Sign-In

Staff accounts sign in at /login. Their role and tenant permissions determine which staff pages and actions they can use.

| Role | Access |
|---|---|
| platform_owner | Platform-wide tenant management and system administration |
| super_admin | Full staff access within its own tenant |
| manager | Tenant operations administration, controlled by assigned permissions |
| finance_officer | Billing, invoices, payments, and payout workflows |
| dispatcher | Routes, schedules, and collection operations |
| driver, community_collector | Assigned field collection tasks |
| aggregation_clerk | Aggregation and buyback workflows |
| county_officer | County-level oversight and regulatory workflows |
| translator, language_reviewer | Translation editing and review |
| customer | No staff-dashboard permissions |

Customers use the separate portal at /portal/login, with phone-and-OTP or linked customer credentials. Portal authentication uses a separate customer session; customer accounts must not be promoted to staff merely to access the portal. Opening /dashboard with a customer staff role sends the user to the customer portal login.

---

## Quick Start

### Run with Docker (recommended for another PC)

Install Docker Desktop (Windows/macOS) or Docker Engine with the Compose plugin (Linux), then copy the project to the target PC. From the project directory, create a separate Docker environment file so your existing WAMP `.env` stays untouched:

```bash
cp .env.docker.example .env.docker
```

On Windows PowerShell, use `Copy-Item .env.docker.example .env.docker`. Edit `.env.docker`: replace both database passwords with different strong values, set a strong initial administrator password, generate `APP_KEY` and `SECRETS_KEY` as 64-character hexadecimal strings, and set `APP_URL` to the address users will open. For a new key in PHP, run `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` twice on any machine with PHP, then paste the two results. Keep `.env.docker` private and back it up securely; losing `SECRETS_KEY` makes encrypted tenant credentials unreadable.

Start the system:

```bash
docker compose --env-file .env.docker up --build -d
```

Open `http://localhost:8080` (or the remote PC's hostname/IP and configured `HTTP_PORT`). On first start the app waits for MySQL, applies database migrations, seeds initial data, and creates the administrator from `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`. Initial seeding runs only once for the persistent storage volume. To inspect startup messages use `docker compose --env-file .env.docker logs -f app`. To stop it use `docker compose --env-file .env.docker down`; this preserves the database and uploads. `docker compose --env-file .env.docker down -v` deletes those persistent volumes and their data.

Back up the database and uploaded files regularly. For example, `docker compose --env-file .env.docker exec -T db sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > wms.sql` exports the database; back up the `wms_storage` volume separately. For a public internet deployment, put a TLS reverse proxy in front and set `APP_URL` to the HTTPS domain and `SESSION_SECURE=true`.

### Run manually

```bash
# 1. Clone & install dependencies
git clone <repo> wms
cd wms
composer install --no-dev

# 2. Create database
mysql -u root -e "CREATE DATABASE wms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 3. Run the installer
open http://localhost/wms/public/install.php
# Follow the 6-step wizard: requirements → DB → .env → schema → seed → done

# 4. Delete the installer (security)
rm public/install.php
```

### Run locally with WAMP

1. Place the project at `C:\\wamp64\\www\\WMS` and select PHP 8.2 or newer from the WAMP tray menu. Enable `pdo_mysql`, `mbstring`, `openssl`, `sodium`, and `gd` for that PHP version.
2. Start Apache and MySQL from the WAMP tray menu. Ensure Apache's `rewrite_module` is enabled and `.htaccess` overrides are allowed for `www`.
3. Create a MySQL database named `wms` (utf8mb4). Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `.env` to match the local MySQL account. Set `APP_URL=http://localhost/WMS/public` and `SESSION_SECURE=false` for local HTTP.
4. Open `http://localhost/WMS/`; the root `.htaccess` redirects to the public front controller. The public URL also works directly at `http://localhost/WMS/public/`.

The application requires PHP 8.2+. WAMP's Apache currently uses PHP 8.4.15, but a new PowerShell window may still resolve `php` to another installation. After changing Windows' user `Path`, open a new terminal and check `php --version` and `composer --version`. For the current terminal only, run `$env:Path = 'C:\\wamp64\\bin\\php\\php8.4.15;' + $env:Path` before using PHP or Composer.

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for production setup.

---

## Directory Structure

```
wms/
├── app/
│   ├── Adapters/       # Payment, SMS, USSD, TaxInvoice adapters
│   ├── Controllers/    # HTTP controllers (Admin, Api, Auth, Customer, Driver, Public)
│   ├── Core/           # Framework kernel (Router, DB, Session, Request, Response…)
│   ├── Middleware/     # Auth, CSRF, Throttle, LowData, RBAC, API auth
│   ├── Models/         # Active-record style models
│   ├── Services/       # Business logic services
│   └── Views/          # PHP templates (layouts, admin/*, portal/*, public/*)
├── bin/
│   └── cron.php        # CLI cron runner
├── bootstrap/
│   └── app.php         # Application boot
├── config/
│   └── countries/      # Country packs (KE, UG, TZ, …)
├── database/
│   ├── migrations/     # Migration runner
│   ├── schema.sql      # Full DB schema (~90 tables)
│   └── seeders/        # Role, permission, locale, country seeders
├── docs/               # This documentation
├── lang/               # Translation files (en, sw, rw, am, so, om, …)
├── public/             # Web root (index.php, assets/, install.php)
├── routes/
│   ├── api.php         # REST API routes
│   └── web.php         # Web routes
├── storage/            # Uploads, logs (gitignored)
├── tests/              # PHPUnit test suite
└── .env.example        # Environment variable reference
```

---

## Requirements

| Requirement | Version |
|---|---|
| PHP | ≥ 8.2 |
| MySQL / MariaDB | ≥ 8.0 / 10.6 |
| Extensions | pdo_mysql, mbstring, openssl, sodium, json, gd |
| Composer | ≥ 2.x |
| Web server | Apache (mod_rewrite) or Nginx |

Optional: `ext-intl` for ICU number/date formatting.

---

## Running Tests

```bash
# Unit tests only (no DB required)
vendor/bin/phpunit --testsuite Unit

# All tests (requires wms_test DB — see docs/DEPLOYMENT.md)
vendor/bin/phpunit

# With coverage (requires Xdebug or PCOV)
vendor/bin/phpunit --coverage-text
```

---

## Cron Setup

```cron
# Run every minute — frequency locks prevent double-execution
* * * * * php /var/www/html/bin/cron.php all >> /var/log/wms-cron.log 2>&1
```

See [docs/CRON.md](docs/CRON.md) for all available jobs.

---

## Documentation Index

| File | Contents |
|---|---|
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Server setup, Nginx/Apache config, SSL, permissions |
| [docs/ENV.md](docs/ENV.md) | All `.env` variables |
| [docs/API.md](docs/API.md) | REST API reference |
| [docs/UAT_EVIDENCE.md](docs/UAT_EVIDENCE.md) | User acceptance test evidence record and sign-off template |
| [docs/OFFLINE_SYNCHRONISATION_EVIDENCE.md](docs/OFFLINE_SYNCHRONISATION_EVIDENCE.md) | Offline queue and synchronization evidence record |
| [docs/DEPLOYMENT_MIGRATION_EVIDENCE.md](docs/DEPLOYMENT_MIGRATION_EVIDENCE.md) | Deployment, migration, and smoke-test evidence record |
| [docs/CRON.md](docs/CRON.md) | Background jobs reference |

---

## Licence
