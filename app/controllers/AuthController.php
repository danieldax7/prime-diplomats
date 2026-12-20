
<?php

/**
 * PRIME DIPLOMATS
 * Authentication Controller
 */

require_once __DIR__ . '/../middleware/AuthMiddleware.php';

class AuthController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    /**
     * Process administrator login.
     */
    public function login(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('admin/auth/login.php');
        }

        $token = $_POST['csrf_token'] ?? null;

        if (!verify_csrf_token(
            is_string($token) ? $token : null
        )) {
            $_SESSION['auth_error'] = 'Your session expired. Please try again.';
            redirect('admin/auth/login.php');
        }

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!is_string($email) || !is_string($password) ||
            $email === '' || $password === '') {
            $_SESSION['auth_error'] = 'Please enter your email and password.';
            redirect('admin/auth/login.php');
        }

        if (!$this->auth->login($email, $password)) {
            $_SESSION['auth_error'] = 'Invalid email or password.';
            redirect('admin/auth/login.php');
        }

        redirect('admin/');
    }

    /**
     * Process administrator logout.
     */
    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('admin/');
        }

        $token = $_POST['csrf_token'] ?? null;

        if (!verify_csrf_token(
            is_string($token) ? $token : null
        )) {
            http_response_code(403);
            exit('Invalid security token.');
        }

        $this->auth->logout();

        redirect('admin/auth/login.php');
    }
}
