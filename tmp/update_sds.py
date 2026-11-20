from zipfile import ZipFile, ZIP_DEFLATED
from xml.etree import ElementTree as ET
from pathlib import Path

src = Path(r'C:\Users\titus\Desktop\REGGY\WMS Software_Design_Specification.docx')
out = Path('docs/WMS_Software_Design_Specification_Updated.docx')
W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
ET.register_namespace('w', W)
def q(tag): return f'{{{W}}}{tag}'

mapping = ['FR-01, FR-02, FR-04','FR-03','FR-05, FR-28','FR-17, FR-18, FR-19, FR-20, FR-21','FR-12, FR-13, FR-14, FR-16','FR-23, FR-24, FR-25, FR-26','FR-20, FR-29, FR-30, FR-31, FR-32','FR-06, FR-34, NFR-01, NFR-02','NFR-03, NFR-04, NFR-05, NFR-12']
addendum = '''Implementation Evidence Addendum
Status of this revision. This revision closes document-side traceability and visualization gaps using repository sources reviewed 27 October 2026. It does not claim provider certification, production capacity, completed security testing, supported-device validation, or supervisor approval. Targets remain proposed until measured and signed off.
12.1 Requirements traceability (SRS v1.0 draft)
The traceability table above now uses the stable identifiers in docs/SRS.md. Mapping: DES-01 -> FR-01, FR-02, FR-04; DES-02 -> FR-03; DES-03 -> FR-05, FR-28; DES-04 -> FR-17 through FR-21; DES-05 -> FR-12 through FR-14 and FR-16; DES-06 -> FR-23 through FR-26; DES-07 -> FR-20, FR-29 through FR-32; DES-08 -> FR-06, FR-34, NFR-01, NFR-02; DES-09 -> NFR-03 through NFR-05 and NFR-12. The repository SRS labels itself draft; reconcile these IDs with the approved SRS before submission.
12.2 Verified schema and migration baseline
Authoritative initial DDL is database/schema.sql, executed by migration 0001_create_schema.php. Migrations 0002-0012 add or adjust levy/EOD reporting, HR/payroll, manager workspace, permissions, employee imports, announcement pinning, collection proof, locale default and equipment inventory. Schema domains include tenancy/auth, localization/geography, customers/properties/services, subscriptions, routes/schedules/tasks, fleet/bins, waste/compliance, billing/payments, messaging/support, rewards, collectors/aggregation/EPR, privacy/audit, IoT and portal OTP. Money is generally stored as integer minor units; IDs are generally INT UNSIGNED, with BIGINT UNSIGNED append-only ledger/event IDs; structured settings and payloads use JSON; tables use InnoDB/utf8mb4.
Verified FK examples: tenants -> users and tenant-owned records; users -> roles; role_permissions -> roles/permissions; customers -> properties, subscriptions, invoices, wallets, payments and tickets; invoices -> invoice_items; routes -> schedules and route_stops; schedules -> collection_tasks; wallets -> wallet_ledger; webhooks -> webhook_deliveries; devices -> telemetry/events/commands; waste_categories -> waste_records/custody_records. Payment has a nullable invoice_id and there is no invoice-payment allocation join table in schema.sql. Uniqueness examples include tenant+invoice_number, tenant+customer phone, tenant+bin code, tenant+provider+provider_ref and tenant+permit number. Tenant ownership is often enforced in application scope rather than composite FKs; test cross-tenant associations. The DDL and applied migrations, not this summary, are the field/key/constraint authority.
Principal ERD (arrows represent declared FKs; omitted links may be application-level):
tenants -> users -> roles -> role_permissions -> permissions
tenants -> customers -> properties -> property_units; customers -> subscriptions -> service_plans
customers -> invoices -> invoice_items; customers -> payments -> invoices (nullable direct link)
customers -> wallets -> wallet_ledger; tenants -> zones -> routes -> route_stops -> service_locations
routes -> schedules -> collection_tasks; tenants -> webhooks -> webhook_deliveries
tenants -> waste_categories -> waste_records; waste_categories -> custody_records
tenants -> iot_devices -> iot_telemetry / iot_events / iot_commands
Validate deployed schema against migrations before release. This is a principal-entity ERD, not a substitute for the complete DDL.
12.3 Provider and interface contract status
Payment callback routes in routes/web.php are /payment/callback/{provider}/{secret} with an optional {type}; routes are unauthenticated because provider POSTs enter there. Confirm each adapter's canonical signature, timestamp/replay policy, callback result mapping, exact acknowledgement/status/body, retry schedule and status-query reconciliation against its provider contract. Validate tenant, internal reference, amount and currency; apply effects once. A URL path secret alone must not be described as cryptographic signature verification.
SMS/USSD routes are /sms/inbound/{provider}[/{secret}], /sms/delivery/{provider}[/{secret}], and /ussd/{provider}[/{secret}]. The Africa's Talking USSD adapter describes sessionId, serviceCode, phoneNumber and text, and CON/END response framing; source comments mark field names for verification. SMS authentication, delivery codes, quotas and retries depend on provider configuration and remain unverified.
TaxInvoiceInterface defines submit(), getStatus(), providerSlug() and isSandbox(). KraTimsAdapter/TaxInvoiceService mark endpoints, field mappings, signing and response codes [VERIFY]. Confirm current authority specs before production use.
IoT schema has device credentials, ingest log, telemetry, events and dead-letter storage. Device authentication, replay window, endpoint/protocol, QoS, rate limits and error responses need provider/deployment contracts.
Webhook records persist subscribed URL/events/secret and delivery payload/response/attempts/retry time. Confirm signature header/canonical bytes, timeout, backoff and terminal failure behavior against implementation and consumer contract.
12.4 Sequence diagrams (protocol specifics remain subject to provider confirmation)
Payment callback: Customer -> WMS: request payment; WMS -> Provider: initiate with internal reference; Provider -> callback route: result/reference; WMS -> WMS: validate tenant/reference/amount/currency and callback proof; WMS -> Database: transaction, idempotency check, post payment/invoice/ledger once; WMS -> Provider: configured acknowledgement.
Field sync: Worker -> PWA: complete/skip/problem; PWA -> IndexedDB: queue action and supported proof offline; Service Worker -> PWA: reconnect signal; PWA -> sync route: replay batch; WMS -> Database: authorize worker/task/tenant and apply transition; WMS -> PWA: per-action result; PWA -> IndexedDB: remove acknowledged entries.
API auth: Client -> API: HTTPS + bearer token; Router -> Middleware: resolve token, expiry/revocation, tenant and scopes; Middleware -> Controller: authorized request; Controller -> Service/Model: validate ownership and execute; Controller -> Client: bounded JSON or safe error.
Webhook delivery: Business service -> Database: enqueue event; Cron -> Endpoint: POST payload + configured signature; Endpoint -> Cron: HTTP result; Cron -> Database: record attempt and retry/terminal state; Operator -> Admin UI: inspect/retry failure.
12.5 Capacity, performance and offline acceptance
docs/SRS.md proposes 99.5% monthly availability, p95 reads <=2 seconds and writes <=3 seconds excluding provider latency; capacity is to be established by load testing. These are targets, not measured results. Agree test hardware, workload, concurrency, tenant/data mix, throughput and method; attach results. No load-test results were found.
Offline evidence: public/sw.js caches driver PWA shell/pages; public/js/pwa-offline.js queues complete/skip/problem actions in IndexedDB; route/controller code accepts batch synchronization and queued photos. This shows intended implementation, not a guarantee. Test supported phones/browsers, storage eviction, service-worker update, extended offline use, duplicate replay, photo limits, auth expiry, conflicts and reconnect behavior. No supported-device results were found.
12.6 Security verification status
Source includes authentication/middleware, CSRF controls, token scopes, tenant-aware access paths, PDO persistence and callback routes, but source review is not proof. Execute docs/TEST_PLAN.md cases for authentication, RBAC/object ownership, cross-tenant reads/writes/exports, CSRF rejection, SQL injection on forms/API filters, token expiry/revocation/scopes, forged/duplicate callbacks, webhook signature/replay, secret redaction, and financial rollback/concurrency. Record build, environment, tester, case, pass/fail and defect references. No completed security report was found.
12.7 Institutional format and approval
The supplied cover identifies KCA University / School of Technology. No departmental SDS template or marking rubric was supplied or found in the repository. Supervisor should compare cover, font, spacing, citations, approvals and any required standards checklist with the current institutional template. Signatures remain pending.
References reviewed for this revision: docs/SRS.md (draft v1.0, 23 October 2026), docs/API.md, docs/TEST_PLAN.md, database/schema.sql, database/migrations/0001-0012, routes/web.php, app/Adapters, relevant app/Services, public/sw.js and public/js/pwa-offline.js. Review date: 27 October 2026.'''

