
<?php

/**
 * PRIME DIPLOMATS
 * Central Role-Based Access Control
 */

class Permission
{
    /**
     * Permissions assigned to each administrator role.
     */
    private const ROLE_PERMISSIONS = [

        'super_admin' => ['*'],

        'finance' => [
            'dashboard.view',
            'registrations.view',
            'payments.view',
            'payments.verify',
            'reports.financial',
        ],

        'registrar' => [
            'dashboard.view',
            'registrations.view',
            'registrations.manage',
            'payments.view',
            'reports.registrations',
            'trainings.view',
        ],

        'content_manager' => [
            'dashboard.view',
            'trainings.view',
            'trainings.manage',
            'content.manage',
            'gallery.manage',
        ],
    ];

    /**
     * Check whether a role has a specific permission.
     */
    public static function allows(
        string $role,
        string $permission
    ): bool {

        $permissions = self::ROLE_PERMISSIONS[$role] ?? [];

        if (in_array('*', $permissions, true)) {
            return true;
        }

        return in_array($permission, $permissions, true);
    }

    /**
     * Check permission for the currently logged-in admin.
     */
    public static function check(string $permission): bool
    {
        $admin = $_SESSION['admin'] ?? null;

        if (!is_array($admin) || empty($admin['role'])) {
            return false;
        }

        return self::allows(
            $admin['role'],
            $permission
        );
    }

    /**
     * Block access when permission is missing.
     */
    public static function requirePermission(
        string $permission
    ): void {

        if (!self::check($permission)) {
            http_response_code(403);

            exit(
                '403 Forbidden: You do not have permission to access this page.'
            );
        }
    }
}
