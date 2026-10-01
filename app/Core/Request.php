<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Request wrapper.
 *
 * Wraps PHP superglobals. All input is raw until explicitly validated.
 * Use input() for read access; never echo superglobals directly.
 */
class Request
{
    private array  $routeParams = [];
    private ?array $jsonBody    = null;
    private array  $attributes  = [];   // arbitrary per-request data (tenant, user, etc.)

    // ── HTTP basics ───────────────────────────────────────────────────────────

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $uri    = (string) $uri;

        // Strip the subdirectory base path so routes match regardless of install location.
        // e.g. /WMS/public/dashboard → /dashboard
        $script = $_SERVER['SCRIPT_NAME'] ?? '';               // e.g. /WMS/public/index.php
        $base   = rtrim(dirname($script), '/\\');              // e.g. /WMS/public
        if ($base !== '' && $base !== '/' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }

        return '/' . ltrim($uri, '/');
    }

    public function fullUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
    }

    public function isMethod(string $method): bool
    {
        return strtoupper($method) === $this->method();
    }

    public function isAjax(): bool
    {
        return ($this->header('X-Requested-With') === 'XMLHttpRequest')
            || str_contains($this->header('Accept') ?? '', 'application/json');
    }

    public function isJson(): bool
    {
        return str_contains($this->header('Content-Type') ?? '', 'application/json');
    }

    public function expectsJson(): bool
    {
        return $this->isAjax() || $this->isJson();
    }

    public function ip(): string
    {
        // Prefer forwarded IP (behind load balancer/proxy); sanitize.
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP']  ?? null,  // Cloudflare
            $_SERVER['HTTP_X_FORWARDED_FOR']   ?? null,
            $_SERVER['REMOTE_ADDR']            ?? '0.0.0.0',
        ];

        foreach ($candidates as $ip) {
            if ($ip === null) {
                continue;
            }
            // X-Forwarded-For may contain a list; take the first
            $ip = trim(explode(',', $ip)[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '0.0.0.0';
    }

    // ── Input ─────────────────────────────────────────────────────────────────

    /**
     * Get a value from GET, POST, JSON body, or route params — in that order.
     * Returns raw string; validate before use.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        if (isset($this->routeParams[$key])) {
            return $this->routeParams[$key];
        }

        if (isset($_POST[$key])) {
            return $_POST[$key];
        }

        if (isset($_GET[$key])) {
            return $_GET[$key];
        }

        $json = $this->json();
        if (isset($json[$key])) {
            return $json[$key];
        }

        return $default;
    }

    /** Return all input (merged GET + POST + JSON, route params excluded). */
    public function all(): array
    {
        return array_merge($this->json(), $_GET, $_POST);
    }

    /** Only the specified keys. */
    public function only(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    /** All except the specified keys. */
    public function except(array $keys): array
    {
        return array_diff_key($this->all(), array_flip($keys));
    }

    public function has(string $key): bool
    {
        return $this->input($key) !== null;
    }

    public function filled(string $key): bool
    {
        $val = $this->input($key);
        return $val !== null && $val !== '';
    }

    public function bool(string $key, bool $default = false): bool
    {
        return boolish($this->input($key, $default), $default);
    }

    /** Return JSON body as array (lazy-decoded). */
    public function json(): array
    {
        if ($this->jsonBody === null) {
            if ($this->isJson()) {
                $raw = file_get_contents('php://input');
                $decoded = json_decode($raw ?: '', true);
                $this->jsonBody = is_array($decoded) ? $decoded : [];
            } else {
                $this->jsonBody = [];
            }
        }
        return $this->jsonBody;
    }

    // ── Files ─────────────────────────────────────────────────────────────────

    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    public function hasFile(string $key): bool
    {
        return isset($_FILES[$key]) && $_FILES[$key]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    // ── Headers ───────────────────────────────────────────────────────────────

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        // Some headers like Content-Type have no HTTP_ prefix
        $alt = strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$key] ?? $_SERVER[$alt] ?? null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization');
        if ($auth && preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return $m[1];
        }
        return null;
    }

    // ── Route params ──────────────────────────────────────────────────────────

    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    // ── Per-request attributes (tenant, user, etc.) ───────────────────────────

    public function set(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    // ── Locale detection ──────────────────────────────────────────────────────

    /**
     * Best-effort locale from Accept-Language header.
     * Returns the primary language tag (e.g. 'sw', 'en').
     */
    public function preferredLocale(array $supported = ['en']): string
    {
        $header = $this->header('Accept-Language') ?? '';
        if (!$header) {
            return $supported[0] ?? 'en';
        }

        // Parse "sw-KE,sw;q=0.9,en-US;q=0.8,en;q=0.7"
        $locales = [];
        foreach (explode(',', $header) as $part) {
            $parts = explode(';q=', trim($part));
            $code  = strtolower(substr(trim($parts[0]), 0, 2)); // take primary subtag
            $q     = isset($parts[1]) ? (float) $parts[1] : 1.0;
            $locales[$code] = max($locales[$code] ?? 0, $q);
        }

        arsort($locales);

        foreach (array_keys($locales) as $code) {
            if (in_array($code, $supported)) {
                return $code;
            }
        }

        return $supported[0] ?? 'en';
    }
}
