# Software Requirements Specification (SRS)

## Document control

| Field | Value |
|---|---|
| System | East Africa Waste Management System (WMS) |
| Version | 1.0 - codebase-aligned draft |
| Date | 23 October 2026 |
| Status | Draft for stakeholder review |
| Source | Current WMS repository; guide-specific formatting remains to be reconciled |

## 1. Introduction

### 1.1 Purpose

This specification records the functional and quality requirements for WMS as represented by the current repository. It is intended for product owners, implementers, testers, operators, and reviewers. It describes both current system scope and measurable service targets proposed for acceptance; proposed targets are not claims that production performance has already been measured.

### 1.2 Scope

WMS is a multi-tenant web application for waste operators, county oversight organizations, and a platform owner. It supports customer and staff access, waste collection operations, invoicing and payments, waste chain records, EPR reporting, customer self-service, REST integrations, and operational reporting. Staff use a browser; field workers may use the driver/collector web experience and API. USSD, SMS, mobile money, tax invoice, and IoT capabilities use provider adapters or configuration.

The application is implemented in PHP without a full-stack framework. The repository lists PHP 8.2+, MySQL 8 or MariaDB 10.6+, Composer, and Apache or Nginx as deployment requirements. Exact service availability, capacity, regulatory interpretation, and provider credentials are deployment and stakeholder decisions.

### 1.3 Intended users

| User | Main goals |
|---|---|
| Platform owner | Manage tenants, plans, feature flags, platform health, and platform billing |
| Operator administrator / manager | Configure tenant staff, services, customers, routes, schedules, assets, and operations |
| Finance officer | Issue invoices, record/reconcile payments, and manage payouts |
| Dispatcher | Plan routes and assign collection work |
| Driver / community collector | View assigned work, capture outcomes and proof, and synchronize field updates |
| Aggregation clerk | Receive, track, and buy back recyclable materials |
| County officer | Review county-level operator, compliance, and permit information |
| Customer | Review service, invoices and payments; submit pickup requests and tickets |
| Translator / language reviewer | Maintain and review localized content |
| External integration | Exchange authorized records through scoped API tokens and webhooks |

### 1.4 Definitions

**Tenant:** data and configuration boundary representing an operator, county, or platform. **RBAC:** role-based access control. **Minor currency unit:** integer subunit used for money storage. **EPR:** Extended Producer Responsibility. **STK push:** mobile-money payment prompt initiated through a provider. **USSD:** interactive mobile network menu session. **API scope:** named permission granted to an API token.

## 2. Overall description

### 2.1 Product perspective

WMS is a browser-based, server-rendered PHP application backed by MySQL/MariaDB. `public/index.php` is the web entry point; `bootstrap/app.php` initializes the application and routes. Application code is grouped into Core, Middleware, Controllers, Models, Services, Adapters, and Views. Scheduled work runs through the cron runner. `database/schema.sql` and migrations define persistence.

### 2.2 Operating environment

- PHP 8.2 or later with PDO MySQL, JSON, mbstring, OpenSSL, Sodium, and GD.
- MySQL 8 or later, or MariaDB 10.6 or later; InnoDB and utf8mb4.
- Apache with rewrite support or Nginx with PHP-FPM.
- HTTPS for deployed environments; persistent storage for logs and uploads; cron for queued and scheduled work.
- End-user browser with HTML/CSS/JavaScript support. Low-data layouts and offline-capable collection flows address constrained connectivity.

### 2.3 Constraints and assumptions

1. Tenant context is resolved for tenant-scoped requests and business records carry tenant ownership where applicable.
2. External payment, SMS/USSD, tax invoice, and IoT behavior depends on valid provider configuration and credentials; adapters may include mock implementations.
3. Currency, locale, country-specific configuration, and county workflows are tenant/configuration dependent.
4. Deployment administrators supply infrastructure, backups, TLS, cron, retention, monitoring, and recovery objectives.
5. This draft describes repository-supported functions; it does not establish a legal compliance certification or measured production SLA.

## 3. System features and functional requirements

Each requirement has a stable ID. Priority: **Must** is core operation or security; **Should** is important product capability; **Could** is useful where enabled/configured.

### 3.1 Identity, tenant isolation, and authorization

