<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\TicketModel;
use App\Services\{NotificationService, Validator};

/**
 * TicketController — support tickets with SLA, priority, assignment, satisfaction.
 */
class TicketController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','priority','assigned_to','q']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = TicketModel::forTenant($tenantId, $filters, $page);
        $breaches = TicketModel::slaBreach($tenantId);

        return $this->layout($response, $request, 'admin/tickets/index', [
            'title'      => t('nav.support'),
            'result'     => $result,
            'filters'    => $filters,
            'breaches'   => count($breaches),
            'statuses'   => ['open','in_progress','pending_customer','resolved','closed'],
            'priorities' => ['urgent','high','medium','low'],
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.view');
        $ticket  = $this->findOrFail($request);
        $replies = TicketModel::replies((int)$ticket['id']);

        return $this->layout($response, $request, 'admin/tickets/show', [
            'title'   => $ticket['reference'] . ': ' . e($ticket['subject']),
            'ticket'  => $ticket,
            'replies' => $replies,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        return $this->layout($response, $request, 'admin/tickets/form', [
            'title'      => 'New Ticket',
            'ticket'     => null,
            'errors'     => [], 'old' => [],
            'priorities' => ['urgent','high','medium','low'],
            'categories' => ['billing','collection','technical','complaint','general'],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $user     = $request->get('user');
        $trans    = $request->get('translator');
        $input    = $request->only(['customer_id','category','priority','subject']);

        $v = new Validator($input, $trans);
        $v->required('subject')->maxLength('subject',255)
          ->required('category')->required('priority')
          ->in('priority',['urgent','high','medium','low']);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/tickets/form', [
                'title'      => 'New Ticket', 'ticket' => null,
                'errors'     => $v->errors(), 'old' => $input,
                'priorities' => ['urgent','high','medium','low'],
                'categories' => ['billing','collection','technical','complaint','general'],
            ]);
        }

        $id = TicketModel::open([
            'tenant_id'   => $tenantId,
            'customer_id' => $v->int('customer_id'),
            'user_id'     => $user['id'] ?? null,
            'category'    => $input['category'],
            'priority'    => $input['priority'],
            'subject'     => $v->string('subject'),
            'origin'      => 'web',
            'locale'      => $request->get('locale','en'),
        ]);

        // Add initial body as first reply if provided
        $body = trim((string)$request->input('body',''));
        if ($body) {
            TicketModel::addReply([
                'tenant_id' => $tenantId,
                'ticket_id' => $id,
                'user_id'   => $user['id'] ?? null,
                'body'      => $body,
                'is_internal' => false,
            ]);
        }

        Session::flash('success', t('general.saved'));
        return $response->redirect("/tickets/{$id}");
    }

    public function reply(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        $ticket   = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $user     = $request->get('user');
        $body     = trim((string)$request->input('body',''));
        $internal = $request->bool('is_internal');

        if (!$body) {
            Session::flash('error', 'Reply body is required.');
            return $response->redirect("/tickets/{$ticket['id']}");
        }

        TicketModel::addReply([
            'tenant_id'   => $tenantId,
            'ticket_id'   => $ticket['id'],
            'user_id'     => $user['id'] ?? null,
            'body'        => $body,
            'is_internal' => $internal,
        ]);

        // Update status to in_progress if it was open
        if ($ticket['status'] === 'open') {
            TicketModel::assign((int)$ticket['id'], $tenantId, $user['id'] ?? 0);
        }

        // Notify customer (if not internal) — async via queue
        if (!$internal && $ticket['customer_id']) {
            $ns = new NotificationService(\App\Core\Database::getInstance());
            $customer = \App\Core\Database::getInstance()->selectOne(
                "SELECT email, phone, language FROM customers WHERE id = ? LIMIT 1", [$ticket['customer_id']]
            );
            if ($customer && $customer['email']) {
                $ns->sendRaw(
                    $tenantId, 'email', $customer['email'],
                    "Re: Ticket {$ticket['reference']}: " . $ticket['subject'],
                    $body,
                    $customer['language'] ?? 'en',
                    'ticket', (int)$ticket['id']
                );
            }
        }

        Session::flash('success', 'Reply added.');
        return $response->redirect("/tickets/{$ticket['id']}");
    }

    public function assign(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        $ticket   = $this->findOrFail($request);
        $assignTo = (int)$request->input('assigned_to', 0);
        if ($assignTo) {
            TicketModel::assign((int)$ticket['id'], $request->get('tenant')->id(), $assignTo);
        }
        Session::flash('success', t('general.saved'));
        return $response->redirect("/tickets/{$ticket['id']}");
    }

    public function resolve(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        $ticket = $this->findOrFail($request);
        TicketModel::resolve((int)$ticket['id'], $request->get('tenant')->id());
        Session::flash('success', 'Ticket resolved.');
        return $response->redirect("/tickets/{$ticket['id']}");
    }

    public function close(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.manage');
        $ticket = $this->findOrFail($request);
        $rating = $request->input('satisfaction') ? (int)$request->input('satisfaction') : null;
        TicketModel::close((int)$ticket['id'], $request->get('tenant')->id(), $rating);
        Session::flash('success', 'Ticket closed.');
        return $response->redirect('/tickets');
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int)$request->route('id');
        $tid = $request->get('tenant')->id();
        $row = TicketModel::findBy(['id'=>$id,'tenant_id'=>$tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Ticket #{$id} not found.");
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
