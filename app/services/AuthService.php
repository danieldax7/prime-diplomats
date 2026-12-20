
<?php

/**
 * PRIME DIPLOMATS
 * Authentication Service
 */

require_once __DIR__ . '/../models/Admin.php';

class AuthService
{
    private Admin $adminModel;

    public function __construct()
    {
        $this->adminModel = new Admin();
    }

    /**
     * Authenticate administrator.
     */
    public function login(string $email, string $password): bool
    {
        $admin = $this->adminModel->findByEmail($email);

        if (!$admin) {
            return false;
        }

        if ($admin['status'] !== 'active') {
            return false;
        }

        if (!password_verify($password, $admin['password_hash'])) {
            return false;
        }

        /*
         * Record successful login time.
         * A tracking failure must not prevent a valid login.
         */
        try {
            $pdo = db();

            $stmt = $pdo->prepare("
                UPDATE admins
                SET last_login_at = CURRENT_TIMESTAMP
                WHERE id = :id
                LIMIT 1
            ");

            $stmt->execute([
                ':id' => (int) $admin['id']
            ]);

        } catch (Throwable $e) {
            error_log('Last login update failed: ' . $e->getMessage());
        }

        // Prevent session fixation.
        session_regenerate_id(true);

        // Store authenticated administrator details.
        $_SESSION['admin'] = [
            'id'    => (int) $admin['id'],
            'name'  => $admin['name'],
            'email' => $admin['email'],
            'role'  => $admin['role']
        ];

        return true;
    }

    /**
     * Check whether an administrator is logged in.
     */
    public function isLoggedIn(): bool
    {
        return isset($_SESSION['admin']['id']);
    }

    /**
     * Log out administrator.
     */
    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => 'Lax'
                ]
            );
        }

        session_destroy();
    }
}
