$ErrorActionPreference = 'Stop'
$source = 'C:\Users\titus\Desktop\REGGY\WMS Software_Design_Specification.docx'
$output = Join-Path (Get-Location) 'docs\WMS_Software_Design_Specification_Updated.docx'
$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
$doc = $word.Documents.Open($source, $false, $true, $false)
try {
    # Replace the provisional traceability IDs in the SDS table with the actual SRS IDs.
    $ids = @('FR-01, FR-02, FR-04','FR-03','FR-05, FR-28','FR-17, FR-18, FR-19, FR-20, FR-21','FR-12, FR-13, FR-14, FR-16','FR-23, FR-24, FR-25, FR-26','FR-20, FR-29, FR-30, FR-31, FR-32','FR-06, FR-34, NFR-01, NFR-02','NFR-03, NFR-04, NFR-05, NFR-12')
    foreach ($table in $doc.Tables) {
        if ($table.Rows.Count -ge 10 -and $table.Columns.Count -ge 5) {
            $header = $table.Cell(1,1).Range.Text
            if ($header -match 'Design ID') {
                for ($i=0; $i -lt $ids.Count; $i++) { $table.Cell($i+2,3).Range.Text = $ids[$i] }
            }
        }
    }
    # Update document control and claims that the repository was not supplied.
    foreach ($p in $doc.Paragraphs) {
        $t = $p.Range.Text
        if ($t -match 'Baseline descriptions are taken from the supplied SDS; source code, migrations, SRS, provider contracts and deployment configuration were not supplied') {
            $p.Range.Text = 'Evidence and interpretation. Repository review performed 27 October 2026: docs/SRS.md, docs/API.md, docs/TEST_PLAN.md, database/schema.sql, database/migrations/0001-0012, and relevant routes, adapters, PWA assets, and services were inspected. The schema and flow descriptions below are codebase-derived. Provider credentials/contracts, production behavior, load-test results, supported-device results, and institutional approval remain external verification items.' + "`r"
        }
    }
    $doc.Content.InsertAfter("`r")
    $range = $doc.Range($doc.Content.End - 1, $doc.Content.End - 1)
    $range.InsertBreak(7) # page break
    $range = $doc.Range($doc.Content.End - 1, $doc.Content.End - 1)
    $range.InsertAfter("Implementation Evidence Addendum`r")
    $doc.Paragraphs($doc.Paragraphs.Count - 1).Range.Style = 'Heading 1'
    $body = @'
Status of this revision. This revision closes the document-side traceability and design-visualization gaps using the repository snapshot reviewed on 27 October 2026. It does not claim provider certification, production capacity, completed security testing, supported-device validation, or supervisor approval. Proposed targets below remain acceptance targets until measured and signed off.

12.1 Requirements traceability (SRS v1.0 draft)
The traceability table above now uses the stable identifiers in docs/SRS.md. Mapping: DES-01 -> FR-01, FR-02, FR-04; DES-02 -> FR-03; DES-03 -> FR-05, FR-28; DES-04 -> FR-17 through FR-21; DES-05 -> FR-12 through FR-14 and FR-16; DES-06 -> FR-23 through FR-26; DES-07 -> FR-20, FR-29 through FR-32; DES-08 -> FR-06, FR-34, NFR-01, NFR-02; DES-09 -> NFR-03 through NFR-05 and NFR-12. Verify against the approved SRS baseline when stakeholders approve it; the repository SRS labels itself a draft.

12.2 Verified schema and migration baseline
Authoritative initial DDL is database/schema.sql, executed by migration 0001_create_schema.php. Migrations 0002-0012 add or adjust later features, including levy/EOD reporting, HR/payroll, manager workspace, permissions, employee imports, announcements, collection proof, locale default, and equipment inventory. The schema contains tenant/platform/auth, localization/geography, customer/property/service, plans/subscriptions, routes/schedules/tasks, bins/fleet, waste/compliance, billing/payments, messaging/support, community/rewards, collector/aggregation/EPR, privacy/audit, IoT, and portal OTP entities. Names and columns are in the DDL; money is generally BIGINT/INT minor units; common keys use INT UNSIGNED; append-only ledgers use BIGINT UNSIGNED identifiers; JSON stores structured settings and payloads; most tables use InnoDB/utf8mb4.

Key verified relationships include tenants -> users/roles and tenant-owned business records; customers -> properties, subscriptions, invoices, wallets, payments and tickets; invoices -> invoice_items; routes -> schedules and route_stops; schedules -> collection_tasks; service_locations -> route_stops/tasks; wallets -> wallet_ledger; invoices -> payments via nullable invoice_id; webhooks -> webhook_deliveries; devices -> telemetry/events/commands; waste categories -> waste records/custody. Schema uniqueness examples: tenant+invoice_number, tenant+customer phone, tenant+bin code, tenant+provider+provider_ref, and tenant+permit number. The payment schema supports at most one direct invoice_id per payment; no invoice-payment allocation join table exists in schema.sql. Tenant ownership is often enforced by application scope rather than composite foreign keys, so cross-tenant consistency must be tested.

ERD (principal verified entities; arrows denote implemented FK relationships, not every nullable/business association):
tenants -> users -> roles -> role_permissions -> permissions
tenants -> customers -> properties -> property_units; customers -> subscriptions -> service_plans
customers -> invoices -> invoice_items; customers -> payments -> invoices (nullable direct link)
tenants -> zones -> routes -> route_stops -> service_locations; routes -> schedules -> collection_tasks
customers -> wallets -> wallet_ledger; tenants -> webhooks -> webhook_deliveries
tenants -> waste_categories -> waste_records; waste_categories -> custody_records
tenants -> iot_devices -> iot_telemetry / iot_events / iot_commands
This ERD is a schema-derived summary. The complete DDL remains the field/key/constraint authority; validate live deployed schema against all migrations before release.

12.3 Provider and interface contract status
Payment: routes/web.php exposes unauthenticated callback routes /payment/callback/{provider}/{secret}[/{type}]. Provider-specific callback authentication, timestamp/replay rules, canonical signature, exact response body/status, and retry schedule are not uniform repository facts and must be confirmed for each configured adapter. Validate tenant, internal reference, amount and currency; enforce idempotency and reconcile ambiguous outcomes. Do not treat the path secret alone as provider signature verification.
SMS/USSD: inbound routes are /sms/inbound/{provider}[/{secret}], /sms/delivery/{provider}[/{secret}], and /ussd/{provider}[/{secret}]. Africa's Talking USSD adapter documents sessionId, serviceCode, phoneNumber and text with CON/END response framing; its own source marks field names for provider verification. SMS payload authentication, callback response, delivery codes, quotas and retry windows depend on the selected provider and remain unverified.
Tax: TaxInvoiceInterface defines submit(), getStatus(), providerSlug() and isSandbox(). KraTimsAdapter and TaxInvoiceService contain implementation hints, but endpoint paths, payload field mapping, signing requirements and response/error codes are explicitly marked [VERIFY] in source. Confirm against the current authority contract before enabling production submissions.
IoT: device credentials, ingest log, telemetry, events and dead-letter storage exist in schema. Device authentication, replay window, MQTT/HTTP endpoint, QoS, telemetry limits and error response contract require deployment/provider documentation.
Webhook delivery: webhooks store URL/events/secret and webhook_deliveries stores payload, response, attempts and retry timestamp. Confirm signing header/canonical bytes, timeout, retry/backoff and terminal failure rules against WebhookService and the consuming integration before external launch.

12.4 Sequence diagrams (repository flow, protocol-specific details marked for confirmation)
Payment callback:
Customer -> WMS: request payment
WMS -> Adapter/Provider: initiate with internal reference
Provider -> WMS callback route: result + provider reference
WMS -> WMS: validate configured callback; resolve tenant/reference/amount/currency
WMS -> Database: transaction; idempotency check; post payment/invoice/ledger once
WMS -> Provider: configured acknowledgement; exact contract response pending provider confirmation

Field synchronization:
Worker -> PWA: submit complete/skip/problem
PWA -> IndexedDB: queue action and supported proof when offline
Service Worker -> PWA: reconnect/background sync signal
PWA -> WMS sync route: replay queued batch
WMS -> Database: authorize worker/task/tenant; apply allowed action
WMS -> PWA: per-action result; client removes acknowledged queue entries

API authentication:
Client -> API: HTTPS request + bearer token
Router -> Auth middleware: resolve token/hash, expiry/revocation, tenant and scopes
Middleware -> Controller: authorized request
Controller -> Service/Model: validate ownership and execute scoped operation
Controller -> Client: bounded JSON response or safe auth/validation error

Webhook delivery:
Business service -> Database: enqueue subscribed event delivery
Cron/dispatcher -> Webhook endpoint: POST payload + configured signature
Endpoint -> Cron/dispatcher: HTTP response
Dispatcher -> Database: record result/attempt and retry time or terminal status
Dispatcher -> Operator: expose failed delivery for review/retry

12.5 Capacity, performance and offline acceptance
The repository SRS proposes 99.5% monthly availability, p95 interactive reads <=2 seconds and writes <=3 seconds excluding provider latency, plus load-derived capacity. These are proposed targets, not measured results. Agree test hardware, concurrency, tenant/data mix, throughput, endpoint set, warm-up and statistical method; attach load-test results and supported concurrency before production approval. No load-test results were found in the reviewed repository.
Offline implementation evidence: public/sw.js caches the driver PWA shell/pages and public/js/pwa-offline.js queues complete/skip/problem actions in IndexedDB; routes/web.php provides batch sync and PWA controller handles queued actions/photos. This establishes intended implementation scope only. Test actual supported phones/browsers, storage eviction, service-worker update, prolonged offline use, duplicate replay, photo limits, authentication expiry, conflict paths and reconnect behavior. No device test results were found.

12.6 Security verification status
The source provides authentication/middleware, CSRF controls, token scopes, tenant-aware code paths, parameterized PDO patterns and callback routes, but design/source inspection does not prove controls. Execute and record TEST_PLAN.md cases: staff/customer/API authentication, RBAC and object ownership, cross-tenant read/write/export attempts, CSRF rejection, SQL injection payloads on forms and API filters, token expiry/revocation/scope checks, duplicate and forged callback tests, webhook signature/replay checks, secret redaction and financial rollback/concurrency. Attach date, build/commit, environment, tester, case IDs, pass/fail and defect references. No completed verification report was found.

12.7 Institutional format and approval
This version retains the supplied KCA University / School of Technology cover details. No departmental SDS template or marking rubric was present in the repository or supplied alongside the SDS. Supervisor must compare cover page, title, font, spacing, citation style, approval pages, and required IEEE/departmental checklist to the current institutional template. Approval signatures remain pending.

References reviewed for this revision: docs/SRS.md (draft v1.0, 23 October 2026); docs/API.md; docs/TEST_PLAN.md; database/schema.sql; database/migrations/0001-0012; routes/web.php; app/Adapters/Payment, Sms, Ussd and TaxInvoice; app/Services/WebhookService/TaxInvoiceService; public/sw.js; public/js/pwa-offline.js. Review date: 27 October 2026.
'@
    $range = $doc.Range($doc.Content.End - 1, $doc.Content.End - 1)
    foreach ($line in ($body -split "`n")) {
        $line = $line.TrimEnd("`r")
        if ($line -match '^12\.[1-7] ') {
            $range.InsertAfter($line + "`r")
            $doc.Paragraphs($doc.Paragraphs.Count - 1).Range.Style = 'Heading 2'
        } else {
            $range.InsertAfter($line + "`r")
        }
        $range = $doc.Range($doc.Content.End - 1, $doc.Content.End - 1)
    }
    $doc.SaveAs2($output, 16)
} finally {
    $doc.Close(0)
    $word.Quit()
    [Runtime.InteropServices.Marshal]::ReleaseComObject($doc) | Out-Null
    [Runtime.InteropServices.Marshal]::ReleaseComObject($word) | Out-Null
}
Write-Output $output