| ID | Requirement | Priority |
|---|---|---|
| FR-01 | The system shall authenticate staff and maintain an authenticated session for authorized staff functions. | Must |
| FR-02 | The system shall support role and permission checks for protected staff actions. | Must |
| FR-03 | The system shall resolve tenant context and constrain tenant business data access to the active tenant, except authorized platform/county aggregate workflows. | Must |
| FR-04 | The system shall support password reset, account verification, optional two-factor flow, throttling, and forced password change where configured. | Should |
| FR-05 | The system shall provide a distinct customer portal authentication/session flow; customer access shall not require granting staff-dashboard privileges. | Must |
| FR-06 | The system shall record security-sensitive and business audit events where audit logging is provided. | Should |

### 3.2 Tenant and platform administration

| ID | Requirement | Priority |
|---|---|---|
| FR-07 | Platform-authorized users shall be able to review and manage tenant lifecycle, plans, platform billing, feature flags, and platform health. | Must |
| FR-08 | Tenant-authorized administrators shall manage tenant staff, statuses, profile/settings, and role-based access within assigned authority. | Must |
| FR-09 | Tenant configuration shall support country, currency, locale, timezone, brand, and feature settings. | Should |

### 3.3 Customer, service, and collection operations

| ID | Requirement | Priority |
|---|---|---|
| FR-10 | Authorized staff shall create, view, update, search, and manage customers and service locations/properties. | Must |
| FR-11 | Authorized staff shall configure service plans, subscriptions, zones, routes, vehicles, drivers, collectors, and schedules. | Must |
| FR-12 | The system shall generate/assign collection tasks from operational schedules and expose assigned tasks to field users. | Must |
| FR-13 | A field user shall submit task completion, skip, problem, and synchronization updates subject to identity, assignment, and tenant authorization. | Must |
| FR-14 | Where enabled, a field user shall capture collection proof such as location, photo, QR/bin reference, or customer confirmation. | Should |
| FR-15 | Authorized users shall manage pickup requests, tickets, announcements, and customer service interactions. | Should |
| FR-16 | The system shall support low-data pages and field workflows suitable for intermittent connectivity, including queued/synchronized updates where implemented. | Should |

### 3.4 Billing, payment, and finance

| ID | Requirement | Priority |
|---|---|---|
| FR-17 | Authorized users shall create and review customer invoices and invoice line items. | Must |
| FR-18 | The system shall represent monetary amounts as integer minor units and retain payment references and status. | Must |
| FR-19 | The system shall record supported payments and update invoice/payment balances consistently. | Must |
| FR-20 | Where configured, the customer portal/API shall initiate mobile-money payment and process provider callbacks idempotently. | Should |
| FR-21 | The system shall support wallet ledger, reconciliation, payout, and cash handover workflows present in the application. | Should |
| FR-22 | The system shall produce configured invoice/report outputs and support tax invoice integration where configured. | Could |

### 3.5 Waste, custody, compliance, and reporting

| ID | Requirement | Priority |
|---|---|---|
| FR-23 | Authorized users shall record waste type, quantity, and related collection or destination details. | Must |
| FR-24 | The system shall support hazard manifests and chain-of-custody records where applicable. | Should |
| FR-25 | The system shall support aggregation centres, recyclable buyback, EPR producer records, and EPR reports. | Should |
| FR-26 | County-authorized users shall view permitted aggregate oversight and compliance/permit information. | Should |
| FR-27 | Authorized users shall generate reports for revenue, aging, collection performance, routes, and waste tonnage, subject to available data and permissions. | Should |

### 3.6 Customer engagement and integrations

| ID | Requirement | Priority |
|---|---|---|
| FR-28 | The system shall provide a customer portal for the customer's own profile, invoices, payments, schedule, pickup requests, tickets, and rewards where enabled. | Should |
| FR-29 | The system shall expose versioned REST endpoints protected by bearer tokens and token scopes, except explicitly public endpoints. | Must |
| FR-30 | API responses shall enforce tenant and customer ownership boundaries and return appropriate validation/authentication errors. | Must |
| FR-31 | The system shall support configured webhook subscriptions and retryable delivery processing. | Should |
| FR-32 | Where enabled and configured, the system shall support USSD/SMS interactions, multilingual content, notification delivery, and IoT telemetry/alerts. | Could |
| FR-33 | The system shall support locale selection and tenant-overridden translations for supported languages. | Should |

### 3.7 Privacy and data governance

| ID | Requirement | Priority |
|---|---|---|
| FR-34 | The system shall provide the privacy export, erasure-request, and consent-log workflows present in the application, subject to authorized review and applicable retention constraints. | Should |
| FR-35 | The system shall retain only data required for configured service, security, legal, and operational purposes, according to a policy set by the deploying organization. | Must |

## 4. External interface requirements

