<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{InvoiceModel, CustomerModel};
use App\Services\{InvoiceService, PaymentService, Validator};

/**
 * InvoiceController — full billing hub.
 */
class InvoiceController
{
    private InvoiceService $invoices;
    private PaymentService $payments;

    public function __construct(InvoiceService $invoices, PaymentService $payments)
    {
        $this->invoices = $invoices;
        $this->payments = $payments;
    }

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','customer_id','from','to','q']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = InvoiceModel::forTenant($tenantId, $filters, $page);
        $overdue  = InvoiceModel::overdue($tenantId);
        $currency = $request->get('tenant')->currencyCode();

        if ($request->expectsJson()) return $response->json($result);

        return $this->layout($response, $request, 'admin/invoices/index', [
            'title'    => t('nav.invoices'),
            'result'   => $result,
            'filters'  => $filters,
            'overdueCount' => count($overdue),
            'statuses' => ['draft','sent','partially_paid','paid','overdue','void'],
            'currency' => $currency,
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $inv      = $this->findOrFail($request);
        $items    = InvoiceModel::items((int)$inv['id']);
        $currency = $request->get('tenant')->currencyCode();

        // Payments against this invoice
        $paymentRows = \App\Core\Database::getInstance()->select(
            "SELECT * FROM payments WHERE invoice_id = ? AND tenant_id = ? ORDER BY received_at DESC",
            [$inv['id'], $request->get('tenant')->id()]
        );

        return $this->layout($response, $request, 'admin/invoices/show', [
            'title'    => 'Invoice ' . $inv['invoice_number'],
            'invoice'  => $inv,
            'items'    => $items,
            'payments' => $paymentRows,
            'currency' => $currency,
        ]);
    }

    /** Render one tenant-owned invoice as an inline, printable PDF. */
    public function pdf(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $invoice = $this->findOrFail($request);
        $tenant = $request->get('tenant');
        $tenantId = $tenant->id();
        $items = InvoiceModel::items((int) $invoice['id']);
        $customer = \App\Core\Database::getInstance()->selectOne(
            'SELECT name, phone, email FROM customers WHERE id=? AND tenant_id=? LIMIT 1',
            [$invoice['customer_id'], $tenantId]
        ) ?? [];
        $currency = $tenant->currencyCode();

        ob_start();
        include base_path('app/Views/admin/invoices/pdf.php');
        $html = (string) ob_get_clean();
        $html = \App\Services\PdfBranding::decorate($html, $tenant, 'Invoice ' . $invoice['invoice_number']);

        $pdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        $safeNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $invoice['invoice_number']);
        $filename = 'invoice-' . trim((string) $safeNumber, '-') . '.pdf';
        return $response
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->header('X-Content-Type-Options', 'nosniff')
            ->binary($pdf->output(), 'application/pdf');
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int)$request->input('customer_id', 0);

        $taxRates = \App\Core\Database::getInstance()->select(
            "SELECT * FROM tax_rates WHERE tenant_id = ? AND (effective_until IS NULL OR effective_until >= CURDATE()) ORDER BY name",
            [$tenantId]
        );
        $customers = \App\Core\Database::getInstance()->select(
            "SELECT id, name, phone FROM customers WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY name, id",
            [$tenantId]
        );

