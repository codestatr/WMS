# Software Design Specification (SDS)

## Document control

| Field | Value |
|---|---|
| System | East Africa Waste Management System (WMS) |
| Version | 1.0 - codebase-aligned draft |
| Date | 23 October 2026 |
| Status | Draft for technical review |

## 1. Purpose and design scope

This document describes the structure visible in the WMS repository and the principal runtime flows. It is a design record for the current PHP application, not a claim that every module or production deployment has been independently audited. The design follows `app/`, `routes/`, `database/`, `bootstrap/`, `public/`, and `cron/`.

## 2. Architecture overview

WMS is a modular monolithic web application. It deploys as one PHP application with a relational database. Browser routes and API routes enter through the front controller, pass middleware, invoke a controller or closure, use services/models for business work, and render a PHP view or JSON response. Provider-specific behavior is behind adapter interfaces where supplied. Scheduled work runs as CLI cron jobs.

```mermaid
flowchart TD
  Browser[Staff / Customer / Field Browser] --> Web[public/index.php]
  Client[External API Client / Provider Callback] --> Web
  Web --> Bootstrap[bootstrap/app.php]
  Bootstrap --> Router[Router + Request/Response]
  Router --> MW[Middleware: tenant, locale, auth, CSRF, RBAC, API auth]
  MW --> Controllers[Controllers]
  Controllers --> Services[Business Services]
  Services --> Models[Models / Database]
  Models --> DB[(MySQL / MariaDB)]
  Controllers --> Views[PHP Views]
  Services --> Adapters[Payment / SMS / USSD / Tax / IoT adapters]
  Cron[bin/cron.php + cron jobs] --> Services
  Cron --> DB
```

## 3. Component design

| Component | Location | Responsibility |
|---|---|---|
| Entry point | `public/index.php` | Accept HTTP request and hand off to bootstrapped application |
| Bootstrap/application | `bootstrap/`, `app/Core/Application.php` | Load config, dependencies, middleware, routes, and application services |
| HTTP primitives | `app/Core/Router.php`, `Request.php`, `Response.php` | Route matching, request input, response construction, method override |
| Middleware | `app/Middleware/` | Tenant and locale context, session/API auth, CSRF, RBAC, throttling, feature gating, low-data mode |
| Controllers | `app/Controllers/` | Translate web/API requests to business operations and select views/responses |
| Services | `app/Services/` | Business rules for payments, invoices, schedules, notifications, webhooks, IoT, rewards, reports, etc. |
| Models/data access | `app/Models/`, `app/Core/Database.php`, `BaseModel.php` | Domain persistence and parameterized database operations |
| Views/layouts | `app/Views/` | Server-rendered staff, portal, driver, public, and error UI |
| Adapters | `app/Adapters/` | Provider interfaces and integrations (mobile money, SMS, USSD, tax invoice) |
| Persistence evolution | `database/schema.sql`, `database/migrations/` | Initial schema and incremental migrations |
| Background jobs | `bin/cron.php`, `cron/` | Scheduled invoice, reminder, schedule, webhook, notification, and maintenance work |
| Static/PWA assets | `public/` | Browser CSS/JS, offline support, manifest, service worker |

## 4. Runtime request flows

### 4.1 Staff web request

1. Web server directs the request to `public/index.php`.
2. Bootstrap loads environment/configuration and registers route and middleware services.
3. Router matches method/path and assembles middleware. Staff route groups typically include tenant resolution, locale, authentication, CSRF, and RBAC; route-specific middleware may add permissions or reauthentication.
4. Controller validates request input, checks domain authorization, calls a service/model, and returns a rendered view or redirect.
5. Database work uses PDO through the database layer; tenant identifiers and access conditions scope business data.

### 4.2 API request

1. `/api/v1` route is selected.
2. API auth middleware validates a bearer token, token state/scope, and tenant context.
3. API controller/service enforces object ownership and tenant scoping, validates payload, and returns JSON with status code.
4. Public health endpoints remain outside the token group where explicitly registered.

### 4.3 Customer portal request

The portal has distinct authentication/session handling from staff. Customer actions resolve the linked customer and limit invoice, payment, subscription, pickup, ticket, and schedule data to that identity and tenant. API self-service routes use the `portal:customer` capability where applicable.

### 4.4 Field task synchronization

Field clients obtain assigned schedules/tasks, submit completion/skip/problem updates, and may synchronize queued updates. The service validates assignment and tenant association, records outcome/proof, and surfaces conflicts/errors to the client. Offline guarantees must be confirmed against the shipped implementation and tested on supported browsers/devices.

