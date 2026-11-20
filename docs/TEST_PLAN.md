# WMS Test Plan

## Document control

| Field | Value |
|---|---|
| System | East Africa Waste Management System (WMS) |
| Version | 1.0 - codebase-aligned draft |
| Date | 23 October 2026 |
| Status | Draft for QA and product-owner review |
| Test basis | Current tests, routes, schema, and SRS requirements |

## 1. Purpose

This plan defines verification for the selected WMS release. It complements the existing PHPUnit unit and feature tests. Test cases below are proposed work and are not represented as already executed. Test environment, sample data, release scope, and thresholds must be approved before formal sign-off.

## 2. Test objectives

- Confirm required workflows behave according to the approved SRS.
- Verify tenant, role, customer ownership, API-scope, and CSRF boundaries.
- Protect money, invoices, wallet ledger, and payment callback integrity.
- Validate API, scheduled jobs, integrations, multilingual/low-data and field synchronization paths selected for release.
- Find regressions across migration, configuration, deployment, and supported browsers/devices.

## 3. Scope

### In scope

Authentication and account flows; tenant resolution and isolation; staff RBAC; customer/service management; schedule/route/task flow; field proof and synchronization; invoices, payment recording/callbacks, wallet/reconciliation; waste/custody/compliance; customer portal; REST API tokens/scopes; reports; selected notification/webhook/provider paths; migration/seed and deployment smoke testing.

### Out of scope unless selected

Provider certification, penetration testing by an independent party, formal disaster-recovery certification, legal/privacy compliance opinion, unlimited-load testing, and unconfigured integrations. These require separate owners and acceptance criteria.

## 4. Test levels and methods

| Level | Method / entry | Exit |
|---|---|---|
| Unit | PHPUnit tests for pure logic, validation, money, encoding, translations, and service rules | Required unit cases pass; failures triaged |
| Integration | Test DB for PDO, models/services, migrations, provider adapters, callback and job interactions | Integration cases pass with reproducible evidence |
| Feature/API | HTTP request/route behavior, session/token middleware, access/status/payload checks | Required route scenarios pass |
| System | End-to-end selected staff/customer/field workflows on staging-like stack | Critical workflow coverage and no release blocker |
| Security | Negative authorization and cross-tenant tests; configuration checks; targeted review | No unresolved critical/high issue for release |
| UAT | Representative roles execute scripted business scenarios with seeded data | Product owner signs results and exceptions |
| Operational | Install/migrate/seed, cron, logs, backup/restore, rollback, health/smoke checks | Operations owner accepts runbooks and evidence |

## 5. Test environment and data

- Isolated test database, such as `wms_test`, initialized from reviewed schema/migrations; never point tests at production.
- Staging environment matching production PHP extensions, database engine/version, web server, TLS, storage, and cron setup as closely as practical.
- Synthetic tenants: at least two operators, a county, and platform tenant; distinct users/roles/customers and records for isolation checks.
- Synthetic customers, services, schedules, tasks, invoices, payment references, waste records, and device events. No unnecessary live personal or payment data.
- Provider sandbox or mock adapters; callback secrets are test-only and rotated after use.
- Browser/device matrix agreed for current Chrome/Edge/Firefox and representative Android mobile browser; include constrained-network/offline cases if field use is in scope.

## 6. Entry and exit criteria

### Entry

- Approved release scope and requirements baseline; test build/version identified.
- Test DB refreshed and seeded; test accounts and role matrix available.
- Integrations point to sandbox/mocks; test evidence storage and defect tracker available.
- No known environment blocker; migrations reviewed and backup taken before destructive test-data reset.

### Exit

- All planned Must cases pass or have approved, documented exception.
- No open critical/high severity defect affecting security, tenant isolation, financial integrity, data loss, or core operations.
- Regression suite passes; expected test failures and flaky tests are dispositioned.
- UAT, deployment smoke, cron and restore evidence are recorded.
- Product, QA, technical, security/privacy, and operations owners provide required sign-off.

## 7. Test case matrix

Priority: P0 release-blocking; P1 high; P2 normal. Replace `TBD` expected details with environment-specific approved values before execution.

