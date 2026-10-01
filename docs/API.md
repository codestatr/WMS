# REST API Reference

Base URL: `https://wms.yourdomain.com/api/v1`

All endpoints require a **Bearer token** unless marked `public`.

```
Authorization: Bearer wms_<your_token>
```

Tokens are created in **Settings → API Tokens** (admin panel) or via the token controller.
Each token has one or more **scopes** that control access.

---

## Authentication

### Token Scopes

| Scope | Description |
|---|---|
| `customers:read` | Read customer records |
| `customers:write` | Create and update customers |
| `invoices:read` | Read invoices and payments |
| `invoices:write` | Create invoices, record payments |
| `collections:read` | Read schedules and collection tasks |
| `collections:write` | Update collection task status |
| `waste:read` | Read waste records |
| `waste:write` | Create waste records |
| `tickets:read` | Read support tickets |
| `tickets:write` | Create and reply to tickets |
| `collectors:read` | Read collector records |
| `collectors:write` | Update collector status/assignments |
| `reports:read` | Access analytics and reports |
| `webhooks:manage` | Manage webhook subscriptions |
| `portal:customer` | Customer portal self-service |
| `driver:app` | Driver/collector mobile app |
| `admin:full` | Full access (all scopes) |

## Support Tickets

All ticket routes are tenant scoped and require an API token with the matching scope.

- `GET /api/v1/tickets` — list up to 200 non-deleted tickets (`tickets:read`)
- `POST /api/v1/tickets` — create a ticket (`tickets:write`), JSON: `subject`, `body`, optional `category`, `priority`
- `GET /api/v1/tickets/{id}` — retrieve a ticket and its public replies (`tickets:read`)
- `POST /api/v1/tickets/{id}/replies` — add a public reply, JSON: `body` (`tickets:write`)

### Error Responses

```json
{ "error": "missing_token",   "message": "Bearer token required." }
{ "error": "invalid_token",   "message": "Invalid or expired API token." }
{ "error": "tenant_inactive", "message": "Tenant is inactive." }
```

---

## Pagination

Paginated endpoints accept:
- `page` (default: 1)
- `per_page` (default: 20, max: 100)

Response envelope:
```json
{
  "data": [...],
  "meta": {
    "total": 150,
    "page": 1,
    "per_page": 20,
    "last_page": 8
  }
}
```

---

## Customers

### List customers
`GET /api/v1/customers` · Scope: `customers:read`

Query params: `status`, `type`, `search`, `page`, `per_page`

### Get customer
`GET /api/v1/customers/{id}` · Scope: `customers:read`

### Create customer
`POST /api/v1/customers` · Scope: `customers:write`

```json
{
  "name": "Jane Wanjiku",
  "phone": "+254712345678",
  "email": "jane@example.com",
  "type": "household",
  "language": "sw"
}
```

### Update customer
`PUT /api/v1/customers/{id}` · Scope: `customers:write`

All fields optional — only provided fields are updated.

---

## Invoices & Payments

### List invoices
`GET /api/v1/invoices` · Scope: `invoices:read`

Query params: `status`, `customer_id`, `page`, `per_page`

### Get invoice (with line items)
`GET /api/v1/invoices/{id}` · Scope: `invoices:read`

### Record payment
`POST /api/v1/invoices/{id}/pay` · Scope: `invoices:write`

```json
{
  "amount_minor": 150000,
  "method": "mobile_money",
  "provider_ref": "QAB123XY"
}
```

### List payments
`GET /api/v1/payments` · Scope: `invoices:read`

Query params: `customer_id`, `page`, `per_page`

---

## Customer Portal (self-service)

Token scope: `portal:customer`

The token must belong to a user linked to a customer, or pass `customer_id` as a query param (service tokens).

| Endpoint | Method | Description |
|---|---|---|
| `/api/v1/me` | GET | Current customer profile |
| `/api/v1/me/invoices` | GET | Customer's invoices |
| `/api/v1/me/payments` | GET | Payment history |
| `/api/v1/me/subscriptions` | GET | Active subscriptions |
| `/api/v1/me/pickup-requests` | GET | Submitted pickup requests |
| `/api/v1/me/pickup-requests` | POST | Submit new pickup request |
| `/api/v1/me/pay` | POST | Initiate STK push payment |
| `/api/v1/me/schedule` | GET | Upcoming collections |

#### Initiate payment
```json
{
  "amount_minor": 150000,
  "msisdn": "+254712345678",
  "invoice_id": 42
}
```

Response `202 Accepted`:
```json
{
  "momo_request_id": 17,
  "status": "pending",
  "message": "Payment prompt sent. Enter PIN to complete."
}
```

Rate limit: 3 STK pushes per phone per hour.

---

## Driver / Collector App

Token scope: `driver:app`

