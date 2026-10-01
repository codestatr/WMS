<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;

/**
 * UssdSimulatorController — admin-only USSD phone simulator.
 * Renders a mock phone-screen UI and drives the real USSD endpoint
 * (POST /ussd/{provider}) so the simulator tests exactly the production code.
 * No separate "simulator mode" — same session service, same menu logic.
 */
class UssdSimulatorController
{
    public function show(Request $request, Response $response): Response
    {
        return $this->layout($response, $request, 'admin/ussd/simulator', [
            'title' => 'USSD Simulator',
        ]);
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale','en'),
            'isRtl'  => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate')
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale'  => $req->get('locale','en'),
            'isRtl'   => $req->get('is_rtl',false),
            'tenant'  => $req->get('tenant'),
            'user'    => $req->get('user'),
            'gate'    => $req->get('gate')
        ]));
    }
}