| ID | Area / requirement | Scenario and steps (summary) | Expected result | Priority |
|---|---|---|---|---|
| TC-AUTH-01 | Staff auth / FR-01 | Sign in with active valid staff account; access permitted dashboard | Session is authenticated; correct tenant and role are shown | P0 |
| TC-AUTH-02 | Staff auth / FR-01 | Submit invalid credentials repeatedly | No access; safe error; configured throttling applies; no credential leakage | P1 |
| TC-AUTH-03 | Password reset / FR-04 | Request reset, use valid token, then replay/expire token | Valid token changes password once; expired/replayed token is rejected | P1 |
| TC-AUTH-04 | CSRF / NFR-01 | Submit state-changing web action without/with invalid CSRF token | Request rejected; valid token accepted | P0 |
| TC-AUTH-05 | 2FA / FR-04 | Complete enabled second-factor flow; submit incorrect/expired code | Valid factor permits continuation; invalid factor does not | P1 |
| TC-TEN-01 | Tenant isolation / FR-03 | Tenant A user requests Tenant B customer/invoice/task by direct ID through web/API | No record disclosure or mutation; safe not-found/forbidden response | P0 |
| TC-TEN-02 | Tenant isolation / FR-03 | Execute report/list/search under Tenant A while B has matching data | Results contain only authorized scope | P0 |
| TC-TEN-03 | County/platform access / FR-07, FR-26 | County user opens authorized aggregate; attempts unrelated platform operation | Aggregate within approved scope; platform-only operation denied | P0 |
| TC-RBAC-01 | RBAC / FR-02 | Finance, dispatcher, and read-only roles attempt authorized and unauthorized actions | Allowed action succeeds; denied action is blocked consistently | P0 |
| TC-CUST-01 | Customers / FR-10 | Create, update, search, and view a customer and service location | Values validate and persist within tenant; search returns expected record | P1 |
| TC-CUST-02 | Customer ownership / FR-28 | Customer A requests Customer B invoice/payment through portal | No data is returned; request is denied safely | P0 |
| TC-OPS-01 | Scheduling / FR-11, FR-12 | Configure route/schedule and generate or assign tasks | Expected task set and assignment persist without cross-tenant records | P1 |
| TC-OPS-02 | Field task / FR-13 | Assigned collector completes, skips, and reports problem on tasks | Valid state/outcome stored; invalid transition/assignment rejected | P0 |
| TC-OPS-03 | Field sync / FR-16 | Submit queued update twice after connection returns | No silent data loss or duplicate completion; repeat behavior is deterministic | P0 |
| TC-OPS-04 | Proof capture / FR-14 | Submit supported GPS/photo/QR/customer confirmation; test invalid payload | Valid proof is linked to correct task; invalid input rejected; access controlled | P1 |
| TC-FIN-01 | Invoice / FR-17 | Create invoice with multiple lines and review totals/status | Totals are consistent in minor units and invoice belongs to correct tenant/customer | P0 |
| TC-FIN-02 | Payment / FR-18, FR-19 | Record exact, partial, over/invalid payment according to business rules | Payment, balance and status follow approved rules; amounts are not rounded incorrectly | P0 |
| TC-FIN-03 | Callback / FR-20 | Process valid callback, invalid signature/reference, and replay duplicate | Valid callback reconciles once; invalid and replay behavior is safe/idempotent | P0 |
| TC-FIN-04 | Reconciliation / FR-21 | Reconcile expected vs recorded transactions including mismatch | Matching entries reconcile; mismatch is visible and does not silently alter ledger | P0 |
| TC-WST-01 | Waste / FR-23 | Create waste record for collection with category and quantity | Valid record persists with tenant and related references | P1 |
| TC-WST-02 | Custody / FR-24 | Create manifest and custody transitions; attempt unauthorized transition | Sequence/history is preserved; invalid actor/state is rejected | P1 |
| TC-COMP-01 | Compliance/EPR / FR-25, FR-26 | Create producer/report and county compliance view | Authorized records and aggregates are correct and tenant/county scoped | P1 |
| TC-API-01 | API auth / FR-29 | Call protected route without, invalid, expired, and revoked bearer token | Correct unauthorized response; no data returned | P0 |
| TC-API-02 | API scopes / FR-29, FR-30 | Call read/write endpoint with insufficient and sufficient scope | Insufficient scope denied; allowed scoped action succeeds | P0 |
| TC-API-03 | API validation / FR-30 | Send malformed, missing, oversized, and boundary payloads | Structured validation error; no partial unintended write | P1 |
| TC-API-04 | Pagination / API | Request default, boundary, and excessive page/per-page values | Defaults/caps applied consistently; metadata matches result set | P2 |
| TC-INT-01 | Webhooks / FR-31 | Deliver success, timeout, non-2xx, and repeated event | Delivery status/retry/signature behavior follows configured policy | P1 |
| TC-INT-02 | SMS/USSD / FR-32 | Run selected locale menu/keyword/notification through mock or sandbox | Correct menu, locale, response and delivery status; failure is observable | P2 |
| TC-INT-03 | IoT / FR-32 | Ingest valid/invalid telemetry and trigger configured alert | Valid event stored once and alert rule applied; invalid event rejected | P2 |
| TC-I18N-01 | Localization / FR-33 | Switch supported locale and tenant override; inspect date/currency/messages | Translation fallback and tenant override are correct; no broken encoding | P2 |
| TC-PRIV-01 | Privacy / FR-34 | Request authorized export/erasure and inspect audit/retention handling | Only authorized data exported; erasure follows approved retention policy and is auditable | P1 |
| TC-REP-01 | Reporting / FR-27 | Generate revenue, aging, collection and tonnage report from known fixtures | Totals/filtering match independently calculated expected values | P1 |
| TC-DEP-01 | Deployment | Fresh install/migrate/seed on supported stack; verify health and login | Schema and seed state correct; health responds; no installer exposure after production setup | P0 |
| TC-DEP-02 | Cron/operations | Run selected job twice and simulate failure; inspect logs/alerts/retry | Job behavior is safe on repeat; failure visible; no secret values logged | P1 |
| TC-DEP-03 | Backup/restore | Restore database and storage backup into isolated environment | Records/files restore within approved RPO/RTO and application passes smoke checks | P0 |
| TC-NFR-01 | Performance / NFR-04, 05 | Load agreed representative mix; capture p50/p95/error rate/resource use | Approved latency/capacity thresholds met; provider latency separately reported | P1 |
| TC-UI-01 | Usability/low data / NFR-07, 08 | Execute core workflow on mobile/low-data and constrained/offline connection | Essential tasks remain usable; sync state and errors are clear | P1 |

