
<?php

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../app/controllers/AuthController.php';

redirect_if_authenticated();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $controller = new AuthController();
    $controller->login();
}

$error = $_SESSION['auth_error'] ?? '';
unset($_SESSION['auth_error']);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | PRIME DIPLOMATS</title>
</head>
<body>

    <main>
        <h1>PRIME DIPLOMATS</h1>
        <h2>Administrator Login</h2>

        <p>Sign in to access your administration portal.</p>

        <?php if ($error): ?>
            <p style="color:red;">
                <?= e($error) ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <label for="email">Email Address</label><br>
            <input
                type="email"
                id="email"
                name="email"
                autocomplete="username"
                required
            ><br><br>

            <label for="password">Password</label><br>
            <input
                type="password"
                id="password"
                name="password"
                autocomplete="current-password"
                required
            ><br><br>

            <button type="submit">Sign In</button>

        </form>

    </main>

</body>
</html>
