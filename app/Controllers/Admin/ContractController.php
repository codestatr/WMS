<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{ContractModel, CustomerModel};
use App\Services\Validator;

/**
 * ContractController — create, renew, upload signed document.
 */
class ContractController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.view');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int) $request->route('customer_id');

        $customer  = CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $tenantId]);
        if (!$customer) throw new \App\Core\Exceptions\NotFoundException();

        return $this->layout($response, $request, 'admin/contracts/index', [
            'title'     => 'Contracts: ' . e($customer['name']),
            'customer'  => $customer,
            'contracts' => ContractModel::forCustomer($customerId, $tenantId),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $customerId = (int) $request->route('customer_id');
        $trans      = $request->get('translator');
        $user       = $request->get('user');

        $input = $request->only([
            'title','start_date','end_date','agreed_volume',
            'renewal_reminder_days','auto_renew','notes',
        ]);

        $v = new Validator($input, $trans);
        $v->required('title')->maxLength('title', 200)
          ->required('start_date')->date('start_date')
          ->sometimes('end_date', fn($v, $f) => $v->date($f));

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/customers/{$customerId}/contracts");
        }

        // Handle signed document upload
        $docPath = null;
        if ($request->hasFile('signed_doc')) {
            $file    = $request->file('signed_doc');
            $allowed = ['application/pdf','image/jpeg','image/png'];
            if (in_array(mime_content_type($file['tmp_name']), $allowed)) {
                $dir  = storage_path('uploads/attachments/' . $tenantId);
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $name = 'contract_' . time() . '_' . bin2hex(random_bytes(4))
                    . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
                $docPath = "uploads/attachments/{$tenantId}/{$name}";
            }
        }

        ContractModel::create([
            'tenant_id'              => $tenantId,
            'customer_id'            => $customerId,
            'title'                  => $v->string('title'),
            'start_date'             => $input['start_date'],
            'end_date'               => $v->string('end_date'),
            'agreed_volume'          => $v->float('agreed_volume'),
            'renewal_reminder_days'  => $v->int('renewal_reminder_days') ?? 30,
            'auto_renew'             => $v->bool('auto_renew') ? 1 : 0,
            'signed_doc_path'        => $docPath,
            'notes'                  => $v->string('notes'),
            'status'                 => 'active',
            'created_by'             => $user['id'] ?? null,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/customers/{$customerId}/contracts");
    }

    public function renew(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenantId   = $request->get('tenant')->id();
        $id         = (int) $request->route('id');
        $customerId = (int) $request->route('customer_id');

        $contract = ContractModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$contract) throw new \App\Core\Exceptions\NotFoundException();

        // Create a new contract cloned from the current, with new dates
        $newStart = $contract['end_date'] ?? date('Y-m-d');
        $newEnd   = null;
        if ($contract['start_date'] && $contract['end_date']) {
            $length = (new \DateTime($contract['start_date']))->diff(new \DateTime($contract['end_date']));
            $newEnd = (new \DateTime($newStart))->add($length)->format('Y-m-d');
        }

        ContractModel::create([
            'tenant_id'           => $tenantId,
            'customer_id'         => (int) $contract['customer_id'],
            'subscription_id'     => $contract['subscription_id'],
            'title'               => $contract['title'] . ' (Renewed)',
            'start_date'          => $newStart,
            'end_date'            => $newEnd,
            'agreed_volume'       => $contract['agreed_volume'],
            'renewal_reminder_days' => $contract['renewal_reminder_days'],
            'auto_renew'          => $contract['auto_renew'],
            'notes'               => $contract['notes'],
            'status'              => 'active',
        ]);

        // Close old contract
        ContractModel::update(['status' => 'expired'], ['id' => $id, 'tenant_id' => $tenantId]);

        Session::flash('success', 'Contract renewed.');
        return $response->redirect("/customers/{$customerId}/contracts");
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
