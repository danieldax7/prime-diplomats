<?php

$tbSession = $_SESSION['admin'] ?? [];
$tbAdminId = (int) ($tbSession['id'] ?? 0);

$tbScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$tbPos    = strrpos($tbScript, '/admin/');
$tbBase   = $tbPos === false ? '/admin' : substr($tbScript, 0, $tbPos) . '/admin';
$tbPath   = $tbPos === false ? '' : substr($tbScript, $tbPos + strlen('/admin/'));

$tbTitle = $tbPath === 'index.php' || $tbPath === ''
    ? 'Dashboard'
    : (strpos($tbPath, '/') !== false
        ? ucfirst(strtok($tbPath, '/'))
        : 'Admin');

/* ---- Admin profile ---- */
$tbProfile = [
    'name'            => trim((string) ($tbSession['name'] ?? '')),
    'email'           => (string) ($tbSession['email'] ?? ''),
    'role'            => (string) ($tbSession['role'] ?? ''),
    'status'          => (string) ($tbSession['status'] ?? ''),
    'last_login'      => null,
    'phone'           => '',
    'profile_picture' => '',
];

if ($tbAdminId > 0 && function_exists('db')) {
    try {
        $stmt = db()->prepare(
            'SELECT full_name, email, phone, profile_picture, role, status, last_login_at
             FROM admins
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $tbAdminId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

    } catch (Throwable $ex) {
        try {
            $stmt = db()->prepare(
                'SELECT full_name, email, phone, profile_picture, role, status
                 FROM admins
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $tbAdminId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (Throwable $ex2) {
            error_log('Topbar profile: ' . $ex2->getMessage());
            $row = false;
        }
    }

    if (!empty($row)) {
        $tbProfile['name'] = trim((string) $row['full_name']) ?: $tbProfile['name'];
        $tbProfile['email'] = (string) $row['email'];
        $tbProfile['role'] = (string) $row['role'];
        $tbProfile['status'] = (string) $row['status'];
        $tbProfile['last_login'] = $row['last_login_at'] ?? null;
        $tbProfile['phone'] = (string) ($row['phone'] ?? '');
        $tbProfile['profile_picture'] = (string) ($row['profile_picture'] ?? '');
    }
}

$tbName = $tbProfile['name'] !== '' ? $tbProfile['name'] : 'Administrator';

$tbRoleLabels = [
    'super_admin'    => 'Super Admin',
    'finance'        => 'Finance',
    'registrar'      => 'Registrar',
    'content_manager'=> 'Content Manager',
];

$tbRole = $tbRoleLabels[$tbProfile['role']]
    ?? ucwords(str_replace('_', ' ', $tbProfile['role']));

$tbStatus = $tbProfile['status'] !== ''
    ? ucfirst($tbProfile['status'])
    : 'Active';

$tbWords = preg_split('/\s+/', $tbName, -1, PREG_SPLIT_NO_EMPTY) ?: ['A'];

$tbFirst = static fn (string $w): string =>
    preg_match('/^./u', $w, $m) ? $m[0] : '';

$tbInitials = mb_strtoupper(
    $tbFirst($tbWords[0]) .
    (count($tbWords) > 1 ? $tbFirst(end($tbWords)) : '')
);

$tbAvatarUrl = '';

if ($tbProfile['profile_picture'] !== '') {
    $tbAvatarUrl = rtrim(BASE_URL, '/') . '/' . ltrim($tbProfile['profile_picture'], '/');
}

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

    $nfCols = 'n.id, n.registration_id, n.channel, n.notification_type,
               n.recipient, n.message, n.status, n.sent_at,
               r.registration_code';

    try {
        $pdo = db();

        try {
            $c = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM notifications n
                 LEFT JOIN notification_reads nr
                    ON nr.notification_id = n.id
                    AND nr.admin_id = :a
                 WHERE nr.notification_id IS NULL'
            );

            $c->execute([':a' => $tbAdminId]);
            $nfUnread = (int) $c->fetchColumn();

            $l = $pdo->prepare(
                "SELECT $nfCols, (nr.notification_id IS NOT NULL) AS is_read
                 FROM notifications n
                 LEFT JOIN registrations r ON r.id = n.registration_id
                 LEFT JOIN notification_reads nr
                    ON nr.notification_id = n.id
                    AND nr.admin_id = :a
                 WHERE nr.notification_id IS NULL
                 ORDER BY n.id DESC
                 LIMIT 8"
            );

            $l->execute([':a' => $tbAdminId]);
            $nfItems = $l->fetchAll(PDO::FETCH_ASSOC);
            $nfTracked = true;

        } catch (Throwable $ex) {
            error_log('Topbar notifications (read state unavailable): ' . $ex->getMessage());

            $nfUnread = 0;

            $nfItems = $pdo->query(
                "SELECT $nfCols, 1 AS is_read
                 FROM notifications n
                 LEFT JOIN registrations r ON r.id = n.registration_id
                 ORDER BY n.id DESC
                 LIMIT 8"
            )->fetchAll(PDO::FETCH_ASSOC);
        }

    } catch (Throwable $ex) {
        error_log('Topbar notifications: ' . $ex->getMessage());
        $nfFailed = true;
    }
}

$nfBadge = $nfUnread > 99 ? '99+' : (string) $nfUnread;
?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — ADMIN TOPBAR
   Premium corporate interface — topbar + notifications + profile dropdown
   ========================================================================== */

.admin-topbar {
    --tb-surface:         #FFFFFF;
    --tb-surface-tint:    #F5F9FF;
    --tb-border:          #E3EAF4;
    --tb-border-strong:   #C9DBF3;
    --tb-border-hairline: #EEF2F8;

    --tb-heading:         #142B52;
    --tb-text:            #44546B;
    --tb-muted:           #7C8CA4;
    --tb-faint:           #A0AEC0;

    --tb-blue:            #1769C2;
    --tb-blue-deep:       #123B73;
    --tb-blue-soft:       #EAF2FF;

    --tb-green:           #159B72;
    --tb-green-soft:      #E6F7F0;
    --tb-green-deep:      #0F7A59;

    --tb-orange:          #EF941D;
    --tb-orange-soft:     #FFF3DF;
    --tb-orange-deep:     #B4690A;

    --tb-red:             #E94B61;
    --tb-red-soft:        #FFF0F2;
    --tb-red-deep:        #C62F46;

    --tb-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --tb-shadow-2:
        0 4px 12px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .12);
    --tb-radius-sm:       9px;
    --tb-radius:          12px;

    --tb-ease:            cubic-bezier(.2, .7, .2, 1);
    --tb-ease-out:        cubic-bezier(.22, 1, .36, 1);

    position: sticky;
    top: 0;
    z-index: 20;
    height: var(--topbar-height, 58px);
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 0 22px 0 14px;
    background: var(--tb-surface);
    border-bottom: 1px solid var(--tb-border);
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
}

