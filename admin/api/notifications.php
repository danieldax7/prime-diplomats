
<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function notification_response(
    bool $ok,
    string $message,
    int $unread = 0,
    int $status = 200
): never {
    http_response_code($status);

    echo json_encode([
        'ok' => $ok,
        'message' => $message,
        'unread' => $unread
    ]);

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    notification_response(false, 'Method not allowed.', 0, 405);
}

try {
    $auth = new AuthService();

    if (!$auth->isLoggedIn() || empty($_SESSION['admin']['id'])) {
        notification_response(false, 'Authentication required.', 0, 401);
    }

    $adminId = (int) $_SESSION['admin']['id'];

    if (
        !Permission::check('registrations.view') &&
        !Permission::check('payments.view')
    ) {
        notification_response(false, 'Permission denied.', 0, 403);
    }

    $csrfToken = $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '';

    if (
        !is_string($csrfToken) ||
        $csrfToken === '' ||
        !verify_csrf_token($csrfToken)
    ) {
        notification_response(false, 'Invalid security token.', 0, 419);
    }

    $pdo = db();

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'mark_read') {
        // JavaScript sends the notification ID using "id".
        $notificationId = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$notificationId || $notificationId < 1) {
            notification_response(false, 'Invalid notification ID.', 0, 422);
        }

        $check = $pdo->prepare("
            SELECT id
            FROM notifications
            WHERE id = :id
            LIMIT 1
        ");

        $check->execute(['id' => $notificationId]);

        if (!$check->fetchColumn()) {
            notification_response(false, 'Notification not found.', 0, 404);
        }

        $stmt = $pdo->prepare("
            INSERT IGNORE INTO notification_reads
                (admin_id, notification_id, read_at)
            VALUES
                (:admin_id, :notification_id, CURRENT_TIMESTAMP)
        ");

        $stmt->execute([
            'admin_id' => $adminId,
            'notification_id' => $notificationId
        ]);

    } elseif ($action === 'mark_all') {

        $stmt = $pdo->prepare("
            INSERT IGNORE INTO notification_reads
                (admin_id, notification_id, read_at)
            SELECT
                :admin_id,
                n.id,
                CURRENT_TIMESTAMP
            FROM notifications n
        ");

        $stmt->execute(['admin_id' => $adminId]);

    } else {
        notification_response(false, 'Invalid notification action.', 0, 422);
    }

    $count = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications n
        LEFT JOIN notification_reads nr
            ON nr.notification_id = n.id
            AND nr.admin_id = :admin_id
        WHERE nr.notification_id IS NULL
    ");

    $count->execute(['admin_id' => $adminId]);

    notification_response(
        true,
        'Notification updated successfully.',
        (int) $count->fetchColumn()
    );

} catch (Throwable $e) {
    error_log('Notification API error: ' . $e->getMessage());

    notification_response(
        false,
        'Unable to update notification.',
        0,
        500
    );
}
