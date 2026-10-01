<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Services\NotificationService;
use App\Services\Validator;

/**
 * NotificationTemplateController — admin-editable per-locale notification templates.
 * Rendered with machine_draft warning; status workflow: machine_draft → needs_review → approved.
 */
class NotificationTemplateController
{
    private NotificationService $ns;

    public function __construct(NotificationService $ns)
    {
        $this->ns = $ns;
    }

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $tenantId  = $request->get('tenant')->id();
        $channel   = $request->input('channel');
        $templates = $this->ns->listTemplates($tenantId, $channel ?: null);

        return $this->layout($response, $request, 'admin/notifications/templates', [
            'title'     => 'Notification Templates',
            'templates' => $templates,
            'channel'   => $channel,
        ]);
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $id  = (int) $request->route('id');
        $tpl = \App\Core\Database::getInstance()->selectOne(
            "SELECT * FROM notification_templates WHERE id = ? LIMIT 1", [$id]
        );
        if (!$tpl) throw new \App\Core\Exceptions\NotFoundException();

        return $this->layout($response, $request, 'admin/notifications/template_edit', [
            'title'    => 'Edit Template: ' . $tpl['slug'],
            'template' => $tpl,
            'errors'   => [],
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $trans    = $request->get('translator');
        $input    = $request->only(['subject','body','status']);

        $v = new Validator($input, $trans);
        $v->required('body')->in('status', ['machine_draft','needs_review','approved']);

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/notifications/templates/{$id}/edit");
        }

        \App\Core\Database::getInstance()->statement(
            "UPDATE notification_templates SET subject=?, body=?, status=?, updated_at=NOW() WHERE id=? AND (tenant_id=? OR tenant_id IS NULL)",
            [$v->string('subject') ?? '', $v->string('body'), $input['status'] ?? 'needs_review', $id, $tenantId]
        );

        Session::flash('success', t('general.saved'));
        return $response->redirect('/notifications/templates');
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
