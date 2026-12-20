
<?php

/**
 * PRIME DIPLOMATS
 * Core Helper Functions
 */

/**
 * Escape output to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}

/**
 * Redirect to another page.
 */
function redirect(string $path): never
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

/**
 * Generate secure random reference codes.
 */
function generate_code(string $prefix = 'PD'): string
{
    return $prefix . '-' . strtoupper(bin2hex(random_bytes(5)));
}

/**
 * Generate CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verify submitted CSRF token.
 */
function verify_csrf_token(?string $token): bool
{
    return isset($_SESSION['csrf_token']) &&
        is_string($token) &&
        hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get current date and time.
 */
function current_datetime(): string
{
    return date('Y-m-d H:i:s');
}
