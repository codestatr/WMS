<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};

/** Tenant-scoped results for the shared staff search box. */
class SearchController
{
    public function index(Request $request, Response $response): Response
    {
        $query = mb_substr(trim((string) $request->input('q', '')), 0, 120);
        $results = [];
        $tenantId = (int) $request->get('tenant')->id();
        $gate = $request->get('gate');

        if ($query !== '') {
            $db = Database::getInstance();
            $like = '%' . $query . '%';

            if ($gate?->allows('customers.view')) {
                $results['Customers'] = $db->select(
                    "SELECT id, name AS title, CONCAT_WS(' · ', phone, email) AS detail
                     FROM customers WHERE tenant_id=? AND deleted_at IS NULL
                       AND (name LIKE ? OR phone LIKE ? OR email LIKE ? OR tax_id LIKE ?)
                     ORDER BY name LIMIT 10",
                    [$tenantId, $like, $like, $like, $like]
                );
                foreach ($results['Customers'] as &$row) $row['url'] = '/customers/' . (int) $row['id'];
                unset($row);
            }

            if ($gate?->allows('properties.view')) {
                $results['Properties'] = $db->select(
                    "SELECT p.id, COALESCE(NULLIF(p.plot_number,''), NULLIF(p.building_name,''), CONCAT('Property #',p.id)) AS title,
                            CONCAT_WS(' · ', p.landmark, c.name) AS detail
                     FROM properties p LEFT JOIN customers c ON c.id=p.customer_id AND c.tenant_id=p.tenant_id
                     WHERE p.tenant_id=? AND p.deleted_at IS NULL
                       AND (p.plot_number LIKE ? OR p.building_name LIKE ? OR p.landmark LIKE ? OR p.plus_code LIKE ? OR c.name LIKE ?)
                     ORDER BY p.id DESC LIMIT 10",
                    [$tenantId, $like, $like, $like, $like, $like]
                );
                foreach ($results['Properties'] as &$row) $row['url'] = '/properties/' . (int) $row['id'];
                unset($row);
            }

            if ($gate?->allows('invoices.view')) {
                $results['Invoices'] = $db->select(
                    "SELECT i.id, i.invoice_number AS title,
                            CONCAT_WS(' · ', c.name, i.status) AS detail
                     FROM invoices i LEFT JOIN customers c ON c.id=i.customer_id AND c.tenant_id=i.tenant_id
                     WHERE i.tenant_id=? AND (i.invoice_number LIKE ? OR c.name LIKE ?)
                     ORDER BY i.id DESC LIMIT 10",
                    [$tenantId, $like, $like]
                );
                foreach ($results['Invoices'] as &$row) $row['url'] = '/invoices/' . (int) $row['id'];
                unset($row);
            }
        }

        if ($request->expectsJson()) return $response->json(['query' => $query, 'results' => $results]);

        ob_start();
        $title = 'Search';
        include base_path('app/Views/admin/search/index.php');
        $content = ob_get_clean();
        return $response->view('layouts/app', [
            'title' => $title, 'content' => $content,
            'locale' => $request->get('locale', 'en'), 'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'), 'user' => $request->get('user'), 'gate' => $gate,
        ]);
    }
}