## 8. Existing automated coverage

Repository test directories include PHPUnit unit and feature tests for authentication, API auth, billing, USSD sessions, rewards, money, validators, webhook service, translation, tenant-scope configuration, dashboards, schema contracts, normalization, and compatibility. Existing tests provide a baseline but do not by themselves establish full system, security, production integration, performance, or UAT acceptance.

Run commands documented by the project include `vendor/bin/phpunit --testsuite Unit` and `vendor/bin/phpunit` (feature suite requires a test database configured per deployment instructions). Record command, commit, environment, result, and failures for each execution. Do not run against production data.

## 9. Defect management and evidence

Each defect should record ID, build/commit, environment, test case, severity, reproducible steps, expected/actual result, sanitized logs/screenshots, owner, fix version, and retest/regression result. Suggested severity: Critical (security breach/data corruption/core unavailable), High (major workflow blocked), Medium (workaround exists), Low (cosmetic/minor). QA and product owner approve severity exceptions and release waivers.

Store reports and sanitized evidence in the project-approved location with access controls. Never attach live credentials, OTPs, payment secrets, or unnecessary customer personal data.

## 10. Sign-off

| Responsibility | Name | Decision / date |
|---|---|---|
| Product owner / business acceptance | TBD | TBD |
| QA lead | TBD | TBD |
| Technical lead | TBD | TBD |
| Security/privacy owner | TBD | TBD |
| Operations owner | TBD | TBD |

## 11. References

`docs/SRS.md`, `docs/SDS.md`, `docs/IMPLEMENTATION_PLAN.md`, `README.md`, `phpunit.xml`, `tests/`, route files, schema/migrations, and user-supplied Test Plan Guide PDFs (the `(1)` and `(2)` files appear identical by filename size; guide section mapping remains pending extraction).

Record stakeholder execution, evidence links, defects, and sign-off in [docs/UAT_EVIDENCE.md](UAT_EVIDENCE.md). Automated PHPUnit results do not substitute for UAT acceptance.

Record offline queue and reconnect testing in [docs/OFFLINE_SYNCHRONISATION_EVIDENCE.md](OFFLINE_SYNCHRONISATION_EVIDENCE.md). Static syntax checks do not substitute for browser/device offline verification.

Record target deployment, migration status/output, and smoke checks in [docs/DEPLOYMENT_MIGRATION_EVIDENCE.md](DEPLOYMENT_MIGRATION_EVIDENCE.md). Migration syntax validation does not confirm successful application to a database.
