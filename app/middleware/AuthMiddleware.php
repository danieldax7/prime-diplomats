
<?php

/**
 * PRIME DIPLOMATS
 * Authentication & Permission Middleware
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../core/Permission.php';

/**
 * Protect pages from unauthenticated users.
 */
function require_admin_login(): void
{
    $auth = new AuthService();

    if (!$auth->isLoggedIn()) {
        redirect('admin/auth/login.php');
    }
}

/**
 * Redirect logged-in administrators away from login.
 */
function redirect_if_authenticated(): void
{
    $auth = new AuthService();

    if ($auth->isLoggedIn()) {
        redirect('admin/');
    }
}

/**
 * Protect pages using specific permissions.
 */
function require_permission(string $permission): void
{
    require_admin_login();

    Permission::requirePermission($permission);
}
