<?php
declare(strict_types=1);

/**
 * PRIME DIPLOMATS
 * Notification read-state endpoint (POST only, CSRF protected).
 * Actions: mark_read (id), mark_all
 */

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function nf_respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    nf_respond(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$admin = $_SESSION['admin'] ?? null;
if (!(new AuthService())->isLoggedIn() || !is_array($admin) || empty($admin['id'])) {
    nf_respond(['ok' => false, 'message' => 'Your session has expired. Please sign in again.'], 401);
}

if (!Permission::check('registrations.view') && !Permission::check('payments.view')) {
    nf_respond(['ok' => false, 'message' => 'You do not have permission to do this.'], 403);
}

$token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!verify_csrf_token(is_string($token) ? $token : null)) {
    nf_respond(['ok' => false, 'message' => 'Security check failed. Reload the page and try again.'], 419);
}

$adminId = (int) $admin['id'];
$action  = (string) ($_POST['action'] ?? '');

try {
    $pdo = db();

    if ($action === 'mark_read') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            nf_respond(['ok' => false, 'message' => 'Invalid notification.'], 422);
        }
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO notification_reads (admin_id, notification_id, read_at)
             SELECT :admin_id, n.id, NOW() FROM notifications n WHERE n.id = :notification_id'
        );
        $stmt->execute([':admin_id' => $adminId, ':notification_id' => $id]);
    } elseif ($action === 'mark_all') {
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO notification_reads (admin_id, notification_id, read_at)
             SELECT :admin_id, n.id, NOW()
               FROM notifications n
               LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.admin_id = :admin_check
              WHERE nr.notification_id IS NULL'
        );
        $stmt->execute([':admin_id' => $adminId, ':admin_check' => $adminId]);
    } else {
        nf_respond(['ok' => false, 'message' => 'Unknown action.'], 422);
    }

    $count = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications n
          LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.admin_id = :admin_id
          WHERE nr.notification_id IS NULL'
    );
    $count->execute([':admin_id' => $adminId]);

    nf_respond(['ok' => true, 'unread' => (int) $count->fetchColumn()]);
} catch (Throwable $ex) {
    error_log('Notifications API: ' . $ex->getMessage());
    nf_respond(['ok' => false, 'message' => 'Could not save the change. Check that the notification_reads migration has been run.'], 500);
}