| Endpoint | Method | Description |
|---|---|---|
| `/api/v1/driver/schedules` | GET | Upcoming schedules (`from`, `to` params) |
| `/api/v1/driver/tasks` | GET | My assigned tasks for `date` |
| `/api/v1/driver/tasks/{id}/complete` | POST | Mark task completed |
| `/api/v1/driver/tasks/{id}/skip` | POST | Skip with reason |
| `/api/v1/driver/tasks/{id}/problem` | POST | Report problem |
| `/api/v1/driver/sync` | POST | Offline batch sync (up to 100 actions) |

#### Complete task
```json
{
  "notes": "Bin was overflowing",
  "waste_kg": 12.5,
  "collected_at": "2026-09-21T09:15:00"
}
```

#### Offline sync batch
```json
{
  "actions": [
    { "task_id": 101, "type": "complete", "notes": "", "collected_at": "2026-09-21T09:00:00" },
    { "task_id": 102, "type": "skip",    "notes": "Gate locked" }
  ]
}
```

---

## Collectors

`GET /api/v1/collectors` · Scope: `collectors:read`

---

## Waste Records

### List
`GET /api/v1/waste-records` · Scope: `waste:read`

Query: `from` (Y-m-d), `to` (Y-m-d), `page`, `per_page`

### Create
`POST /api/v1/waste-records` · Scope: `waste:write`

```json
{
  "waste_category_id": 3,
  "weight_kg": 250.5,
  "vehicle_id": 2,
  "driver_id": 5,
  "facility_id": 1
}
```

---

## Webhooks

### List subscriptions
`GET /api/v1/webhooks` · Scope: `admin:full`

### Create subscription
`POST /api/v1/webhooks` · Scope: `admin:full`

```json
{
  "name": "ERP Integration",
  "url": "https://erp.company.com/wms-hook",
  "events": ["payment.received", "collection.completed"]
}
```

### Available events

| Event | Fired when |
|---|---|
| `payment.received` | Payment recorded as completed |
| `invoice.created` | New invoice generated |
| `invoice.overdue` | Invoice becomes overdue |
| `collection.completed` | Collection task completed |
| `collection.missed` | Collection task missed |
| `pickup.requested` | Customer submits pickup request |
| `pickup.scheduled` | Pickup request is scheduled |
| `customer.registered` | New customer created |
| `subscription.cancelled` | Subscription cancelled |
| `dumping.reported` | Public dumping report submitted |
| `ticket.opened` | Support ticket opened |
| `ticket.resolved` | Support ticket resolved |

### Payload verification

All webhook deliveries include:
```
X-WMS-Signature: sha256=<hex(hmac_sha256(body, webhook_secret))>
X-WMS-Event: payment.received
```

Verify in your endpoint:
```php
$expected = hash_hmac('sha256', file_get_contents('php://input'), $webhookSecret);
if (!hash_equals($expected, $receivedHex)) {
    http_response_code(401);
    exit;
}
```

---

## Chart Data (dashboard)

| Endpoint | Scope | Description |
|---|---|---|
| `GET /api/v1/charts/revenue?days=30` | `reports:read` | Daily revenue time-series |
| `GET /api/v1/charts/collections?days=30` | `reports:read` | Daily collections time-series |
| `GET /api/v1/charts/waste?from=…&to=…` | `reports:read` | Monthly waste tonnage |
| `GET /api/v1/charts/iot/{device_id}?metric=fill_level_pct&hours=24` | `reports:read` | IoT hourly trend |
| `GET /api/v1/kpi` | any | Current KPI snapshot |

Response format:
```json
{
  "labels": ["2026-09-01", "2026-09-02", "..."],
  "values": [150000, 230000, "..."]
}
```

---

## IoT Ingestion

Device-to-cloud endpoints — authenticated by device PSK (Bearer) or HMAC signature.

| Endpoint | Description |
|---|---|
| `POST /api/iot/v1/telemetry` | Submit telemetry readings (single or batch up to 100) |
| `GET  /api/iot/v1/commands` | Poll pending commands |
| `POST /api/iot/v1/commands/{id}/ack` | Acknowledge a command |

See `app/Controllers/Api/IoTIngestController.php` for field documentation.

---

## Health Check

`GET /api/v1/health` — public, no auth

```json
{ "status": "ok", "version": "1", "time": "2026-09-21T09:00:00+03:00" }
```

---

## Rate Limits

| Resource | Limit |
|---|---|
| STK push per phone | 3 per hour |
| OTP requests per phone | 3 per 10 minutes |
| Dumping reports per IP | 3 per hour |
| IoT telemetry per device | 60 per minute |
| General API | No hard limit — [VERIFY] and add nginx rate limiting for production |

---

## SDK / Integration Notes

- All money values are in **minor units** (integers). KES 1,500.00 = `150000`.
- All dates are ISO-8601 strings in the tenant's configured timezone.
- The API does not currently support OAuth2 — Bearer tokens only.
- Pagination is zero-indexed at `page=1`.