with ZipFile(src, 'r') as zin:
    files = {item.filename: zin.read(item.filename) for item in zin.infolist()}
root = ET.fromstring(files['word/document.xml'])
body = root.find(q('body'))
# Update the actual SRS-ID cells in the traceability table.
for table in body.findall('.//' + q('tbl')):
    rows = table.findall(q('tr'))
    if rows and 'Design ID' in ''.join(t.text or '' for t in rows[0].iter(q('t'))):
        for idx, value in enumerate(mapping, 1):
            cells = rows[idx].findall(q('tc'))
            if len(cells) >= 3:
                p = cells[2].find(q('p'))
                if p is None:
                    p = ET.SubElement(cells[2], q('p'))
                for child in list(p):
                    p.remove(child)
                run = ET.SubElement(p, q('r'))
                text = ET.SubElement(run, q('t')); text.text = value
# Correct stale evidence statement.
for p in body.findall('.//' + q('p')):
    txt = ''.join(t.text or '' for t in p.iter(q('t')))
    if txt.startswith('Baseline descriptions are taken from the supplied SDS;'):
        for child in list(p): p.remove(child)
        r = ET.SubElement(p, q('r')); t = ET.SubElement(r, q('t'))
        t.text = 'Evidence and interpretation. Repository review performed 27 October 2026: docs/SRS.md, docs/API.md, docs/TEST_PLAN.md, database/schema.sql, database/migrations/0001-0012, routes, adapters, PWA assets and relevant services were inspected. Schema and flow descriptions are codebase-derived. Provider contracts, production behavior, load-test results, supported-device results and institutional approval remain external verification items.'
        break
for entry in addendum.splitlines():
    p = ET.Element(q('p'))
    if entry.startswith('Implementation Evidence Addendum'):
        pp = ET.SubElement(p, q('pPr')); st = ET.SubElement(pp, q('pStyle')); st.set(q('val'), 'Heading1')
    elif entry.startswith('12.'):
        pp = ET.SubElement(p, q('pPr')); st = ET.SubElement(pp, q('pStyle')); st.set(q('val'), 'Heading2')
    elif entry.startswith(('Principal ERD', 'tenants ->', 'customers ->', 'routes ->', 'Payment callback:', 'Field sync:', 'API auth:', 'Webhook delivery:')):
        pp = ET.SubElement(p, q('pPr')); pp2 = ET.SubElement(pp, q('spacing')); pp2.set(q('after'), '80')
    r = ET.SubElement(p, q('r')); t = ET.SubElement(r, q('t')); t.text = entry
    body.insert(len(body)-1, p)
files['word/document.xml'] = ET.tostring(root, encoding='utf-8', xml_declaration=True)
with ZipFile(out, 'w', ZIP_DEFLATED) as zout:
    for name, data in files.items(): zout.writestr(name, data)
print(out.resolve())
