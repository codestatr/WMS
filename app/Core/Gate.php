<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Gate — RBAC permission checker.
 *
 * Permissions are cached per request after the first DB load.
 *
 * Usage:
 *   Gate::allows('customers.create')          // bool
 *   Gate::authorize('customers.create')       // throws if denied
 *   Gate::check($user, 'invoices.void')       // explicit user check
 */
class Gate
{
    private static ?Gate $instance = null;

    private Database        $db;
    private array           $permissionCache = [];  // keyed by role_id
    private ?array          $currentUser     = null;

    public function __construct(Database $db)
    {
        $this->db = $db;
        self::$instance = $this;
    }

    public static function getInstance(): static
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Gate not initialised.');
        }
        return self::$instance;
    }

    // ── Initialise for a request ──────────────────────────────────────────────

    public function setUser(?array $user): void
    {
        $this->currentUser = $user;
    }

    // ── Checks ────────────────────────────────────────────────────────────────

    /**
     * Check if the current user has a permission.
     * Platform owners and super admins implicitly have all permissions.
     */
    public function allows(string $permission): bool
    {
        if ($this->currentUser === null) {
            return false;
        }

        $roleSlug = $this->currentUser['role_slug'] ?? '';

        // Super roles have all permissions
        $superRoles = (array) (config('auth.super_roles') ?? ['platform_owner', 'super_admin']);
        if (in_array($roleSlug, $superRoles, true)) {
            return true;
        }

        return in_array($permission, $this->loadPermissions((int) $this->currentUser['role_id']), true);
    }

    public function denies(string $permission): bool
    {
        return !$this->allows($permission);
    }

    /**
     * Authorize or throw an AuthorizationException.
     */
    public function authorize(string $permission): void
    {
        if (!$this->allows($permission)) {
            throw new \App\Core\Exceptions\AuthorizationException(
                "Unauthorized. Required permission: [{$permission}]."
            );
        }
    }

    /**
     * Check against an explicit user row (for ad-hoc checks).
     */
    public function check(array $user, string $permission): bool
    {
        $roleSlug   = $user['role_slug'] ?? '';
        $superRoles = (array) (config('auth.super_roles') ?? ['platform_owner', 'super_admin']);

        if (in_array($roleSlug, $superRoles, true)) {
            return true;
        }

        return in_array($permission, $this->loadPermissions((int) $user['role_id']), true);
    }

    // ── Role helpers ──────────────────────────────────────────────────────────

    public function hasRole(string $slug): bool
    {
        return ($this->currentUser['role_slug'] ?? '') === $slug;
    }

    public function hasAnyRole(array $slugs): bool
    {
        return in_array($this->currentUser['role_slug'] ?? '', $slugs, true);
    }

    // ── Permission loading ────────────────────────────────────────────────────

    /** @return string[] */
    private function loadPermissions(int $roleId): array
    {
        if (isset($this->permissionCache[$roleId])) {
            return $this->permissionCache[$roleId];
        }

        $rows = $this->db->select(
            "SELECT p.slug FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?",
            [$roleId]
        );

        $this->permissionCache[$roleId] = array_column($rows, 'slug');
        return $this->permissionCache[$roleId];
    }
}
