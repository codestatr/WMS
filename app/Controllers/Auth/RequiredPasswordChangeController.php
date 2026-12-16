<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Database, Request, Response, Session};
use App\Services\{UserService, Validator};

/** Makes new staff replace the shared initial password before using the app. */
class RequiredPasswordChangeController
{
    public function __construct(private UserService $users) {}

    public function show(Request $request, Response $response): Response
    {
        return $response->view('auth/required-password-change', [
            'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title' => 'Change Initial Password',
            'errors' => [],
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $user = $request->get('user');
        $password = (string)$request->input('password', '');
        $validator = new Validator([
            'password' => $password,
            'password_confirmation' => (string)$request->input('password_confirmation', ''),
        ], $request->get('translator'), Database::getInstance(), (int) $request->get('tenant')->id());
        $validator->required('password')->password('password')->confirmed('password');

        if ($validator->fails()) {
            return $response->view('auth/required-password-change', [
                'locale' => $request->get('locale', 'en'),
                'isRtl' => $request->get('is_rtl', false),
                'tenant' => $request->get('tenant'),
                'title' => 'Change Initial Password',
                'errors' => $validator->errors(),
            ]);
        }

        $this->users->changePassword((int)$user['id'], $password);
        Session::flash('success', 'Your password has been updated.');
        $role = $user['role_slug'] ?? '';
        $linkedCollector = $role !== 'driver' && (bool) Database::getInstance()->scalar(
            "SELECT 1 FROM collectors
             WHERE user_id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [(int)$user['id'], (int)$user['tenant_id']]
        );
        $destination = $role === 'community_collector' || $linkedCollector
            ? '/collector/jobs'
            : ($role === 'driver' ? '/driver/jobs' : '/dashboard');
        return $response->redirect($destination);
    }
}
