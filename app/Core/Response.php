<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Response builder.
 *
 * Fluent API: $response->status(200)->json(['ok' => true])->send();
 */
class Response
{
    private int    $statusCode = 200;
    private array  $headers    = [];
    private string $body       = '';
    private bool   $sent       = false;

    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    // ── Fluent setters ────────────────────────────────────────────────────────

    public function status(int $code): static
    {
        $this->statusCode = $code;
        return $this;
    }

    public function header(string $name, string $value): static
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function withHeaders(array $headers): static
    {
        foreach ($headers as $name => $value) {
            $this->header($name, $value);
        }
        return $this;
    }

    // ── Body types ────────────────────────────────────────────────────────────

    public function json(mixed $data, int $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES): static
    {
        $encoded = json_encode($data, $flags);
        if ($encoded === false) {
            $encoded = json_encode(['error' => 'JSON encoding failed']);
        }
        $this->header('Content-Type', 'application/json; charset=utf-8');
        $this->body = $encoded;
        return $this;
    }

    public function html(string $content): static
    {
        $this->header('Content-Type', 'text/html; charset=utf-8');
        $this->body = $content;
        return $this;
    }

    public function text(string $content): static
    {
        $this->header('Content-Type', 'text/plain; charset=utf-8');
        $this->body = $content;
        return $this;
    }

    public function binary(string $content, string $contentType = 'application/octet-stream'): static
    {
        $this->header('Content-Type', $contentType);
        $this->body = $content;
        return $this;
    }

    /**
     * Render a view template and set the body.
     *
     * @param string $view  Dot-notation or slash path relative to app/Views/
     * @param array  $data  Variables to extract into the view
     */
    public function view(string $view, array $data = []): static
    {
        $path = $this->app->path('app/Views/' . str_replace('.', '/', $view) . '.php');

        if (!file_exists($path)) {
            // Fallback to generic error view
            $this->statusCode = max($this->statusCode, 500);
            $this->html("<h1>View not found: {$view}</h1>");
            return $this;
        }

        ob_start();
        extract($data, EXTR_SKIP);
        include $path;
        $this->html(ob_get_clean());
        return $this;
    }

    public function redirect(string $url, int $code = 302): static
    {
        if (str_starts_with($url, '/')) {
            $base = request_base_url();
            $url = $base . $url;
        }

        $this->statusCode = $code;
        $this->header('Location', $url);
        $this->body = '';
        return $this;
    }

    public function back(): static
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        return $this->redirect($referer);
    }

    // ── Download ──────────────────────────────────────────────────────────────

    public function download(string $filePath, ?string $filename = null): static
    {
        if (!file_exists($filePath)) {
            return $this->status(404)->text('File not found.');
        }

        $filename = $filename ?? basename($filePath);
        $this->header('Content-Disposition', 'attachment; filename="' . addslashes($filename) . '"');
        $this->header('Content-Type', mime_content_type($filePath) ?: 'application/octet-stream');
        $this->header('Content-Length', (string) filesize($filePath));
        $this->body = file_get_contents($filePath);
        return $this;
    }

    public function inlineFile(string $filePath, ?string $filename = null): static
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return $this->status(404)->text('File not found.');
        }

        $filename = $filename ?? basename($filePath);
        $filename = str_replace(["\r", "\n", '"'], ['', '', ''], $filename);
        $this->header('Content-Disposition', 'inline; filename="' . $filename . '"');
        $this->header('Content-Type', mime_content_type($filePath) ?: 'application/octet-stream');
        $this->header('Content-Length', (string) filesize($filePath));
        $this->header('X-Content-Type-Options', 'nosniff');
        return $this->binary(file_get_contents($filePath) ?: '', mime_content_type($filePath) ?: 'application/octet-stream');
    }

    // ── Getters ───────────────────────────────────────────────────────────────

    public function getStatus(): int    { return $this->statusCode; }
    public function getBody(): string   { return $this->body; }
    public function getHeaders(): array { return $this->headers; }

    // ── Send ──────────────────────────────────────────────────────────────────

    public function send(): void
    {
        if ($this->sent) {
            return;
        }
        $this->sent = true;

        $this->localizeRootRelativeUrls();

        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
        }

        echo $this->body;
    }

    /**
     * Prefix root-relative HTML links with the application's mount path.
     * This keeps legacy view links working when the app is served from a
     * subdirectory such as /WMS/public instead of the web root.
     */
    private function localizeRootRelativeUrls(): void
    {
        if (!str_starts_with(strtolower($this->headers['Content-Type'] ?? ''), 'text/html')) {
            return;
        }

        $basePath = rtrim((string) parse_url(request_base_url(), PHP_URL_PATH), '/');
        if ($basePath === '' || $basePath === '/') {
            return;
        }

        $this->body = preg_replace_callback(
            '~(\\b(?:href|action|src|formaction|poster)\\s*=\\s*["\\\'])/(?!/)([^"\\\']*)~i',
            static function (array $match) use ($basePath): string {
                $targetPath = '/' . $match[2];
                if ($targetPath === $basePath || str_starts_with($targetPath, $basePath . '/')) {
                    return $match[0];
                }

                return $match[1] . $basePath . $targetPath;
            },
            $this->body
        ) ?? $this->body;
    }

    // ── Security headers (applied by SecurityHeadersMiddleware) ───────────────

    public function applySecurityHeaders(bool $isHttps = true): static
    {
        $csp = "default-src 'self'; "
             . "script-src 'self' 'unsafe-inline' https://unpkg.com; "
             . "style-src 'self' 'unsafe-inline' https://unpkg.com; "
             . "img-src 'self' data: https://unpkg.com https://*.tile.openstreetmap.org; "
             . "font-src 'self'; "
             . "connect-src 'self'; "
             . "frame-ancestors 'none'; "
             . "base-uri 'self'; "
             . "form-action 'self';";

        return $this->withHeaders([
            'X-Frame-Options'           => 'DENY',
            'X-Content-Type-Options'    => 'nosniff',
            'Referrer-Policy'           => 'strict-origin-when-cross-origin',
            'X-XSS-Protection'          => '1; mode=block',
            'Content-Security-Policy'   => $csp,
            'Permissions-Policy'        => 'geolocation=(self), camera=(self)',
            'Strict-Transport-Security' => $isHttps ? 'max-age=31536000; includeSubDomains' : '',
        ]);
    }
}
