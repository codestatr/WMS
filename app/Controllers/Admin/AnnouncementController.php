<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * AnnouncementController — admin management of public announcements.
 *
 * Announcements are shown on the public /announcements page and use the
 * schema columns published_at, audience, and type defined in the WMS schema.
 *
 * Permissions:
 *   index/show   → announcements.view
 *   create/edit  → announcements.manage
 *   publish      → announcements.manage
 */
class AnnouncementController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $page    = max(1, (int) $request->input('page', 1));
        $perPage = 20;
        $filter  = $request->input('status', '');

        $where    = 'a.tenant_id = ?';
        $bindings = [$tenantId];
        if ($filter === 'published')   { $where .= ' AND published_at IS NOT NULL AND (expires_at IS NULL OR expires_at >= NOW())'; }
        if ($filter === 'unpublished') { $where .= ' AND published_at IS NULL'; }

        $total  = (int) $db->scalar("SELECT COUNT(*) FROM announcements a WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT a.*, u.name AS author_name
             FROM announcements a
             LEFT JOIN users u ON u.id = a.created_by
             WHERE {$where}
             ORDER BY a.is_pinned DESC, a.published_at DESC, a.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return $this->view($response, $request, 'admin/announcements/index', [
            'title'     => 'Announcements',
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
            'filter'    => $filter,
        ]);
    }

    // ── Create / Store ────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $zones    = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND deleted_at IS NULL ORDER BY name", [$tenantId]);

        return $this->view($response, $request, 'admin/announcements/form', [
            'title'        => 'New Announcement',
            'announcement' => null,
            'zones'        => $zones,
            'errors'       => [],
            'old'          => ['published_at' => '', 'expires_at' => '', 'audience' => 'all', 'type' => 'general'],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $userId   = Session::userId();
        $db       = Database::getInstance();

        $data   = $this->extractData($request);
        $errors = $this->validate($data);

        if ($errors) {
            $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND deleted_at IS NULL ORDER BY name", [$tenantId]);
            return $this->view($response, $request, 'admin/announcements/form', [
                'title' => 'New Announcement', 'announcement' => null,
                'zones' => $zones, 'errors' => $errors, 'old' => $data,
            ]);
        }

        $db->insert(
            "INSERT INTO announcements
                (tenant_id, title, body, translations, type, audience, published_at, expires_at, is_pinned, created_by, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
            [
                $tenantId,
                $data['title'],
                $data['body'],
                $data['translations'],
                $data['type'],
                $data['audience'],
                $data['published_at'] ?: null,
                $data['expires_at'] ?: null,
                $data['is_pinned'],
                $userId,
            ]
        );

        Session::flash('success', 'Announcement created.');
        return $response->redirect('/announcements/manage');
    }

    // ── Edit / Update ─────────────────────────────────────────────────────────

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $db       = Database::getInstance();

        $ann = $db->selectOne("SELECT * FROM announcements WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]);
        if (!$ann) return $response->status(404)->view('errors/404');

        $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND deleted_at IS NULL ORDER BY name", [$tenantId]);

        return $this->view($response, $request, 'admin/announcements/form', [
            'title'        => 'Edit Announcement',
            'announcement' => $ann,
            'zones'        => $zones,
            'errors'       => [],
            'old'          => $ann,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $db       = Database::getInstance();

        $ann = $db->selectOne("SELECT id FROM announcements WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]);
        if (!$ann) return $response->status(404)->view('errors/404');

        $data   = $this->extractData($request);
        $errors = $this->validate($data);

        if ($errors) {
            $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND deleted_at IS NULL ORDER BY name", [$tenantId]);
            $full  = $db->selectOne("SELECT * FROM announcements WHERE id=? LIMIT 1", [$id]);
            return $this->view($response, $request, 'admin/announcements/form', [
                'title' => 'Edit Announcement', 'announcement' => $full,
                'zones' => $zones, 'errors' => $errors, 'old' => $data,
            ]);
        }

        $db->statement(
            "UPDATE announcements
             SET title=?, body=?, translations=?, type=?, audience=?, published_at=?, expires_at=?, is_pinned=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                $data['title'],
                $data['body'],
                $data['translations'],
                $data['type'],
                $data['audience'],
                $data['published_at'] ?: null,
                $data['expires_at'] ?: null,
                $data['is_pinned'],
                $id,
                $tenantId,
            ]
        );

        Session::flash('success', 'Announcement updated.');
        return $response->redirect('/announcements/manage');
    }

    // ── Publish / Unpublish ───────────────────────────────────────────────────

    public function publish(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        Database::getInstance()->statement(
            "UPDATE announcements SET published_at=COALESCE(published_at,NOW()), updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$id, $tenantId]
        );

        Session::flash('success', 'Announcement published.');
        return $response->redirect('/announcements/manage');
    }

    public function unpublish(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        Database::getInstance()->statement(
            "UPDATE announcements SET published_at=NULL, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$id, $tenantId]
        );

        Session::flash('success', 'Announcement unpublished.');
        return $response->redirect('/announcements/manage');
    }

    public function togglePin(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        $db = Database::getInstance();
        $current = $db->scalar("SELECT is_pinned FROM announcements WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]);
        if ($current === null) {
            Session::flash('error', 'Announcement not found.');
            return $response->redirect('/announcements/manage');
        }

        $nextPinned = ((int) $current) ? 0 : 1;
        $db->statement(
            "UPDATE announcements SET is_pinned=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$nextPinned, $id, $tenantId]
        );

        Session::flash('success', $nextPinned ? 'Announcement pinned.' : 'Announcement unpinned.');
        return $response->redirect('/announcements/manage');
    }

    // ── Destroy ───────────────────────────────────────────────────────────────

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('announcements.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        Database::getInstance()->statement(
            "DELETE FROM announcements WHERE id=? AND tenant_id=?", [$id, $tenantId]
        );

        Session::flash('success', 'Announcement deleted.');
        return $response->redirect('/announcements/manage');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function extractData(Request $request): array
    {
        $type = $request->input('type', 'general');
        $type = in_array($type, ['general', 'disruption', 'alert'], true) ? $type : 'general';

        $audience = $request->input('audience', 'all');
        $audience = in_array($audience, ['all', 'customers', 'drivers', 'collectors'], true) ? $audience : 'all';

        // Swahili translations from form (optional)
        $sw_title = trim((string) $request->input('sw_title', ''));
        $sw_body  = trim((string) $request->input('sw_body', ''));
        $translations = [];
        if ($sw_title || $sw_body) {
            $translations['sw'] = array_filter(['title' => $sw_title, 'body' => $sw_body]);
        }

        return [
            'title'        => mb_substr(trim((string) $request->input('title', '')), 0, 255),
            'body'         => mb_substr(trim((string) $request->input('body', '')), 0, 10000),
            'translations' => json_encode($translations),
            'type'         => $type,
            'audience'     => $audience,
            'published_at' => $request->input('published_at', ''),
            'expires_at'   => $request->input('expires_at', ''),
            'is_pinned'    => $request->bool('is_pinned', false) ? 1 : 0,
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (strlen($data['title']) < 2) {
            $errors['title'] = ['Title is required (min 2 characters).'];
        }
        if (strlen($data['body']) < 2) {
            $errors['body'] = ['Body content is required.'];
        }
        return $errors;
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]), EXTR_SKIP);
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
