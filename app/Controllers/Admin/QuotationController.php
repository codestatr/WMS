<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session, Money};
use App\Services\NotificationService;

/** Create and email quotations to customers and prospects. */
class QuotationController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $tenantId = $request->get('tenant')->id();
        $rows = Database::getInstance()->select(
            'SELECT id, quote_number, prospect_name, prospect_email, total_minor, currency_code, status, created_at, valid_until
             FROM quotations WHERE tenant_id=? ORDER BY id DESC LIMIT 100',
            [$tenantId]
        );

        return $this->layout($response, $request, 'admin/quotations/index', [
            'title' => 'Quotations', 'quotations' => $rows,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        return $this->layout($response, $request, 'admin/quotations/form', [
            'title' => 'New quotation', 'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        $tenant = $request->get('tenant');
        $tenantId = $tenant->id();
        $name = trim((string) $request->input('prospect_name', ''));
        $email = trim((string) $request->input('prospect_email', ''));
        $lines = $request->input('lines', []);

        if ($name === '' || mb_strlen($name) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter the recipient name and a valid email address.');
            return $response->redirect('/quotations/create');
        }
        if (!is_array($lines)) $lines = [];

        $items = [];
        foreach ($lines as $line) {
            if (!is_array($line)) continue;
            $description = trim((string) ($line['description'] ?? ''));
            $amount = $line['unit_price'] ?? null;
            $quantity = $line['quantity'] ?? 1;
            if ($description === '' || $amount === null || !is_numeric($amount) || !is_numeric($quantity)) continue;
            $quantity = (float) $quantity;
            if ($quantity <= 0 || $quantity > 1000000) continue;
            $unitMinor = max(0, Money::of((string) $amount, $tenant->currencyCode())->minor());
            $lineMinor = (int) round($unitMinor * $quantity);
            $items[] = [
                'description' => mb_substr($description, 0, 300),
                'quantity' => $quantity,
                'unit_price_minor' => $unitMinor,
                'total_minor' => $lineMinor,
            ];
        }
        if (!$items) {
            Session::flash('error', 'Add at least one complete quotation line.');
            return $response->redirect('/quotations/create');
        }

        $subtotal = array_sum(array_column($items, 'total_minor'));
        $validUntil = trim((string) $request->input('valid_until', ''));
        if ($validUntil !== '') {
            $validDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);
            if (!$validDate || $validDate->format('Y-m-d') !== $validUntil) {
                Session::flash('error', 'Enter a valid quotation expiry date.');
                return $response->redirect('/quotations/create');
            }
        }
        $message = trim((string) $request->input('message', ''));
        $message = $message !== '' ? mb_substr($message, 0, 3000) : null;
        $user = $request->get('user');
        $db = Database::getInstance();

        $quoteId = $db->transaction(function (Database $db) use ($tenantId, $name, $email, $tenant, $subtotal, $validUntil, $message, $user, $items): int {
            $id = $db->insert(
                "INSERT INTO quotations (tenant_id, prospect_name, prospect_email, currency_code, subtotal_minor, total_minor, message, status, valid_until, created_by, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,'draft',?,?,NOW(),NOW())",
                [$tenantId, $name, $email, $tenant->currencyCode(), $subtotal, $subtotal, $message, $validUntil ?: null, $user['id'] ?? null]
            );
            $number = 'QUO-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            $db->statement('UPDATE quotations SET quote_number=? WHERE id=? AND tenant_id=?', [$number, $id, $tenantId]);
            foreach ($items as $i => $item) {
                $db->insert(
                    'INSERT INTO quotation_items (tenant_id, quotation_id, description, quantity, unit_price_minor, total_minor, sort_order, created_at) VALUES (?,?,?,?,?,?,?,NOW())',
                    [$tenantId, $id, $item['description'], $item['quantity'], $item['unit_price_minor'], $item['total_minor'], $i]
                );
            }
            return $id;
        });

        Session::flash('success', 'Quotation saved as a draft. Review it and send it by email.');
        return $response->redirect('/quotations/' . $quoteId);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $tenantId = $request->get('tenant')->id();
        $quote = $this->findOrFail((int) $request->route('id'), $tenantId);
        $items = Database::getInstance()->select(
            'SELECT * FROM quotation_items WHERE quotation_id=? AND tenant_id=? ORDER BY sort_order, id',
            [$quote['id'], $tenantId]
        );
        return $this->layout($response, $request, 'admin/quotations/show', [
            'title' => 'Quotation ' . $quote['quote_number'], 'quotation' => $quote, 'items' => $items,
        ]);
    }

    public function send(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.create');
        $tenant = $request->get('tenant');
        $tenantId = $tenant->id();
        $quote = $this->findOrFail((int) $request->route('id'), $tenantId);
        if ($quote['status'] !== 'draft') {
            Session::flash('error', 'Only draft quotations can be sent.');
            return $response->redirect('/quotations/' . $quote['id']);
        }

        $db = Database::getInstance();
        $items = $db->select(
            'SELECT description, quantity, total_minor FROM quotation_items WHERE quotation_id=? AND tenant_id=? ORDER BY sort_order, id',
            [$quote['id'], $tenantId]
        );
        $lines = array_map(static fn(array $item): string => sprintf(
            '%s  x %s  %s',
            $item['description'],
            rtrim(rtrim(number_format((float) $item['quantity'], 3, '.', ','), '0'), '.'),
            format_money((int) $item['total_minor'], $quote['currency_code'])
        ), $items);
        $tenantName = $tenant->productName();
        $subject = 'Quotation ' . $quote['quote_number'] . ' from ' . $tenantName;
        $body = "Hello {$quote['prospect_name']},\n\nPlease find your quotation below.\n\n"
            . 'Quotation: ' . $quote['quote_number'] . "\n"
            . implode("\n", $lines) . "\n\n"
            . 'Total: ' . format_money((int) $quote['total_minor'], $quote['currency_code']) . "\n"
            . (!empty($quote['valid_until']) ? 'Valid until: ' . $quote['valid_until'] . "\n" : '')
            . (!empty($quote['message']) ? "\n" . $quote['message'] . "\n" : "\n")
            . "\nRegards,\n{$tenantName}";

        (new NotificationService($db))->sendRaw(
            $tenantId, 'email', $quote['prospect_email'], $subject, $body, 'en', 'quotation', (int) $quote['id']
        );
        $db->statement("UPDATE quotations SET status='sent', email_queued_at=NOW(), updated_at=NOW() WHERE id=? AND tenant_id=?", [$quote['id'], $tenantId]);

        Session::flash('success', 'Quotation email queued for delivery.');
        return $response->redirect('/quotations/' . $quote['id']);
    }

    private function findOrFail(int $id, int $tenantId): array
    {
        $quote = Database::getInstance()->selectOne('SELECT * FROM quotations WHERE id=? AND tenant_id=? LIMIT 1', [$id, $tenantId]);
        if (!$quote) throw new \App\Core\Exceptions\NotFoundException('Quotation not found.');
        return $quote;
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale' => $req->get('locale', 'en'), 'isRtl' => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'), 'user' => $req->get('user'), 'gate' => $req->get('gate')]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content' => $content,
            'locale' => $req->get('locale', 'en'), 'isRtl' => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'), 'user' => $req->get('user'), 'gate' => $req->get('gate')]));
    }
}
