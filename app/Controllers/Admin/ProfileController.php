<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

class ProfileController
{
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