        return $this->layout($response, $request, 'admin/invoices/form', [
            'title'      => 'New Invoice',
            'invoice'    => null,
            'taxRates'   => $taxRates,
            'customers'  => $customers,
            'currency'   => $request->get('tenant')->currencyCode(),
            'customerId' => $customerId,
            'errors'     => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['customer_id','due_date','subscription_id']);

        $v = new Validator($input, $trans);
        $v->required('customer_id')->integer('customer_id');

        $customer = ctype_digit((string) ($input['customer_id'] ?? ''))
            ? CustomerModel::findBy(['id' => (int) $input['customer_id'], 'tenant_id' => $tenantId, 'deleted_at' => null])
            : null;
        if (!$customer) {
            Session::flash('error', 'Select a valid customer from your tenant before creating the invoice.');
            return $response->redirect('/invoices/create');
        }

        $lines = [];
        $rawLines = $request->json()['lines'] ?? $request->input('lines', []);
        if (!is_array($rawLines) || empty($rawLines)) {
            Session::flash('error', 'At least one line item is required.');
            return $response->redirect('/invoices/create?customer_id=' . ($input['customer_id'] ?? ''));
        }

        foreach ($rawLines as $line) {
            if (empty($line['description'])) continue;
            // The browser form submits a decimal currency amount. Keep support
            // for API clients that submit integer minor units.
            if (isset($line['unit_price'])) {
                $unitPriceMinor = \App\Core\Money::of((string) $line['unit_price'], $tenant->currencyCode())->minor();
            } elseif (isset($line['unit_price_minor'])) {
                $unitPriceMinor = max(0, (int) $line['unit_price_minor']);
            } else {
                continue;
            }
            $lines[] = [
                'description'      => substr(trim($line['description']), 0, 300),
                'quantity'         => max(0.001, (float)($line['quantity'] ?? 1)),
                'unit_price_minor' => max(0, $unitPriceMinor),
                'tax_rate_id'      => !empty($line['tax_rate_id']) ? (int)$line['tax_rate_id'] : null,
            ];
        }

        $id = $this->invoices->createManual(
            $tenantId,
            (int)$input['customer_id'],
            $tenant->currencyCode(),
            $lines,
            $v->string('due_date') ?: null,
            $v->int('subscription_id'),
            $request->get('locale', 'en')
        );

        Session::flash('success', t('general.saved'));
        return $response->redirect("/invoices/{$id}");
    }