.admin-topbar *,
.admin-topbar *::before,
.admin-topbar *::after {
    box-sizing: border-box;
}

.admin-topbar i {
    font-size: inherit;
    line-height: 1;
}


/* ---------- Sidebar toggle & generic icon button ---------- */

.admin-topbar .icon-button {
    position: relative;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 10px;
    background: transparent;
    color: var(--tb-heading);
    cursor: pointer;
    transition:
        background-color 260ms var(--tb-ease-out),
        border-color 260ms var(--tb-ease-out),
        color 260ms var(--tb-ease-out),
        transform 260ms var(--tb-ease-out);
}

.admin-topbar .icon-button:hover {
    background: var(--tb-blue-soft);
    border-color: var(--tb-border-strong);
    color: var(--tb-blue);
}

.admin-topbar .icon-button:active {
    transform: scale(0.96);
}

.admin-topbar .icon-button:focus-visible {
    outline: 2px solid var(--tb-blue);
    outline-offset: 2px;
}

.admin-topbar .icon-button svg {
    width: 20px;
    height: 20px;
    stroke-width: 2.2;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
}


/* ---------- Topbar title ---------- */

.admin-topbar .topbar-title {
    margin: 0;
    color: var(--tb-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.admin-topbar .topbar-spacer {
    flex: 1;
}


/* ==========================================================================
   NOTIFICATIONS
   ========================================================================== */

.admin-topbar .nf {
    position: relative;
    display: flex;
    align-items: center;
}

.admin-topbar .nf-bell .nf-badge {
    position: absolute;
    top: 2px;
    right: 2px;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--tb-red);
    color: #FFFFFF;
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
    box-shadow: 0 0 0 2px var(--tb-surface);
    pointer-events: none;
}

.admin-topbar .nf-badge[hidden] {
    display: none;
}

.admin-topbar .nf-badge.is-pulsing {
    animation: nfBadgePulse 2.2s var(--tb-ease) infinite;
}

@keyframes nfBadgePulse {
    0%, 100% { box-shadow: 0 0 0 2px var(--tb-surface), 0 0 0 0 rgba(233, 75, 97, .5); }
    50%      { box-shadow: 0 0 0 2px var(--tb-surface), 0 0 0 6px rgba(233, 75, 97, 0); }
}

.admin-topbar .nf-panel {
    position: absolute;
    top: calc(100% + 10px);
    right: 0;
    width: 380px;
    max-width: calc(100vw - 24px);
    max-height: 560px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    border: 1px solid var(--tb-border);
    border-radius: var(--tb-radius);
    background: var(--tb-surface);
    box-shadow: var(--tb-shadow-2);
    opacity: 0;
    visibility: hidden;
    transform: translateY(-6px) scale(0.98);
    transition:
        opacity 220ms var(--tb-ease-out),
        transform 240ms var(--tb-ease-out),
        visibility 220ms var(--tb-ease-out);
    z-index: 40;
}

.admin-topbar .nf-panel.is-open {
    opacity: 1;
    visibility: visible;
    transform: translateY(0) scale(1);
}

/* fallback kama JS yako ya awali inatumia display: block */
.admin-topbar .nf-panel[data-open="true"] {
    opacity: 1;
    visibility: visible;
    transform: translateY(0) scale(1);
}

.admin-topbar .nf-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 18px;
    border-bottom: 1px solid var(--tb-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.admin-topbar .nf-head strong {
    color: var(--tb-heading);
    font: 700 14px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.1px;
}

.admin-topbar .nf-head-actions {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.admin-topbar .nf-link {
    background: transparent;
    border: 0;
    padding: 4px 8px;
    border-radius: 6px;
    color: var(--tb-blue);
    font: 700 11px/1.4 'Inter', system-ui, sans-serif;
    cursor: pointer;
    text-decoration: none;
    transition: background-color 200ms var(--tb-ease-out), color 200ms var(--tb-ease-out);
}

.admin-topbar .nf-link:hover {
    background: var(--tb-blue-soft);
    color: var(--tb-blue-deep);
    text-decoration: none;
}

.admin-topbar .nf-close {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    color: var(--tb-muted);
    font-size: 18px;
    line-height: 1;
    cursor: pointer;
    transition:
        background-color 220ms var(--tb-ease-out),
        color 220ms var(--tb-ease-out),
        transform 260ms var(--tb-ease-out);
}

.admin-topbar .nf-close:hover {
    background: var(--tb-red-soft);
    color: var(--tb-red-deep);
    transform: rotate(90deg);
}

.admin-topbar .nf-empty {
    margin: 0;
    padding: 36px 22px;
    color: var(--tb-muted);
    font: 500 12.5px/1.65 'Inter', system-ui, sans-serif;
    text-align: center;
}

.admin-topbar .nf-list {
    list-style: none;
    margin: 0;
    padding: 6px 0;
    overflow-y: auto;
    max-height: 460px;
}

.admin-topbar .nf-list::-webkit-scrollbar {
    width: 8px;
}

.admin-topbar .nf-list::-webkit-scrollbar-track {
    background: transparent;
}

.admin-topbar .nf-list::-webkit-scrollbar-thumb {
    background: var(--tb-border);
    border-radius: 4px;
}

.admin-topbar .nf-list::-webkit-scrollbar-thumb:hover {
    background: var(--tb-border-strong);
}

.admin-topbar .nf-item {
    position: relative;
    padding: 14px 18px;
    border-bottom: 1px solid var(--tb-border-hairline);
    transition: background-color 200ms var(--tb-ease-out);
}

.admin-topbar .nf-item:last-child {
    border-bottom: 0;
}

.admin-topbar .nf-item:hover {
    background: var(--tb-surface-tint);
}

.admin-topbar .nf-item.is-unread {
    background: rgba(23, 105, 194, 0.035);
}

.admin-topbar .nf-item.is-unread::before {
    content: "";
    position: absolute;
    left: 0;
    top: 14px;
    bottom: 14px;
    width: 3px;
    border-radius: 0 3px 3px 0;
    background: var(--tb-blue);
}

.admin-topbar .nf-item-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 6px;
}

.admin-topbar .nf-item-top strong {
    color: var(--tb-heading);
    font: 700 12.5px/1.35 'Inter', system-ui, sans-serif;
}

.admin-topbar .nf-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 8px;
    border-radius: 20px;
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.admin-topbar .nf-status::before {
    content: "";
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.admin-topbar .nf-status--ok {
    background: var(--tb-green-soft);
    color: var(--tb-green-deep);
}

.admin-topbar .nf-status--bad {
    background: var(--tb-red-soft);
    color: var(--tb-red-deep);
}

.admin-topbar .nf-status--wait {
    background: var(--tb-orange-soft);
    color: var(--tb-orange-deep);
}

.admin-topbar .nf-msg {
    margin: 0 0 8px;
    color: var(--tb-text);
    font: 500 12px/1.55 'Inter', system-ui, sans-serif;
}

.admin-topbar .nf-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    color: var(--tb-muted);
    font: 500 10.5px/1.4 'Manrope', 'Inter', sans-serif;
}

.admin-topbar .nf-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
}

.admin-topbar .nf-actions .nf-link {
    padding: 4px 10px;
    border: 1px solid var(--tb-border);
    border-radius: 7px;
    background: var(--tb-surface);
    font-size: 10.5px;
}

.admin-topbar .nf-actions .nf-link:hover {
    background: var(--tb-blue-soft);
    border-color: var(--tb-border-strong);
    color: var(--tb-blue-deep);
}

.admin-topbar .nf-note {
    margin: 0;
    padding: 12px 18px;
    border-top: 1px solid var(--tb-border-hairline);
    background: var(--tb-surface-tint);
    color: var(--tb-muted);
    font: 500 10.5px/1.5 'Inter', system-ui, sans-serif;
}

.admin-topbar .nf-status-line {
    margin: 0;
    padding: 8px 18px;
    border-top: 1px solid var(--tb-border-hairline);
    color: var(--tb-muted);
    font: 500 10.5px/1.4 'Inter', system-ui, sans-serif;
    min-height: 0;
}

.admin-topbar .nf-status-line:empty {
    display: none;
}


/* ==========================================================================
   PROFILE DROPDOWN
   ========================================================================== */

.admin-topbar .pf {
    position: relative;
}

.admin-topbar .pf-toggle {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 38px;
    padding: 4px 10px 4px 4px;
    border: 1px solid transparent;
    border-radius: 24px;
    background: transparent;
    color: var(--tb-heading);
    cursor: pointer;
    transition:
        background-color 240ms var(--tb-ease-out),
        border-color 240ms var(--tb-ease-out),
        box-shadow 240ms var(--tb-ease-out);
}

.admin-topbar .pf-toggle:hover {
    background: var(--tb-blue-soft);
    border-color: var(--tb-border-strong);
}

.admin-topbar .pf-toggle:focus-visible {
    outline: 2px solid var(--tb-blue);
    outline-offset: 2px;
}

.admin-topbar .pf-avatar {
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: linear-gradient(135deg, #2A74E0 0%, #1769C2 100%);
    color: #FFFFFF;
    font: 800 12px/1 'Inter', system-ui, sans-serif;
    overflow: hidden;
}

.admin-topbar .pf-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.admin-topbar .pf-avatar--lg {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    font-size: 15px;
}

.admin-topbar .pf-name {
    color: var(--tb-heading);
    font: 700 12.5px/1 'Inter', system-ui, sans-serif;
    max-width: 160px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-topbar .pf-caret {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: var(--tb-muted);
    transition: transform 240ms var(--tb-ease-out);
}

.admin-topbar .pf-toggle[aria-expanded="true"] .pf-caret {
    transform: rotate(180deg);
}

.admin-topbar .pf-panel {
    position: absolute;
    top: calc(100% + 12px);
    right: 0;
    width: 340px;
    max-width: calc(100vw - 24px);
    border: 1px solid var(--tb-border);
    border-radius: 16px;
    background: var(--tb-surface);
    box-shadow:
        0 4px 12px rgba(20, 43, 82, .08),
        0 24px 56px rgba(20, 43, 82, .14);
    overflow: hidden;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-8px) scale(0.97);
    transform-origin: top right;
    transition:
        opacity 240ms var(--tb-ease-out),
        transform 300ms cubic-bezier(.22, 1, .36, 1),
        visibility 240ms var(--tb-ease-out);
    z-index: 40;
}

.admin-topbar .pf-panel.is-open,
.admin-topbar .pf-panel[data-open="true"] {
    opacity: 1;
    visibility: visible;
    transform: translateY(0) scale(1);
}

/* ---------- Identity strip ---------- */

.admin-topbar .pf-head {
    position: relative;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px 14px;
    border-bottom: 1px solid var(--tb-border-hairline);
    background:
        radial-gradient(120% 120% at 100% 0%, rgba(23, 105, 194, 0.10) 0%, transparent 60%),
        linear-gradient(180deg, #FCFDFF, #FFFFFF);
    overflow: hidden;
}

.admin-topbar .pf-head::after {
    content: "";
    position: absolute;
    top: -40px;
    right: -40px;
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(23, 105, 194, 0.08), transparent 70%);
    pointer-events: none;
}

.admin-topbar .pf-head > * {
    position: relative;
    z-index: 1;
}

.admin-topbar .pf-avatar--lg {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    font-size: 14px;
    border-radius: 50%;
    box-shadow:
        0 0 0 3px #FFFFFF,
        0 0 0 4px var(--tb-border-strong),
        0 6px 16px rgba(23, 105, 194, .18);
    background: linear-gradient(135deg, #2A74E0 0%, #1769C2 60%, #123B73 100%);
}

.admin-topbar .pf-identity {
    min-width: 0;
    flex: 1;
}

.admin-topbar .pf-identity strong {
    display: block;
    color: var(--tb-heading);
    font: 700 13.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-topbar .pf-identity span {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: 3px;
    color: var(--tb-muted);
    font: 500 11.5px/1.4 'Inter', system-ui, sans-serif;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-topbar .pf-identity span::before {
    content: "\eb53"; /* bx-envelope */
    font-family: 'boxicons' !important;
    font-size: 13px;
    color: var(--tb-faint);
    flex-shrink: 0;
}

/* ---------- Menu links ---------- */

.admin-topbar .pf-menu {
    display: grid;
    padding: 4px 8px;
}

.admin-topbar .pf-menu-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 7px 10px;
    border-radius: 8px;
    color: var(--tb-text);
    font: 600 12px/1.4 'Inter', system-ui, sans-serif;
    text-decoration: none;
    transition:
        background-color 220ms var(--tb-ease-out),
        color 220ms var(--tb-ease-out),
        transform 220ms var(--tb-ease-out);
}

.admin-topbar .pf-menu-link i:first-child {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
    border-radius: 6px;
    background: var(--tb-blue-soft);
    color: var(--tb-blue);
    font-size: 14px;
    transition:
        background-color 220ms var(--tb-ease-out),
        color 220ms var(--tb-ease-out),
        transform 220ms var(--tb-ease-out);
}

.admin-topbar .pf-menu-link:hover {
    background: var(--tb-blue-soft);
    color: var(--tb-blue-deep);
    text-decoration: none;
}

.admin-topbar .pf-menu-link:hover i:first-child {
    background: var(--tb-blue);
    color: #FFFFFF;
    transform: scale(1.05);
}

.admin-topbar .pf-menu-arrow {
    margin-left: auto;
    font-size: 15px;
    color: var(--tb-faint);
    transition: transform 220ms var(--tb-ease-out), color 220ms var(--tb-ease-out);
}

.admin-topbar .pf-menu-link:hover .pf-menu-arrow {
    color: var(--tb-blue);
    transform: translateX(3px);
}

/* ---------- Details block ---------- */

.admin-topbar .pf-details {
    display: grid;
    gap: 0;
    margin: 8px 10px;
    padding: 0;
    border: 1px solid var(--tb-border-hairline);
    border-radius: 10px;
    background: var(--tb-surface-tint);
    overflow: hidden;
}

.admin-topbar .pf-details > div {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--tb-border-hairline);
}

.admin-topbar .pf-details > div:last-child {
    border-bottom: 0;
}

.admin-topbar .pf-details dt {
    color: var(--tb-muted);
    font: 700 9.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    margin: 0;
    flex-shrink: 0;
}

.admin-topbar .pf-details dd {
    margin: 0;
    color: var(--tb-heading);
    font: 600 11.5px/1.4 'Inter', system-ui, sans-serif;
    text-align: right;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-topbar .pf-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 20px;
    background: var(--tb-green-soft);
    color: var(--tb-green-deep);
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.admin-topbar .pf-status::before {
    content: "";
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.admin-topbar .pf-status.is-off {
    background: var(--tb-red-soft);
    color: var(--tb-red-deep);
}

/* ---------- Logout ---------- */

.admin-topbar .pf-logout-form {
    padding: 6px 8px 10px;
}

.admin-topbar .pf-logout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 36px;
    padding: 0 14px;
    border: 1px solid #F5D5D5;
    border-radius: 9px;
    background: var(--tb-red-soft);
    color: var(--tb-red-deep);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    transition:
        background-color 260ms var(--tb-ease-out),
        border-color 260ms var(--tb-ease-out),
        color 260ms var(--tb-ease-out),
        transform 260ms var(--tb-ease-out),
        box-shadow 260ms var(--tb-ease-out);
}

.admin-topbar .pf-logout-btn i {
    font-size: 15px;
}

.admin-topbar .pf-logout-btn:hover {
    background: var(--tb-red);
    border-color: var(--tb-red);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(233, 75, 97, .24);
}

.admin-topbar .pf-logout-btn:active {
    transform: translateY(0);
    box-shadow: none;
}


/* ==========================================================================
   RESPONSIVE
   ========================================================================== */

@media (max-width: 700px) {
    .admin-topbar {
        padding: 0 12px 0 8px;
        gap: 8px;
    }

    .admin-topbar .topbar-title {
        font-size: 14px;
    }

    .admin-topbar .pf-name {
        display: none;
    }

    .admin-topbar .pf-caret {
        display: none;
    }

    .admin-topbar .nf-panel {
        width: 340px;
    }

    .admin-topbar .pf-panel {
        width: 280px;
    }
}


/* ==========================================================================
   REDUCED MOTION
   ========================================================================== */

@media (prefers-reduced-motion: reduce) {
    .admin-topbar *,
    .admin-topbar *::before,
    .admin-topbar *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<header class="admin-topbar">

    <button
        type="button"
        class="icon-button"
        id="sidebar-toggle"
        aria-label="Toggle navigation"
        aria-controls="admin-sidebar"
        aria-expanded="true"
    >
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 6h16M4 12h16M4 18h16"/>
        </svg>
    </button>

    <h1 class="topbar-title"><?= e($tbTitle) ?></h1>

    <div class="topbar-spacer"></div>

    <?php if ($nfAllowed): ?>

    <div
        class="nf"
        id="nf"
        data-endpoint="<?= e($tbBase . '/api/notifications.php') ?>"
        data-csrf="<?= e(csrf_token()) ?>"
        data-tracked="<?= $nfTracked ? '1' : '0' ?>"
    >

        <button
            type="button"
            class="icon-button nf-bell"
            id="nf-toggle"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="nf-panel"
            aria-label="Notifications"
        >
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 10a6 6 0 0 1 12 0c0 5 2 6.5 2 6.5H4S6 15 6 10zM10 20a2.2 2.2 0 0 0 4 0"/>
            </svg>

            <span
                class="nf-badge<?= $nfUnread > 0 ? ' is-pulsing' : '' ?>"
                id="nf-badge"
                <?= $nfUnread > 0 ? '' : 'hidden' ?>
            ><?= e($nfBadge) ?></span>
        </button>

        <div class="pd-menu nf-panel" id="nf-panel" role="region" aria-label="Notifications">

            <div class="nf-head">
                <strong>Notifications</strong>

                <div class="nf-head-actions">

                    <?php if ($nfTracked): ?>
                    <button
                        type="button"
                        class="nf-link"
                        id="nf-read-all"
                        <?= $nfUnread > 0 ? '' : 'hidden' ?>
                    >
                        Mark all as read
                    </button>
                    <?php endif; ?>

                    <button
                        type="button"
                        class="nf-close"
                        id="nf-close"
                        aria-label="Close notifications"
                    >&times;</button>

                </div>
            </div>

            <?php if ($nfFailed): ?>

                <p class="nf-empty">
                    Notifications could not be loaded. Please try again later.
                </p>

            <?php elseif (!$nfItems): ?>

                <p class="nf-empty">
                    No notifications yet. Messages sent to participants will appear here.
                </p>

            <?php else: ?>

                <ul class="nf-list" id="nf-list">

                    <?php foreach ($nfItems as $n):

                        $unread = $nfTracked && empty($n['is_read']);

                        $type = ucwords(
                            str_replace('_', ' ', (string) $n['notification_type'])
                        );

                        $when = strtotime((string) $n['sent_at'])
                            ? date('M j, H:i', strtotime((string) $n['sent_at']))
                            : '—';

                        $preview = mb_strimwidth(
                            trim(preg_replace('/\s+/', ' ', (string) $n['message'])),
                            0,
                            96,
                            '…'
                        );

                        $status = (string) $n['status'];

                        $statusTone = in_array(strtolower($status), ['sent', 'delivered'], true)
                            ? 'ok'
                            : (in_array(strtolower($status), ['failed', 'error'], true)
                                ? 'bad'
                                : 'wait');
                    ?>

                    <li
                        class="nf-item<?= $unread ? ' is-unread' : '' ?>"
                        data-id="<?= (int) $n['id'] ?>"
                    >

                        <div class="nf-item-top">
                            <strong><?= e($type !== '' ? $type : 'Notification') ?></strong>

                            <span class="nf-status nf-status--<?= e($statusTone) ?>">
                                <?= e(ucfirst($status)) ?>
                            </span>
                        </div>

                        <p class="nf-msg"><?= e($preview) ?></p>

                        <div class="nf-meta">
                            <span>
                                <?= e(ucfirst((string) $n['channel'])) ?>
                                · <?= e((string) $n['recipient']) ?>
                            </span>
                            <span><?= e($when) ?></span>
                        </div>

                        <div class="nf-actions">

                            <?php if (!empty($n['registration_id']) && Permission::check('registrations.view')): ?>
                                <a
                                    class="nf-link"
                                    href="<?= e($tbBase . '/registrations/view.php?id=' . (int) $n['registration_id']) ?>"
                                >
                                    <?= e((string) ($n['registration_code'] ?: 'View registration')) ?>
                                </a>
                            <?php endif; ?>

                            <?php if ($unread): ?>
                                <button
                                    type="button"
                                    class="nf-link"
                                    data-nf-read="<?= (int) $n['id'] ?>"
                                >
                                    Mark as read
                                </button>
                            <?php endif; ?>

                        </div>
                    </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

            <?php if (!$nfTracked && !$nfFailed && $nfItems): ?>
                <p class="nf-note">
                    Read tracking is not set up yet. Run the notification_reads migration to enable unread counts.
                </p>
            <?php endif; ?>

            <p class="nf-status-line" id="nf-status" role="status" aria-live="polite"></p>

        </div>
    </div>

    <?php endif; ?>


    <!-- Admin profile dropdown -->
    <div class="pf" id="pf">

        <button
            type="button"
            class="pf-toggle"
            id="pf-toggle"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="pf-panel"
        >

            <span class="pf-avatar">
                <?php if ($tbAvatarUrl !== ''): ?>
                    <img src="<?= e($tbAvatarUrl) ?>" alt="Profile picture">
                <?php else: ?>
                    <?= e($tbInitials) ?>
                <?php endif; ?>
            </span>

            <span class="pf-name"><?= e($tbName) ?></span>

            <svg class="pf-caret" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 9l6 6 6-6"/>
            </svg>

        </button>


        <div class="pd-menu pf-panel" id="pf-panel">

            <!-- Profile identity -->
            <div class="pf-head">

                <span class="pf-avatar pf-avatar--lg">

                    <?php if ($tbAvatarUrl !== ''): ?>
                        <img src="<?= e($tbAvatarUrl) ?>" alt="Profile picture">
                    <?php else: ?>
                        <?= e($tbInitials) ?>
                    <?php endif; ?>

                </span>

                <div class="pf-identity">
                    <strong><?= e($tbName) ?></strong>

                    <?php if ($tbProfile['email'] !== ''): ?>
                        <span><?= e($tbProfile['email']) ?></span>
                    <?php endif; ?>
                </div>

            </div>


            <!-- Account navigation -->
            <nav class="pf-menu" aria-label="Account menu">

                <a href="<?= e($tbBase . '/profile/') ?>" class="pf-menu-link">
                    <i class="bx bx-user" aria-hidden="true"></i>
                    <span>My Profile</span>
                    <i class="bx bx-chevron-right pf-menu-arrow" aria-hidden="true"></i>
                </a>

                <a href="<?= e($tbBase . '/settings/') ?>" class="pf-menu-link">
                    <i class="bx bx-cog" aria-hidden="true"></i>
                    <span>Settings</span>
                    <i class="bx bx-chevron-right pf-menu-arrow" aria-hidden="true"></i>
                </a>

                <a href="<?= e($tbBase . '/activity-log/') ?>" class="pf-menu-link">
                    <i class="bx bx-history" aria-hidden="true"></i>
                    <span>Activity Log</span>
                    <i class="bx bx-chevron-right pf-menu-arrow" aria-hidden="true"></i>
                </a>

            </nav>


            <!-- Account information -->
            <dl class="pf-details">

                <div>
                    <dt>Role</dt>
                    <dd><?= e($tbRole !== '' ? $tbRole : '—') ?></dd>
                </div>

                <div>
                    <dt>Status</dt>
                    <dd>
                        <span class="pf-status<?= strtolower($tbStatus) === 'active' ? '' : ' is-off' ?>">
                            <?= e($tbStatus) ?>
                        </span>
                    </dd>
                </div>

                <div>
                    <dt>Last login</dt>
                    <dd><?= e($tbLastLogin) ?></dd>
                </div>

            </dl>


            <!-- Secure logout -->
            <form
                method="POST"
                action="<?= e($tbBase . '/auth/logout.php') ?>"
                class="pf-logout-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <button type="submit" class="pf-logout-btn">
                    <i class="bx bx-log-out" aria-hidden="true"></i>
                    <span>Logout</span>
                </button>

            </form>

        </div>
    </div>

</header>