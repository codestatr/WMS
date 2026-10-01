<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CSRF Token manager.
 *
 * Generates a per-session cryptographically random token.
 * Validates tokens on state-changing requests (POST/PUT/PATCH/DELETE).
 *
 * Token is stored in session and delivered to views via:
 *  - Hidden form field:  <input type="hidden" name="_token" value="<?= csrf_field() ?>">
 *  - Meta tag for JS:   <meta name="csrf-token" content="<?= csrf_token() ?>">
 *  - X-CSRF-Token header accepted for AJAX requests
 */
class Csrf
{
    private const SESSION_KEY = '_csrf_token';
    private const FIELD_NAME  = '_token';
    private const HEADER_NAME = 'X-Csrf-Token';

    /** Return (and generate if absent) the session CSRF token. */
    public static function token(): string
    {
        if (!Session::has(self::SESSION_KEY)) {
            Session::set(self::SESSION_KEY, bin2hex(random_bytes(32)));
        }
        return Session::get(self::SESSION_KEY);
    }

    /** Regenerate the token (call after token use to prevent replay in some scenarios). */
    public static function regenerate(): void
    {
        Session::set(self::SESSION_KEY, bin2hex(random_bytes(32)));
    }

    /**
     * Validate the token submitted with a request.
     * Accepts from POST field or X-CSRF-Token header.
     *
     * Returns true if valid.
     */
    public static function validate(Request $request): bool
    {
        $sessionToken = Session::get(self::SESSION_KEY);
        if (!$sessionToken) {
            return false;
        }

        $submitted = $request->input(self::FIELD_NAME)
            ?? $request->header(self::HEADER_NAME)
            ?? '';

        return hash_equals($sessionToken, (string) $submitted);
    }

    /** Return the HTML hidden input string (already escaped). */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}