    public function send(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        $tenantId = $request->get('tenant')->id();
        $inv      = $this->findOrFail($request);
        InvoiceModel::markSent((int)$inv['id'], $tenantId);

        // Queue invoice.sent notification to the customer
        $db       = \App\Core\Database::getInstance();
        $customer = $db->selectOne(
            "SELECT phone, email, language FROM customers WHERE id=? AND tenant_id=? LIMIT 1",
            [$inv['customer_id'], $tenantId]
        );

        if ($customer) {
            // Determine channel preference (SMS if phone available, email fallback)
            $smsEnabled   = boolish($db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='notify_invoice_sms' LIMIT 1", [$tenantId]), false);
            $emailEnabled = boolish($db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='notify_invoice_email' LIMIT 1", [$tenantId]), false);

            $currency = $request->get('tenant')->currencyCode();
            $body     = json_encode([
                'invoice_number' => $inv['invoice_number'],
                'amount'         => format_money((int)$inv['total_minor'], $currency),
                'due_date'       => substr($inv['due_date'] ?? '', 0, 10),
            ]);

            if ($smsEnabled && !empty($customer['phone'])) {
                $db->insert(
                    "INSERT INTO notification_queue (tenant_id,channel,recipient,locale,subject,body,status,reference_type,reference_id,created_at,updated_at)
                     VALUES (?,?,?,?,?,?,'pending','invoice',?,NOW(),NOW())",
                    [$tenantId, 'sms', $customer['phone'], $customer['language'] ?? 'en', 'invoice.sent', $body, (int)$inv['id']]
                );
            }
            if ($emailEnabled && !empty($customer['email'])) {
                $db->insert(
                    "INSERT INTO notification_queue (tenant_id,channel,recipient,locale,subject,body,status,reference_type,reference_id,created_at,updated_at)
                     VALUES (?,?,?,?,?,?,'pending','invoice',?,NOW(),NOW())",
                    [$tenantId, 'email', $customer['email'], $customer['language'] ?? 'en', 'invoice.sent', $body, (int)$inv['id']]
                );
            }
        }

        Session::flash('success', 'Invoice marked as sent.');
        return $response->redirect("/invoices/{$inv['id']}");
    }

    public function void(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.void');
        $inv    = $this->findOrFail($request);
        $reason = (string)$request->input('reason', 'Voided by admin');
        InvoiceModel::void((int)$inv['id'], $request->get('tenant')->id(), $reason);
        Session::flash('success', 'Invoice voided.');
        return $response->redirect("/invoices/{$inv['id']}");
    }

    // ── Record manual payment against invoice ─────────────────────────────────

    public function recordPayment(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payments.record');
        $inv      = $this->findOrFail($request);
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $user     = $request->get('user');
        $input    = $request->only(['amount_minor','method','provider_ref','notes']);

        $v = new Validator($input, $trans);
        $v->required('amount_minor')->integer('amount_minor')->min('amount_minor', 1)
          ->required('method');

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/invoices/{$inv['id']}");
        }

        $this->payments->record(
            $tenantId,
            (int)$inv['customer_id'],
            $v->int('amount_minor'),
            $tenant->currencyCode(),
            $v->string('method'),
            (int)$inv['id'],
            $v->string('provider_ref'),
            null,
            $user['id'] ?? null,
            $v->string('notes')
        );

        Session::flash('success', 'Payment recorded.');
        return $response->redirect("/invoices/{$inv['id']}");
    }

    // ── Receipt PDF ───────────────────────────────────────────────────────────

    public function receipt(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payments.view');
        $paymentId = (int)$request->route('payment_id');
        $tenantId  = $request->get('tenant')->id();
        $payment   = \App\Core\Database::getInstance()->selectOne(
            "SELECT p.id, p.received_at, c.name AS customer_name
             FROM payments p LEFT JOIN customers c ON c.id=p.customer_id
             WHERE p.id=? AND p.tenant_id=? LIMIT 1",
            [$paymentId, $tenantId]
        );
        if (!$payment) return $response->status(404)->view('errors/404');

        $pdf       = $this->payments->receiptPdf($paymentId, $tenantId);
        $customer  = preg_replace('/[^A-Za-z0-9]+/', '-', trim((string)($payment['customer_name'] ?? 'customer')));
        $customer  = trim($customer, '-') ?: 'customer';
        $filename  = 'payment-receipt-' . strtolower($customer) . '-' . $paymentId . '-' . date('YmdHis') . '.pdf';
        $exportDir = storage_path('exports');
        if (!is_dir($exportDir)) mkdir($exportDir, 0750, true);
        file_put_contents($exportDir . DIRECTORY_SEPARATOR . $filename, $pdf);

        return $response
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->binary($pdf, 'application/pdf');
    }

    // ── Credit note ───────────────────────────────────────────────────────────

    public function creditNote(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.void');
        $inv    = $this->findOrFail($request);
        $tenant = $request->get('tenant');
        $user   = $request->get('user');
        $amount = max(1, (int)$request->input('amount_minor', 0));
        $reason = (string)$request->input('reason', 'Credit note');

        $this->invoices->createCreditNote((int)$inv['id'], $tenant->id(), $amount, $reason, $user['id'] ?? 0);
        Session::flash('success', 'Credit note issued.');
        return $response->redirect("/invoices/{$inv['id']}");
    }

    // ── Unallocated queue ─────────────────────────────────────────────────────

    public function unallocated(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payments.view');
        $tenantId = $request->get('tenant')->id();

        $rows = \App\Core\Database::getInstance()->select(
            "SELECT up.*, p.amount_minor, p.currency_code, p.provider, p.received_at
             FROM unallocated_payments up
             JOIN payments p ON p.id = up.payment_id
             WHERE up.tenant_id = ? AND up.allocated_at IS NULL
             ORDER BY p.received_at DESC",
            [$tenantId]
        );

        return $this->layout($response, $request, 'admin/invoices/unallocated', [
            'title'    => 'Unallocated Payments',
            'rows'     => $rows,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    public function allocate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payments.record');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $user     = $request->get('user');

        $reconciler = new \App\Services\ReconciliationService(\App\Core\Database::getInstance());
        $reconciler->allocate(
            $id, $tenantId,
            (int)$request->input('customer_id', 0),
            $request->input('invoice_id') ? (int)$request->input('invoice_id') : null,
            $user['id'] ?? 0,
            (string)$request->input('notes', '')
        );

        Session::flash('success', 'Payment allocated.');
        return $response->redirect('/invoices/unallocated');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findOrFail(Request $request): array
    {
        $id  = (int)$request->route('id');
        $tid = $request->get('tenant')->id();
        $row = InvoiceModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Invoice #{$id} not found.");
        return $row;
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,
            'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
