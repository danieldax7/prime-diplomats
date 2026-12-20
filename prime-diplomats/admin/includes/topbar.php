<?php
$tbSession = $_SESSION['admin'] ?? [];
$tbAdminId = (int) ($tbSession['id'] ?? 0);

$tbScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$tbPos    = strrpos($tbScript, '/admin/');
$tbBase   = $tbPos === false ? '/admin' : substr($tbScript, 0, $tbPos) . '/admin';
$tbPath   = $tbPos === false ? '' : substr($tbScript, $tbPos + strlen('/admin/'));
$tbTitle  = $tbPath === 'index.php' || $tbPath === ''
    ? 'Dashboard'
    : (strpos($tbPath, '/') !== false ? ucfirst(strtok($tbPath, '/')) : 'Admin');

/* ---- Profile: session first, then the admins table (never password_hash) ---- */
$tbProfile = [
    'name'       => trim((string) ($tbSession['name'] ?? '')),
    'email'      => (string) ($tbSession['email'] ?? ''),
    'role'       => (string) ($tbSession['role'] ?? ''),
    'status'     => (string) ($tbSession['status'] ?? ''),
    'last_login' => null,
];
if ($tbAdminId > 0 && function_exists('db')) {
    try {
        $stmt = db()->prepare('SELECT full_name, email, role, status, last_login_at FROM admins WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $tbAdminId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $ex) {
        // last_login_at may not exist in this schema: retry without it.
        try {
            $stmt = db()->prepare('SELECT full_name, email, role, status FROM admins WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $tbAdminId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $ex2) {
            error_log('Topbar profile: ' . $ex2->getMessage());
            $row = false;
        }
    }
    if (!empty($row)) {
        $tbProfile['name']       = trim((string) $row['full_name']) ?: $tbProfile['name'];
        $tbProfile['email']      = (string) $row['email'];
        $tbProfile['role']       = (string) $row['role'];
        $tbProfile['status']     = (string) $row['status'];
        $tbProfile['last_login'] = $row['last_login_at'] ?? null;
    }
}
$tbName = $tbProfile['name'] !== '' ? $tbProfile['name'] : 'Administrator';
$tbRoleLabels = ['super_admin' => 'Super Admin', 'finance' => 'Finance', 'registrar' => 'Registrar', 'content_manager' => 'Content Manager'];
$tbRole = $tbRoleLabels[$tbProfile['role']] ?? ucwords(str_replace('_', ' ', $tbProfile['role']));
$tbStatus = $tbProfile['status'] !== '' ? ucfirst($tbProfile['status']) : 'Active';
$tbWords = preg_split('/\s+/', $tbName, -1, PREG_SPLIT_NO_EMPTY) ?: ['A'];
$tbFirst = static fn (string $w): string => preg_match('/^./u', $w, $m) ? $m[0] : '';
$tbInitials = mb_strtoupper($tbFirst($tbWords[0]) . (count($tbWords) > 1 ? $tbFirst(end($tbWords)) : ''));
$tbLastLogin = 'Not recorded';
if (!empty($tbProfile['last_login']) && strtotime((string) $tbProfile['last_login'])) {
    $tbLastLogin = date('M j, Y, H:i', strtotime((string) $tbProfile['last_login'])) . ' EAT';
}

/* ---- Notifications ---- */
$nfAllowed = Permission::check('registrations.view') || Permission::check('payments.view');
$nfItems = [];
$nfUnread = 0;
$nfTracked = false;
$nfFailed = false;
if ($nfAllowed && $tbAdminId > 0 && function_exists('db')) {
    $nfCols = 'n.id, n.registration_id, n.channel, n.notification_type, n.recipient, n.message, n.status, n.sent_at, r.registration_code';
    try {
        $pdo = db();
        try {
            $c = $pdo->prepare(
                'SELECT COUNT(*) FROM notifications n
                  LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.admin_id = :a
                  WHERE nr.notification_id IS NULL'
            );
            $c->execute([':a' => $tbAdminId]);
            $nfUnread = (int) $c->fetchColumn();

            $l = $pdo->prepare(
                "SELECT $nfCols, (nr.notification_id IS NOT NULL) AS is_read
                   FROM notifications n
                   LEFT JOIN registrations r ON r.id = n.registration_id
                   LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.admin_id = :a
                  ORDER BY n.id DESC LIMIT 8"
            );
            $l->execute([':a' => $tbAdminId]);
            $nfItems = $l->fetchAll(PDO::FETCH_ASSOC);
            $nfTracked = true;
        } catch (Throwable $ex) {
            // notification_reads is missing: list notifications without pretending to track reads.
            error_log('Topbar notifications (read state unavailable): ' . $ex->getMessage());
            $nfUnread = 0;
            $nfItems = $pdo->query(
                "SELECT $nfCols, 1 AS is_read FROM notifications n
                   LEFT JOIN registrations r ON r.id = n.registration_id
                  ORDER BY n.id DESC LIMIT 8"
            )->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $ex) {
        error_log('Topbar notifications: ' . $ex->getMessage());
        $nfFailed = true;
    }
}
$nfBadge = $nfUnread > 99 ? '99+' : (string) $nfUnread;
?>
<header class="admin-topbar">
    <button type="button" class="icon-button" id="sidebar-toggle" aria-label="Toggle navigation" aria-controls="admin-sidebar" aria-expanded="true">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>

    <h1 class="topbar-title"><?= e($tbTitle) ?></h1>

    <div class="topbar-spacer"></div>

    <?php if ($nfAllowed): ?>
    <div class="nf" id="nf" data-endpoint="<?= e($tbBase . '/api/notifications.php') ?>" data-csrf="<?= e(csrf_token()) ?>" data-tracked="<?= $nfTracked ? '1' : '0' ?>">
        <button type="button" class="icon-button nf-bell" id="nf-toggle" aria-haspopup="true" aria-expanded="false" aria-controls="nf-panel" aria-label="Notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10a6 6 0 0 1 12 0c0 5 2 6.5 2 6.5H4S6 15 6 10zM10 20a2.2 2.2 0 0 0 4 0"/></svg>
            <span class="nf-badge<?= $nfUnread > 0 ? ' is-pulsing' : '' ?>" id="nf-badge"<?= $nfUnread > 0 ? '' : ' hidden' ?>><?= e($nfBadge) ?></span>
        </button>

        <div class="pd-menu nf-panel" id="nf-panel" role="region" aria-label="Notifications">
            <div class="nf-head">
                <strong>Notifications</strong>
                <?php if ($nfTracked): ?>
                <button type="button" class="nf-link" id="nf-read-all"<?= $nfUnread > 0 ? '' : ' hidden' ?>>Mark all as read</button>
                <?php endif; ?>
            </div>

            <?php if ($nfFailed): ?>
                <p class="nf-empty">Notifications could not be loaded. Please try again later.</p>
            <?php elseif (!$nfItems): ?>
                <p class="nf-empty">No notifications yet. Messages sent to participants will appear here.</p>
            <?php else: ?>
            <ul class="nf-list" id="nf-list">
                <?php foreach ($nfItems as $n):
                    $unread = $nfTracked && empty($n['is_read']);
                    $type = ucwords(str_replace('_', ' ', (string) $n['notification_type']));
                    $when = strtotime((string) $n['sent_at']) ? date('M j, H:i', strtotime((string) $n['sent_at'])) : '—';
                    $preview = mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $n['message'])), 0, 96, '…');
                    $status = (string) $n['status'];
                    $statusTone = in_array(strtolower($status), ['sent', 'delivered'], true) ? 'ok' : (in_array(strtolower($status), ['failed', 'error'], true) ? 'bad' : 'wait');
                ?>
                <li class="nf-item<?= $unread ? ' is-unread' : '' ?>" data-id="<?= (int) $n['id'] ?>">
                    <div class="nf-item-top">
                        <strong><?= e($type !== '' ? $type : 'Notification') ?></strong>
                        <span class="nf-status nf-status--<?= e($statusTone) ?>"><?= e(ucfirst($status)) ?></span>
                    </div>
                    <p class="nf-msg"><?= e($preview) ?></p>
                    <div class="nf-meta">
                        <span><?= e(ucfirst((string) $n['channel'])) ?> · <?= e((string) $n['recipient']) ?></span>
                        <span><?= e($when) ?></span>
                    </div>
                    <div class="nf-actions">
                        <?php if (!empty($n['registration_id']) && Permission::check('registrations.view')): ?>
                            <a class="nf-link" href="<?= e($tbBase . '/registrations/view.php?id=' . (int) $n['registration_id']) ?>"><?= e((string) ($n['registration_code'] ?: 'View registration')) ?></a>
                        <?php endif; ?>
                        <?php if ($unread): ?>
                            <button type="button" class="nf-link" data-nf-read="<?= (int) $n['id'] ?>">Mark as read</button>
                        <?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (!$nfTracked && !$nfFailed && $nfItems): ?>
                <p class="nf-note">Read tracking is not set up yet. Run the notification_reads migration to enable unread counts.</p>
            <?php endif; ?>
            <p class="nf-status-line" id="nf-status" role="status" aria-live="polite"></p>
        </div>
    </div>
    <?php endif; ?>

    <div class="pf" id="pf">
        <button type="button" class="pf-toggle" id="pf-toggle" aria-haspopup="true" aria-expanded="false" aria-controls="pf-panel">
            <span class="pf-avatar"><?= e($tbInitials) ?></span>
            <span class="pf-name"><?= e($tbName) ?></span>
            <svg class="pf-caret" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </button>
        <div class="pd-menu pf-panel" id="pf-panel">
            <div class="pf-head">
                <span class="pf-avatar pf-avatar--lg"><?= e($tbInitials) ?></span>
                <div>
                    <strong><?= e($tbName) ?></strong>
                    <?php if ($tbProfile['email'] !== ''): ?><span><?= e($tbProfile['email']) ?></span><?php endif; ?>
                </div>
            </div>
            <dl class="pf-details">
                <div><dt>Role</dt><dd><?= e($tbRole !== '' ? $tbRole : '—') ?></dd></div>
                <div><dt>Status</dt><dd><span class="pf-status<?= strtolower($tbStatus) === 'active' ? '' : ' is-off' ?>"><?= e($tbStatus) ?></span></dd></div>
                <div><dt>Last login</dt><dd><?= e($tbLastLogin) ?></dd></div>
            </dl>
            <a class="pf-logout" href="<?= e($tbBase . '/auth/logout.php') ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/></svg>
                Logout
            </a>
        </div>
    </div>
</header>
