<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Services\{UserService, Validator};

class ProfileController
{
    public function __construct(private UserService $users) {}

    public function show(Request $request, Response $response): Response
    {
        $user = $request->get('user') ?? [];
        return $this->view($response, $request, 'admin/profile', [
            'title' => 'My Profile',
            'profile' => $user,
            'errors' => [],
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $userId = Session::userId();
        $tenantId = $request->get('tenant')->id();
        $name = mb_substr(trim((string) $request->input('name', '')), 0, 200);
        $email = trim((string) $request->input('email', ''));
        $locale = trim((string) $request->input('preferred_locale', 'en'));

        if (!$userId || strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter a valid name and email address.');
            return $response->redirect('/profile');
        }

        Database::getInstance()->statement(
            "UPDATE users SET name=?, email=?, preferred_locale=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$name, $email, $locale, $userId, $tenantId]
        );
        Session::set('user_locale', $locale);
        Session::flash('success', 'Profile updated.');
        return $response->redirect('/profile');
    }

    public function updatePassword(Request $request, Response $response): Response
    {
        $userId = Session::userId();
        $tenantId = (int) $request->get('tenant')->id();
        $current = (string) $request->input('current_password', '');
        $password = (string) $request->input('password', '');
        $validator = new Validator([
            'password' => $password,
            'password_confirmation' => (string) $request->input('password_confirmation', ''),
        ], $request->get('translator'), Database::getInstance(), $tenantId);
        $validator->required('password')->password('password')->confirmed('password');

        if ($validator->fails()) {
            $messages = array_merge(...array_values($validator->errors()));
            Session::flash('error', implode(' ', $messages));
            return $response->redirect('/profile');
        }

        $hash = Database::getInstance()->scalar(
            'SELECT password_hash FROM users WHERE id = ? AND tenant_id = ? LIMIT 1',
            [$userId, $tenantId]
        );
        if (!$hash || !password_verify($current, (string) $hash)) {
            Session::flash('error', 'Current password is incorrect.');
            return $response->redirect('/profile');
        }

        $this->users->changePassword((int) $userId, $password);
        Session::flash('success', 'Password changed successfully.');
        return $response->redirect('/profile');
    }

    private function view(Response $response, Request $request, string $view, array $data): Response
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
        if (file_exists($file)) include $file;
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