### 4.5 Payment lifecycle

An authorized staff/customer action requests payment through a payment service and configured adapter. Provider callback handling resolves the reference, validates callback state, and records payment against the appropriate tenant/invoice. Duplicate callback handling and reconciliation are critical invariants. Money is represented in integer minor units. Provider credentials are stored through configuration/secret handling, not returned in responses.

### 4.6 Scheduled work

The cron runner selects named/all jobs. Jobs use database state and, where implemented, locks to avoid overlap; notification/webhook processing can retry queued items. Operators configure cron frequency, log retention, monitoring, and failure alerting.

## 5. Data design

### 5.1 Storage conventions

- MySQL/MariaDB, InnoDB, utf8mb4.
- `tenant_id` is carried by tenant-owned records; global/system configuration can use a null tenant where designed.
- Monetary values use integer minor units.
- Timestamps use database date/time fields; tenant locale/timezone affect display and scheduling behavior.
- Foreign keys, indexes, unique constraints, and soft-delete fields encode key integrity and lookup rules.
- Credentials/secrets should be encrypted or hashed as appropriate: API tokens are hashed; tenant secrets use sodium secretbox per schema/service design; passwords use PHP password hashing.

### 5.2 Domain areas

| Domain | Representative records |
|---|---|
| Tenant/security | tenants, tenant_settings, tenant_secrets, users, roles, permissions, sessions, api_tokens |
| Customer/service | customers, properties/service locations, service plans, subscriptions |
| Operations | zones, routes, schedules, vehicles, drivers, collectors, bins, collection tasks, proof |
| Finance | invoices, invoice lines, payments, wallets/ledger, payouts, handovers |
| Waste/compliance | waste records/categories, manifests, custody records, aggregation centres, buybacks, producers, EPR reports, permits |
| Engagement | tickets, pickup requests, notifications, announcements, rewards, translations |
| Integration/observability | webhook subscriptions/deliveries, IoT devices/telemetry/alerts, audit logs |

The authoritative schema and exact field constraints are in `database/schema.sql` and migrations.

## 6. Security design

- Resolve tenant context from configured host/path/session rules and verify it before business access.
- Apply authentication and RBAC for staff pages; separate portal authentication for customers.
- Apply CSRF tokens to browser state changes and bearer-token authentication with least-privilege scopes to API operations.
- Validate inputs and use parameterized SQL. Encode output in templates.
- Rate-limit sensitive authentication flows where configured; use secure password hashes, expiring/reset-token state, and optional two-factor flow.
- Protect provider and tenant secrets using environment configuration and secret service; never log credentials or OTP values.
- Use HTTPS, secure/HTTP-only session cookies, restricted storage permissions, least-privilege DB credentials, and removal of the installer in production.
- Audit sensitive actions and retain logs under a deployment policy.

## 7. Error handling and observability

Controllers should convert expected validation and authorization failures to appropriate user feedback or API status codes. Unexpected failures should be logged with enough context to diagnose while avoiding sensitive values. Health endpoints expose basic readiness/runtime indicators; deployment monitoring must add database, queue/cron, disk, and provider checks. Cron output and application logs require rotation and alert thresholds.

## 8. Deployment and configuration

Deploy PHP source with Composer dependencies to Apache/Nginx and PHP-FPM/mod_php, with the web root restricted to `public/`. Configure `.env` from `.env.example`, provision MySQL/MariaDB, apply schema/migrations, seed roles/permissions/locales as appropriate, secure writable storage, configure cron, TLS, backups, and log rotation. `docs/DEPLOYMENT.md`, `docs/ENV.md`, and `docs/CRON.md` contain operational detail.

## 9. Design decisions and limitations

1. A modular monolith keeps deployment and transaction boundaries simple while domain services organize business behavior.
2. Relational persistence supports transactional finance and operational integrity.
3. Adapter interfaces isolate provider-specific protocols and allow mock/test implementations.
4. Tenant isolation is enforced across middleware, service/controller policy, and tenant-keyed data; it requires dedicated cross-tenant negative tests.
5. This document is derived from source inspection. Formal sequence diagrams, full entity relationship diagrams, capacity sizing, threat model, and provider contracts should be added when stakeholders confirm deployment and integration scope.

## 10. References

See `docs/SRS.md`, `docs/API.md`, `docs/DEPLOYMENT.md`, `docs/ENV.md`, `docs/CRON.md`, route files, schema/migrations, and source directories listed above.
