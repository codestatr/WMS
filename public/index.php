<?php

declare(strict_types=1);

/**
 * Front Controller
 * All HTTP requests enter here.
 */

define('WMS_START', microtime(true));

$app = require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\{Request, Response, Router};
use App\Core\Session;

// Start the web session before middleware and views access CSRF/auth state.
Session::start($app->config('app.session'));

// ── Require installer if not locked ──────────────────────────────────────────
if (!$app->config('app.installer_locked') && !str_starts_with($_SERVER['REQUEST_URI'] ?? '/', '/WMS/public/install')) {
    $base = rtrim($app->config('app.url', ''), '/');
    header('Location: ' . $base . '/install.php');
    exit;
}

// ── Build request & response ──────────────────────────────────────────────────
$request  = new Request();
$response = new Response($app);
$response->applySecurityHeaders(!empty($_SERVER['HTTPS']));

// ── Load routes ───────────────────────────────────────────────────────────────
$router = new Router();
require dirname(__DIR__) . '/routes/web.php';
require dirname(__DIR__) . '/routes/api.php';

// ── Dispatch ──────────────────────────────────────────────────────────────────
try {
    $result = $router->dispatch($request, $response, $app);
    $result->send();
} catch (\Throwable $e) {
    if ($e instanceof \App\Core\Exceptions\AuthorizationException && $e->getMessage() === 'portal_login_required') {
        $response->redirect('/portal/login')->send();
        exit;
    }

    if ($e instanceof \App\Core\Exceptions\AuthorizationException) {
        if ($request->expectsJson()) {
            $response->status(403)->json([
                'error' => 'forbidden',
                'message' => 'You do not have permission to perform this action.',
            ])->send();
        } else {
            $response->status(403)->view('errors/403', [
                'message' => 'You do not have permission to view this page.',
            ])->send();
        }
        exit;
    }

    $logger = $app->make(\App\Core\Logger::class);
    $logger->error('Unhandled exception', [
        'message' => $e->getMessage(),
        'file'    => $e->getFile(),
        'line'    => $e->getLine(),
        'trace'   => $app->config('app.debug') ? $e->getTraceAsString() : '[hidden]',
    ]);

    if ($request->expectsJson()) {
        $response->status(500)->json([
            'error'   => 'internal_error',
            'message' => $app->config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.',
        ])->send();
    } else {
        $response->status(500)->view('errors/500', ['debug' => $app->config('app.debug'), 'e' => $e])->send();
    }
}
