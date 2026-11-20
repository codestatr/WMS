<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session manager.
 *
 * Wraps PHP sessions with:
 *  - Secure cookie settings
 *  - Session ID regeneration on login (prevents fixation)
 *  - Idle timeout
 *  - Active session tracking in the `sessions` DB table
 *  - Flash message support
 */
class Session
{
    private static bool $started = false;

    public static function start(array $config = []): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        $name     = $config['name']     ?? 'wms_session';
        $lifetime = $config['lifetime'] ?? 7200;
        $secure   = $config['secure']   ?? true;
        $samesite = $config['samesite'] ?? 'Lax';

        session_name($name);

        session_set_cookie_params([
            'lifetime' => 0,          // expire on browser close; idle handled by us
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => $samesite,
        ]);

        // Store sessions in the DB-backed file handler or default file
        $savePath = env('STORAGE_PATH', sys_get_temp_dir()) . '/framework/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0750, true);
        }
        session_save_path($savePath);

        session_start();
        self::$started = true;

        // Idle timeout check
        if (isset($_SESSION['_last_activity'])) {
            if (time() - $_SESSION['_last_activity'] > $lifetime) {
                self::invalidate();
                return;
            }
        }
        $_SESSION['_last_activity'] = time();
    }

    // ── Read / Write ──────────────────────────────────────────────────────────

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function all(): array
    {
        return $_SESSION;
    }

    // ── Login / Logout ────────────────────────────────────────────────────────

    /**
     * Regenerate the session ID (call after successful login).
     * Preserves session data.
     */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    /**
     * Fully invalidate the session (logout).
     */
    public static function invalidate(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        self::$started = false;
    }

    // ── Flash messages ────────────────────────────────────────────────────────

    /**
     * Set a one-time flash message.
     * Type: success | warning | error | info
     */
    public static function flash(string $type, ?string $message = null): mixed
    {
        if ($message === null) {
            $messages = $_SESSION['_flash'][$type] ?? [];
            unset($_SESSION['_flash'][$type]);
            return is_array($messages) ? (array_pop($messages) ?: null) : $messages;
        }
        $_SESSION['_flash'][$type][] = $message;
        return null;
    }

    /**
     * Retrieve and clear all flash messages.
     */
    public static function getFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flash;
    }

    /**
     * Store flash for next request (used in redirect-then-read patterns).
     * Different from flash() in that it survives one full page cycle.
     */
    public static function reflash(): void
    {
        // Flash data already in _flash; it will be read and cleared on next request.
    }

    // ── Re-auth marker ────────────────────────────────────────────────────────

    /**
     * Mark that the user has re-authenticated for sensitive actions.
     */
    public static function markReauthed(): void
    {
        $_SESSION['_reauthed_at'] = time();
    }

    public static function isReauthed(int $windowSeconds = 300): bool
    {
        return isset($_SESSION['_reauthed_at'])
            && (time() - $_SESSION['_reauthed_at']) <= $windowSeconds;
    }

    // ── Auth user shorthand ───────────────────────────────────────────────────

    public static function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function tenantId(): ?int
    {
        return isset($_SESSION['tenant_id']) ? (int) $_SESSION['tenant_id'] : null;
    }

    public static function isLoggedIn(): bool
    {
        return self::userId() !== null;
    }

    public static function login(array $user): void
    {
        self::regenerate();
        $_SESSION['user_id']      = $user['id'];
        $_SESSION['tenant_id']    = $user['tenant_id'];
        $_SESSION['user_role_id'] = $user['role_id'];
        $_SESSION['user_locale']  = $user['preferred_locale'] ?? 'en';
        $_SESSION['_last_activity'] = time();
    }

    /** Clear the current identity and pending authentication challenges when switching accounts. */
    public static function clearAuthenticatedIdentity(): void
    {
        foreach ([
            'user_id', 'tenant_id', 'user_role_id', 'user_locale', '_reauthed_at',
            '2fa_pending_user_id', '2fa_next', '2fa_otp_sent',
            'staff_phone_pending_user_id', 'staff_phone_pending_tenant_id',
        ] as $key) {
            unset($_SESSION[$key]);
        }
        self::regenerate();
    }

    public static function logout(): void
    {
        self::invalidate();
    }
}