### 4.1 User interface

Provide role-appropriate staff, customer portal, driver, and public pages. Validate user input and show actionable errors. Respect tenant branding and locale settings. A low-data presentation is available for constrained connections.

### 4.2 Software interfaces

- MySQL/MariaDB via PDO.
- REST API under `/api/v1`; bearer token authentication and per-token scopes.
- Provider adapters for mobile money, SMS, USSD, KRA eTIMS, and MQTT/IoT as configured.
- Cron runner for invoice generation, schedules, notifications, webhooks, dunning, compliance reminders, and other jobs defined in `cron/`.

### 4.3 Communications

Deployed browser and API traffic shall use HTTPS. Provider callbacks and webhook delivery require reachable, validated endpoints. Credentials and secrets are environment- or tenant-secret-managed; they shall not be embedded in source or returned in ordinary API responses.

## 5. Non-functional requirements and acceptance targets

The targets below are proposed acceptance criteria; stakeholders must approve workload, measurement environment, and exception policy before treating them as contractual SLAs.

| ID | Requirement / proposed target |
|---|---|
| NFR-01 Security | Enforce authentication, RBAC, CSRF protection for state-changing browser requests, API scopes, rate throttling where configured, secure password hashing, and tenant boundaries. No cross-tenant disclosure is acceptable in security tests. |
| NFR-02 Privacy | Restrict personal and financial records to authorized tenant users and the corresponding customer. Audit privileged export, erasure, and financial actions where supported. |
| NFR-03 Availability | Deployment target: at least 99.5% monthly availability excluding agreed maintenance, measured at the health endpoint. This requires infrastructure monitoring and is not guaranteed by source code. |
| NFR-04 Performance | Under an agreed representative load and hardware profile, 95% of ordinary interactive reads should complete within 2 seconds and writes within 3 seconds, excluding external provider latency. |
| NFR-05 Capacity | Initial capacity shall be agreed per deployment; load tests shall identify the supported concurrent users, tenants, database volume, and telemetry rate before production sign-off. |
| NFR-06 Reliability | Payment callbacks, task sync, and scheduled jobs shall be safe against duplicate delivery or execution where the corresponding idempotency/locking mechanism is implemented. Failures shall be logged and retryable where designed. |
| NFR-07 Usability | Core tasks (customer lookup, invoice review, route/task completion) shall be completable by the intended role using clear validation feedback. User acceptance testing shall include representative staff and field users. |
| NFR-08 Intermittent connectivity | Field collection workflows shall preserve supported offline work and synchronize it without silently duplicating or losing accepted updates. Exact offline scope must be validated against the driver implementation. |
| NFR-09 Localization | Date, time, currency, locale, and translated messages shall follow tenant/user configuration where supported. |
| NFR-10 Maintainability | New business behavior should follow the existing Controller/Service/Model/Adapter organization and be covered by unit or feature tests appropriate to risk. |
| NFR-11 Portability | Installation shall work on supported PHP and MySQL/MariaDB versions stated in repository documentation. |
| NFR-12 Backup and recovery | Deployment owner shall set recovery point/time objectives and test database plus storage restore procedures before launch. |

## 6. Data requirements

The schema is relational and uses InnoDB/utf8mb4. It covers tenants, users, roles/permissions, sessions/tokens, localized content, customers/properties, subscriptions, operational scheduling and assets, tasks/proof, invoices/payments/wallet, waste/custody/aggregation, compliance/EPR, IoT, notifications, and auditing. Business monetary fields use integer minor units. Soft deletion is used by applicable business tables. Specific retention, legal basis, and deletion rules require controller approval.

## 7. Acceptance and traceability

Release acceptance requires: (1) all Must requirements have mapped implementation and passing verification; (2) tenant isolation, privilege checks, authentication, and financial integrity have no unresolved critical/high defects; (3) Should/Could scope selected for the release is verified; (4) deployment, secrets, cron, backup, monitoring, and rollback steps are approved; and (5) open assumptions in this draft are resolved. See `docs/TEST_PLAN.md` for the initial verification matrix.

## 8. References

- `README.md`, `docs/API.md`, `docs/DEPLOYMENT.md`, `docs/ENV.md`, `docs/CRON.md`
- `routes/web.php`, `routes/api.php`, `database/schema.sql`, `database/migrations/`
- `app/Controllers/`, `app/Services/`, `app/Models/`, `app/Adapters/`, `tests/`
- User-supplied SRS and implementation/test-plan guide PDFs (guide section mapping pending text extraction).
