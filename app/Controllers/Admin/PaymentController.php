<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};

/**
 * PaymentController - payment ledger for staff.
 */
class PaymentController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payments.view');
        $tenantId = $request->get('tenant')->id();
        $filters = $request->only(['status', 'method', 'from', 'to', 'q']);
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 30;
        $bindings = [$tenantId];
        $where = 'p.tenant_id = ?';

        if (!empty($filters['status'])) {
            $where .= ' AND p.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['method'])) {
            $where .= ' AND p.method = ?';
            $bindings[] = $filters['method'];
        }
        if (!empty($filters['from'])) {
            $where .= ' AND COALESCE(p.received_at, p.created_at) >= ?';
            $bindings[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where .= ' AND COALESCE(p.received_at, p.created_at) <= ?';
            $bindings[] = $filters['to'] . ' 23:59:59';
        }
        if (!empty($filters['q'])) {
            $where .= ' AND (c.name LIKE ? OR c.phone LIKE ? OR p.provider_ref LIKE ? OR i.invoice_number LIKE ?)';
            $query = '%' . $filters['q'] . '%';
            array_push($bindings, $query, $query, $query, $query);
        }

        $db = Database::getInstance();
        $total = (int) $db->scalar(
            "SELECT COUNT(*) FROM payments p
             JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices i ON i.id = p.invoice_id
             WHERE {$where}",
            $bindings
        );
        $offset = ($page - 1) * $perPage;
        $rows = $db->select(
            "SELECT p.id, p.amount_minor, p.currency_code, p.method, p.provider,
                    p.provider_ref, p.status, p.received_at, p.created_at,
                    c.name AS customer_name, c.phone AS customer_phone,
                    i.id AS invoice_id, i.invoice_number
             FROM payments p
             JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices i ON i.id = p.invoice_id
             WHERE {$where}
             ORDER BY COALESCE(p.received_at, p.created_at) DESC, p.id DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        $result = [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
        ];

        if ($request->expectsJson()) {
            return $response->json($result);
        }

        return $this->layout($response, $request, 'admin/payments/index', [
            'title' => 'Payments',
            'result' => $result,
            'filters' => $filters,
            'statuses' => ['pending', 'completed', 'failed', 'reversed', 'refunded'],
            'methods' => ['cash', 'bank', 'mpesa', 'airtel', 'mtn_momo', 'card', 'wallet'],
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    private function layout(Response $response, Request $request, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'user' => $request->get('user'),
            'gate' => $request->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) {
            include $file;
        }
        $content = ob_get_clean();

        return $response->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'user' => $request->get('user'),
            'gate' => $request->get('gate'),
        ]));
    }
}
