<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';
require_permission('dashboard.view');

$admin = $_SESSION['admin'] ?? [];
$adminId = (int) ($admin['id'] ?? 0);
$role = (string) ($admin['role'] ?? '');
$isSuperAdmin = ($role === 'super_admin');
$pageTitle = 'Settings';
$baseUrl = rtrim(BASE_URL, '/');
$pdo = db();

$errors = [];
$success = isset($_GET['saved']) && $_GET['saved'] === '1';
$activeTab = (string) ($_GET['tab'] ?? 'personal');
$allowedTabs = ['personal', 'general', 'registration', 'payments', 'security', 'maintenance'];
if (!in_array($activeTab, $allowedTabs, true)) $activeTab = 'personal';
if (!$isSuperAdmin && $activeTab !== 'personal') $activeTab = 'personal';

/* Settings storage is deliberately key/value based so future integrations can add
   settings without repeatedly altering the database schema. */
$tablesReady = true;
try {
    $pdo->query('SELECT preference_key, preference_value FROM admin_preferences LIMIT 1');
    if ($isSuperAdmin) $pdo->query('SELECT setting_key, setting_value FROM system_settings LIMIT 1');
} catch (Throwable $e) {
    $tablesReady = false;
    error_log('Settings tables are not installed: ' . $e->getMessage());
}

function settings_h($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function settings_load_personal(PDO $pdo, int $adminId): array {
    $defaults = [
        'language' => 'en',
        'timezone' => 'Africa/Dar_es_Salaam',
        'date_format' => 'd M Y',
        'time_format' => '24',
        'theme' => 'light',
        'email_notifications' => '1',
        'system_notifications' => '1',
        'registration_alerts' => '1',
        'payment_alerts' => '1',
        'training_alerts' => '1'
    ];
    $stmt = $pdo->prepare('SELECT preference_key, preference_value FROM admin_preferences WHERE admin_id = :id');
    $stmt->execute([':id' => $adminId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (array_key_exists($row['preference_key'], $defaults)) $defaults[$row['preference_key']] = (string) $row['preference_value'];
    }
    return $defaults;
}

function settings_load_system(PDO $pdo): array {
    $defaults = [
        'system_name' => 'PRIME DIPLOMATS Administration',
        'organisation_name' => 'PRIME DIPLOMATS',
        'support_email' => 'info@primediplomats.co.tz',
        'support_phone' => '+255 723 277 699',
        'default_currency' => 'TZS',
        'timezone' => 'Africa/Dar_es_Salaam',
        'registration_enabled' => '1',
        'allow_group_registration' => '1',
        'default_session_timeout' => '30',
        'maintenance_mode' => '0'
    ];
    $stmt = $pdo->query('SELECT setting_key, setting_value FROM system_settings');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (array_key_exists($row['setting_key'], $defaults)) $defaults[$row['setting_key']] = (string) $row['setting_value'];
    }
    return $defaults;
}

$personal = $tablesReady ? settings_load_personal($pdo, $adminId) : [];
$system = ($tablesReady && $isSuperAdmin) ? settings_load_system($pdo) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!function_exists('verify_csrf_token') || !verify_csrf_token($token)) {
        $errors[] = 'Your session security token is invalid. Refresh the page and try again.';
    } elseif (!$tablesReady) {
        $errors[] = 'Settings database tables are not installed. Run the supplied settings_setup.sql file first.';
    } else {
        $action = (string) ($_POST['form_action'] ?? '');
        try {
            if ($action === 'save_personal') {
                $values = [
                    'language' => (string) ($_POST['language'] ?? 'en'),
                    'timezone' => (string) ($_POST['timezone'] ?? 'Africa/Dar_es_Salaam'),
                    'date_format' => (string) ($_POST['date_format'] ?? 'd M Y'),
                    'time_format' => (string) ($_POST['time_format'] ?? '24'),
                    'theme' => (string) ($_POST['theme'] ?? 'light'),
                    'email_notifications' => isset($_POST['email_notifications']) ? '1' : '0',
                    'system_notifications' => isset($_POST['system_notifications']) ? '1' : '0',
                    'registration_alerts' => isset($_POST['registration_alerts']) ? '1' : '0',
                    'payment_alerts' => isset($_POST['payment_alerts']) ? '1' : '0',
                    'training_alerts' => isset($_POST['training_alerts']) ? '1' : '0'
                ];
                $validTimezones = timezone_identifiers_list();
                if (!in_array($values['language'], ['en', 'sw'], true)) $errors[] = 'Select a valid language.';
                if (!in_array($values['timezone'], $validTimezones, true)) $errors[] = 'Select a valid time zone.';
                if (!in_array($values['date_format'], ['d M Y', 'd/m/Y', 'Y-m-d', 'M d, Y'], true)) $errors[] = 'Select a valid date format.';
                if (!in_array($values['time_format'], ['12', '24'], true)) $errors[] = 'Select a valid time format.';
                if (!in_array($values['theme'], ['light', 'dark'], true)) $errors[] = 'Select a valid display theme.';

                if (!$errors) {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare('INSERT INTO admin_preferences (admin_id, preference_key, preference_value) VALUES (:admin_id, :key, :value) ON DUPLICATE KEY UPDATE preference_value = VALUES(preference_value), updated_at = CURRENT_TIMESTAMP');
                    foreach ($values as $key => $value) $stmt->execute([':admin_id' => $adminId, ':key' => $key, ':value' => $value]);
                    $pdo->commit();
                    header('Location: ' . $baseUrl . '/admin/settings/?tab=personal&saved=1');
                    exit;
                }
                $personal = $values;
                $activeTab = 'personal';
            } elseif ($action === 'save_system') {
                if (!$isSuperAdmin) {
                    http_response_code(403);
                    exit('You are not authorised to manage system settings.');
                }
                $section = (string) ($_POST['section'] ?? 'general');
                $allowedSystem = [
                    'general' => ['system_name', 'organisation_name', 'support_email', 'support_phone', 'default_currency', 'timezone'],
                    'registration' => ['registration_enabled', 'allow_group_registration'],
                    'security' => ['default_session_timeout'],
                    'maintenance' => ['maintenance_mode']
                ];
                if (!isset($allowedSystem[$section])) $errors[] = 'Invalid settings section.';
                $values = [];
                if (!$errors) {
                    foreach ($allowedSystem[$section] as $key) {
                        if (in_array($key, ['registration_enabled', 'allow_group_registration', 'maintenance_mode'], true)) {
                            $values[$key] = isset($_POST[$key]) ? '1' : '0';
                        } else {
                            $values[$key] = trim((string) ($_POST[$key] ?? ''));
                        }
                    }
                    if (isset($values['system_name']) && ($values['system_name'] === '' || mb_strlen($values['system_name']) > 150)) $errors[] = 'Enter a system name (maximum 150 characters).';
                    if (isset($values['organisation_name']) && ($values['organisation_name'] === '' || mb_strlen($values['organisation_name']) > 150)) $errors[] = 'Enter an organisation name (maximum 150 characters).';
                    if (isset($values['support_email']) && $values['support_email'] !== '' && !filter_var($values['support_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid support email address.';
                    if (isset($values['default_currency']) && !in_array($values['default_currency'], ['TZS', 'USD', 'KES', 'UGX'], true)) $errors[] = 'Select a supported currency.';
                    if (isset($values['timezone']) && !in_array($values['timezone'], timezone_identifiers_list(), true)) $errors[] = 'Select a valid system time zone.';
                    if (isset($values['default_session_timeout']) && (!ctype_digit($values['default_session_timeout']) || (int)$values['default_session_timeout'] < 5 || (int)$values['default_session_timeout'] > 240)) $errors[] = 'Session timeout must be between 5 and 240 minutes.';
                }
                if (!$errors) {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (:key, :value, :admin_id) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP');
                    foreach ($values as $key => $value) $stmt->execute([':key' => $key, ':value' => $value, ':admin_id' => $adminId]);
                    $pdo->commit();
                    header('Location: ' . $baseUrl . '/admin/settings/?tab=' . rawurlencode($section) . '&saved=1');
                    exit;
                }
                $system = array_merge($system, $values);
                $activeTab = in_array($section, $allowedTabs, true) ? $section : 'general';
            } else {
                $errors[] = 'Unknown settings action.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Settings save failed: ' . $e->getMessage());
            $errors[] = 'Unable to save settings right now. Please try again.';
        }
    }
}

if ($tablesReady) {
    if (!$personal) $personal = settings_load_personal($pdo, $adminId);
    if ($isSuperAdmin && !$system) $system = settings_load_system($pdo);
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — SETTINGS
   Premium corporate interface — scoped to .settings-page
   ========================================================================== */

.settings-page {
    --st-surface:         #FFFFFF;
    --st-surface-tint:    #F5F9FF;
    --st-border:          #E3EAF4;
    --st-border-strong:   #C9DBF3;
    --st-border-hairline: #EEF2F8;

    --st-heading:         #142B52;
    --st-text:            #44546B;
    --st-muted:           #7C8CA4;
    --st-faint:           #A0AEC0;

    --st-blue:            #1769C2;
    --st-blue-deep:       #123B73;
    --st-blue-soft:       #EAF2FF;
    --st-blue-glow:       rgba(23, 105, 194, 0.07);

    --st-green:           #159B72;
    --st-green-soft:      #E6F7F0;
    --st-green-deep:      #0F7A59;

    --st-red:             #E94B61;
    --st-red-soft:        #FFF0F2;
    --st-red-deep:        #C62F46;

    --st-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --st-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);

    --st-radius:          14px;
    --st-radius-sm:       10px;

    --st-ease:            cubic-bezier(.2, .7, .2, 1);
    --st-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1360px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--st-text);
    animation: stPageEnter 520ms var(--st-ease) both;
}

.settings-page *,
.settings-page *::before,
.settings-page *::after {
    box-sizing: border-box;
}

.settings-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes stPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes stFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}


/* ---------- Page heading ---------- */

.settings-page .settings-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--st-border);
    animation: stFadeUp 560ms 40ms var(--st-ease) both;
}

.settings-page .settings-heading h1 {
    margin: 0;
    color: var(--st-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.settings-page .settings-heading p {
    margin: 8px 0 0;
    max-width: 620px;
    color: var(--st-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.settings-page .settings-heading-tag {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 13px;
    border: 1px solid var(--st-border-strong);
    border-radius: 20px;
    background: var(--st-blue-soft);
    color: var(--st-blue-deep);
    font: 700 11px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgba(20, 43, 82, .04);
}

.settings-page .settings-heading-tag i {
    font-size: 15px;
}


/* ---------- Alerts ---------- */

.settings-page .settings-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: var(--st-radius-sm);
    font: 500 12.5px/1.55 'Inter', system-ui, sans-serif;
    animation: stFadeUp 520ms var(--st-ease) both;
}

.settings-page .settings-alert.error {
    border: 1px solid #F5D5D5;
    background: var(--st-red-soft);
    color: #A52A2A;
}

.settings-page .settings-alert.success {
    border: 1px solid #CDECDD;
    background: var(--st-green-soft);
    color: var(--st-green-deep);
}

.settings-page .settings-alert > i {
    font-size: 18px;
    flex-shrink: 0;
}

.settings-page .settings-alert strong {
    display: block;
    margin-bottom: 2px;
    font-weight: 700;
}

.settings-page .settings-alert ul {
    margin: 5px 0 0;
    padding-left: 18px;
}


/* ---------- Shell (nav + panel) ---------- */

.settings-page .settings-shell {
    display: grid;
    grid-template-columns: 260px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.settings-page .settings-nav,
.settings-page .settings-panel {
    border: 1px solid var(--st-border);
    border-radius: var(--st-radius);
    background: var(--st-surface);
    box-shadow: var(--st-shadow-1);
}

.settings-page .settings-nav {
    padding: 12px;
    position: sticky;
    top: 88px;
    animation: stFadeUp 600ms 100ms var(--st-ease) both;
}

.settings-page .settings-nav-label {
    padding: 10px 12px 8px;
    color: var(--st-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.6px;
    text-transform: uppercase;
}

.settings-page .settings-nav a {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 12px;
    margin: 3px 0;
    border-radius: 9px;
    color: var(--st-text);
    text-decoration: none;
    font: 600 12.5px/1.4 'Inter', system-ui, sans-serif;
    transition:
        background-color 220ms var(--st-ease-out),
        color 220ms var(--st-ease-out),
        transform 220ms var(--st-ease-out);
}

.settings-page .settings-nav a i {
    font-size: 17px;
    color: var(--st-muted);
    transition: color 220ms var(--st-ease-out);
}

.settings-page .settings-nav a:hover {
    background: var(--st-surface-tint);
    color: var(--st-blue-deep);
    transform: translateX(2px);
}

.settings-page .settings-nav a:hover i {
    color: var(--st-blue);
}

.settings-page .settings-nav a.active {
    background: var(--st-blue-soft);
    color: var(--st-blue-deep);
    font-weight: 700;
    box-shadow: inset 3px 0 0 var(--st-blue);
}

.settings-page .settings-nav a.active i {
    color: var(--st-blue);
}


/* ---------- Panel ---------- */

.settings-page .settings-panel {
    padding: 28px 30px 26px;
    min-width: 0;
    min-height: 345px;
    animation: stFadeUp 600ms 160ms var(--st-ease) both;
    background:
        radial-gradient(120% 90% at 100% 0%, var(--st-blue-glow) 0%, transparent 55%),
        var(--st-surface);
}

.settings-page .settings-panel-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    padding-bottom: 20px;
    margin-bottom: 24px;
    border-bottom: 1px solid var(--st-border-hairline);
}

.settings-page .settings-panel-head h2 {
    margin: 0;
    color: var(--st-heading);
    font: 700 20px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.3px;
}

.settings-page .settings-panel-head p {
    margin: 5px 0 0;
    color: var(--st-muted);
    font: 400 12.5px/1.6 'Inter', system-ui, sans-serif;
}

.settings-page .settings-chip {
    display: inline-flex;
    align-items: center;
    padding: 7px 11px;
    border: 1px solid var(--st-border-strong);
    border-radius: 8px;
    background: var(--st-blue-soft);
    color: var(--st-blue-deep);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    white-space: nowrap;
}


/* ---------- Form grid ---------- */

.settings-page .settings-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px 18px;
}

.settings-page .settings-field {
    min-width: 0;
}

.settings-page .settings-field.full {
    grid-column: 1 / -1;
}

.settings-page .settings-field label {
    display: block;
    margin-bottom: 8px;
    color: var(--st-heading);
    font: 700 12px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
}

.settings-page .settings-field input,
.settings-page .settings-field select {
    width: 100%;
    height: 44px;
    padding: 0 13px;
    border: 1px solid var(--st-border);
    border-radius: var(--st-radius-sm);
    background: #FFFFFF;
    color: var(--st-heading);
    font: 500 13px/1.45 'Inter', system-ui, sans-serif;
    outline: none;
    transition:
        border-color 200ms var(--st-ease),
        box-shadow 200ms var(--st-ease);
}

.settings-page .settings-field input:hover,
.settings-page .settings-field select:hover {
    border-color: var(--st-border-strong);
}

.settings-page .settings-field input:focus,
.settings-page .settings-field select:focus {
    border-color: var(--st-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.settings-page .settings-field select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 36px;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
}

.settings-page .settings-help {
    display: block;
    margin-top: 6px;
    color: var(--st-faint);
    font: 500 11px/1.5 'Inter', system-ui, sans-serif;
}


/* ---------- Switches ---------- */

.settings-page .settings-switch-list {
    display: grid;
    gap: 0;
}

.settings-page .settings-switch {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 15px 0;
    border-bottom: 1px solid var(--st-border-hairline);
    cursor: pointer;
}

.settings-page .settings-switch:last-child {
    border-bottom: 0;
}

.settings-page .settings-switch strong {
    display: block;
    color: var(--st-heading);
    font: 700 13px/1.35 'Inter', system-ui, sans-serif;
}

.settings-page .settings-switch small {
    display: block;
    margin-top: 3px;
    color: var(--st-muted);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
    max-width: 640px;
}

.settings-page .settings-switch input {
    appearance: none;
    -webkit-appearance: none;
    width: 44px;
    height: 24px;
    flex: 0 0 44px;
    border-radius: 30px;
    background: #CBD5E1;
    position: relative;
    transition: background-color 220ms var(--st-ease-out);
    cursor: pointer;
}

.settings-page .settings-switch input::before {
    content: "";
    position: absolute;
    width: 18px;
    height: 18px;
    left: 3px;
    top: 3px;
    border-radius: 50%;
    background: #FFFFFF;
    box-shadow: 0 1px 4px rgba(20, 43, 82, .2);
    transition: transform 220ms var(--st-ease-out);
}

.settings-page .settings-switch input:checked {
    background: var(--st-blue);
}

.settings-page .settings-switch input:checked::before {
    transform: translateX(20px);
}

.settings-page .settings-switch input:focus-visible {
    outline: 2px solid var(--st-blue);
    outline-offset: 2px;
}


/* ---------- Section label ---------- */

.settings-page .settings-section-label {
    margin: 26px 0 10px;
    color: var(--st-blue);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.7px;
    text-transform: uppercase;
}


/* ---------- Info block ---------- */

.settings-page .settings-info {
    display: flex;
    gap: 12px;
    padding: 16px 18px;
    border: 1px solid var(--st-border-hairline);
    border-radius: var(--st-radius-sm);
    background: var(--st-surface-tint);
    color: var(--st-text);
    font: 400 12px/1.65 'Inter', system-ui, sans-serif;
}

.settings-page .settings-info i {
    font-size: 20px;
    color: var(--st-blue);
    flex-shrink: 0;
    line-height: 1.2;
}

.settings-page .settings-info strong {
    display: block;
    margin-bottom: 3px;
    color: var(--st-heading);
    font-weight: 700;
}


/* ---------- Actions ---------- */

.settings-page .settings-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-top: 26px;
    padding-top: 20px;
    border-top: 1px solid var(--st-border-hairline);
}

.settings-page .settings-note {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    flex: 1;
    color: var(--st-muted);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.settings-page .settings-note i {
    font-size: 14px;
    color: var(--st-blue);
    flex-shrink: 0;
}

.settings-page .settings-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    flex-shrink: 0;
    min-height: 42px;
    padding: 0 18px;
    border: 1px solid var(--st-blue);
    border-radius: var(--st-radius-sm);
    background: var(--st-blue);
    color: #FFFFFF;
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    white-space: nowrap;
    cursor: pointer;
    box-shadow: 0 3px 8px rgba(23, 105, 194, .14);
    transition:
        background-color 420ms var(--st-ease-out),
        border-color 420ms var(--st-ease-out),
        transform 420ms var(--st-ease-out),
        box-shadow 420ms var(--st-ease-out);
}

.settings-page .settings-save i {
    font-size: 15px;
}

.settings-page .settings-save:hover {
    background: var(--st-blue-deep);
    border-color: var(--st-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
}

.settings-page .settings-save:active {
    transform: translateY(0);
    box-shadow: none;
}

.settings-page .settings-save:disabled {
    opacity: .78;
    cursor: wait;
    transform: none;
}


/* ---------- Loading state ---------- */

.settings-page .settings-panel form.is-submitting .settings-save {
    pointer-events: none;
    opacity: .78;
}

.settings-page .settings-panel form.is-submitting .settings-save::after {
    content: "";
    width: 14px;
    height: 14px;
    margin-left: 4px;
    border: 2px solid rgba(255, 255, 255, .4);
    border-top-color: #FFFFFF;
    border-radius: 50%;
    animation: stSpin .65s linear infinite;
}

@keyframes stSpin {
    to { transform: rotate(360deg); }
}


/* ==========================================================================
   SUCCESS MODAL
   ========================================================================== */

.settings-success-overlay {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(20, 43, 82, .48);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity 280ms cubic-bezier(.22, 1, .36, 1), visibility 280ms cubic-bezier(.22, 1, .36, 1);
}

.settings-success-overlay.is-visible {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.settings-success-modal {
    width: min(100%, 420px);
    padding: 32px 30px 26px;
    border: 1px solid #E3EAF4;
    border-radius: 18px;
    background: #FFFFFF;
    text-align: center;
    box-shadow:
        0 8px 24px rgba(20, 43, 82, .14),
        0 32px 64px rgba(20, 43, 82, .16);
    transform: translateY(18px) scale(.96);
    transition: transform 380ms cubic-bezier(.22, 1, .36, 1);
}

.settings-success-overlay.is-visible .settings-success-modal {
    transform: translateY(0) scale(1);
}

.settings-success-mark {
    position: relative;
    width: 76px;
    height: 76px;
    margin: 0 auto 18px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #E6F7F0;
    color: #0F7A59;
}

.settings-success-mark::before {
    content: "";
    position: absolute;
    inset: -7px;
    border: 1px solid #CDECDD;
    border-radius: 50%;
    animation: stPulse 1.5s ease-out infinite;
}

@keyframes stPulse {
    0%   { transform: scale(.88); opacity: .9; }
    100% { transform: scale(1.25); opacity: 0; }
}

.settings-success-mark svg {
    width: 42px;
    height: 42px;
    overflow: visible;
}

.settings-success-mark path {
    stroke: currentColor;
    stroke-width: 4;
    stroke-linecap: round;
    stroke-linejoin: round;
    fill: none;
    stroke-dasharray: 40;
    stroke-dashoffset: 40;
    animation: stDrawCheck .55s .15s ease forwards;
}

@keyframes stDrawCheck {
    to { stroke-dashoffset: 0; }
}

.settings-success-modal h3 {
    margin: 0 0 8px;
    color: #142B52;
    font: 700 20px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.3px;
}

.settings-success-modal p {
    margin: 0 auto 22px;
    max-width: 310px;
    color: #7C8CA4;
    font: 400 13px/1.65 'Inter', system-ui, sans-serif;
}

.settings-success-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    min-width: 125px;
    padding: 0 20px;
    border: 1px solid #1769C2;
    border-radius: 10px;
    background: #1769C2;
    color: #FFFFFF;
    font: 700 12.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    transition:
        background-color 240ms cubic-bezier(.22, 1, .36, 1),
        border-color 240ms cubic-bezier(.22, 1, .36, 1),
        transform 240ms cubic-bezier(.22, 1, .36, 1);
}

.settings-success-close:hover {
    background: #123B73;
    border-color: #123B73;
    transform: translateY(-2px);
}


/* ==========================================================================
   DARK THEME
   ========================================================================== */

body.pd-theme-dark .settings-page {
    color: #DCE6F4;
}

body.pd-theme-dark .settings-page .settings-nav,
body.pd-theme-dark .settings-page .settings-panel {
    background: #17263B;
    border-color: #2A3B54;
    box-shadow: 0 8px 25px rgba(7, 20, 38, .2);
}

body.pd-theme-dark .settings-page .settings-heading h1,
body.pd-theme-dark .settings-page .settings-panel-head h2,
body.pd-theme-dark .settings-page .settings-switch strong,
body.pd-theme-dark .settings-page .settings-field label,
body.pd-theme-dark .settings-page .settings-info strong {
    color: #E5EDF8;
}

body.pd-theme-dark .settings-page .settings-heading p,
body.pd-theme-dark .settings-page .settings-panel-head p,
body.pd-theme-dark .settings-page .settings-help,
body.pd-theme-dark .settings-page .settings-switch small,
body.pd-theme-dark .settings-page .settings-note,
body.pd-theme-dark .settings-page .settings-info {
    color: #A8B7CA;
}

body.pd-theme-dark .settings-page .settings-nav-label {
    color: #9BACC3;
}

body.pd-theme-dark .settings-page .settings-nav a {
    color: #C0CDE0;
}

body.pd-theme-dark .settings-page .settings-nav a:hover,
body.pd-theme-dark .settings-page .settings-nav a.active {
    background: #203C5D;
    color: #8FC2FF;
}

body.pd-theme-dark .settings-page .settings-field input,
body.pd-theme-dark .settings-page .settings-field select {
    background: #101E31;
    color: #E5EDF8;
    border-color: #354963;
}

body.pd-theme-dark .settings-page .settings-panel-head,
body.pd-theme-dark .settings-page .settings-switch,
body.pd-theme-dark .settings-page .settings-actions {
    border-color: #30425B;
}

body.pd-theme-dark .settings-page .settings-info {
    background: #1B3450;
    border-color: #355575;
}


/* ---------- Responsive ---------- */

@media (max-width: 900px) {
    .settings-page .settings-shell {
        grid-template-columns: 1fr;
    }

    .settings-page .settings-nav {
        position: static;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
    }

    .settings-page .settings-nav-label {
        grid-column: 1 / -1;
    }
}

@media (max-width: 700px) {
    .settings-page {
        padding: 18px 0 40px;
    }

    .settings-page .settings-heading {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .settings-page .settings-heading h1 {
        font-size: 22px;
    }

    .settings-page .settings-heading-tag {
        display: none;
    }

    .settings-page .settings-nav a {
        font-size: 11.5px;
        padding: 10px 8px;
        gap: 8px;
    }

    .settings-page .settings-panel {
        padding: 20px 17px;
    }

    .settings-page .settings-panel-head {
        flex-direction: column;
        align-items: flex-start;
    }

    .settings-page .settings-panel-head h2 {
        font-size: 18px;
    }

    .settings-page .settings-chip {
        display: none;
    }

    .settings-page .settings-form-grid {
        grid-template-columns: 1fr;
    }

    .settings-page .settings-field.full {
        grid-column: auto;
    }

    .settings-page .settings-actions {
        flex-direction: column;
        align-items: stretch;
    }

    .settings-page .settings-save {
        width: 100%;
    }

    .settings-success-modal {
        padding: 28px 22px 22px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .settings-page *,
    .settings-page *::before,
    .settings-page *::after,
    .settings-success-overlay *,
    .settings-success-overlay *::before,
    .settings-success-overlay *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="settings-page">

    <div class="settings-heading">
        <div>
            <h1>Settings</h1>
            <p>Manage your personal preferences and authorised system configuration.</p>
        </div>
        <div class="settings-heading-tag">
            <i class="bx bx-slider-alt" aria-hidden="true"></i>
            Administration Controls
        </div>
    </div>

    <?php if (!$tablesReady): ?>
        <div class="settings-alert error">
            <i class="bx bx-error-circle" aria-hidden="true"></i>
            <div>
                <strong>Settings storage is not ready.</strong><br>
                Run the supplied <code>settings_setup.sql</code> file in phpMyAdmin using
                the <code>prime_diplomats_db</code> database, then reload this page.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="settings-alert success">
            <i class="bx bx-check-circle" aria-hidden="true"></i>
            <div>
                <strong>Settings saved.</strong>
                Your changes have been stored successfully.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="settings-alert error">
            <i class="bx bx-error-circle" aria-hidden="true"></i>
            <div>
                <strong>Please review the following:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= settings_h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <div class="settings-shell">

        <nav class="settings-nav" aria-label="Settings categories">
            <div class="settings-nav-label">Account</div>
            <a class="<?= $activeTab === 'personal' ? 'active' : '' ?>" href="?tab=personal">
                <i class="bx bx-user-cog" aria-hidden="true"></i>
                Personal Preferences
            </a>

            <?php if ($isSuperAdmin): ?>
                <div class="settings-nav-label">System Administration</div>
                <a class="<?= $activeTab === 'general' ? 'active' : '' ?>" href="?tab=general">
                    <i class="bx bx-buildings" aria-hidden="true"></i>
                    General
                </a>
                <a class="<?= $activeTab === 'registration' ? 'active' : '' ?>" href="?tab=registration">
                    <i class="bx bx-clipboard" aria-hidden="true"></i>
                    Registration
                </a>
                <a class="<?= $activeTab === 'payments' ? 'active' : '' ?>" href="?tab=payments">
                    <i class="bx bx-credit-card" aria-hidden="true"></i>
                    Payments
                </a>
                <a class="<?= $activeTab === 'security' ? 'active' : '' ?>" href="?tab=security">
                    <i class="bx bx-shield-quarter" aria-hidden="true"></i>
                    Security
                </a>
                <a class="<?= $activeTab === 'maintenance' ? 'active' : '' ?>" href="?tab=maintenance">
                    <i class="bx bx-wrench" aria-hidden="true"></i>
                    Maintenance
                </a>
            <?php endif; ?>
        </nav>

        <section class="settings-panel">

            <?php if ($activeTab === 'personal'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>Personal Preferences</h2>
                        <p>These preferences apply only to your administrator account.</p>
                    </div>
                    <span class="settings-chip">Personal</span>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= settings_h(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="save_personal">

                    <div class="settings-form-grid">

                        <div class="settings-field">
                            <label for="language">Interface Language</label>
                            <select id="language" name="language">
                                <option value="en" <?= ($personal['language'] ?? 'en') === 'en' ? 'selected' : '' ?>>English</option>
                                <option value="sw" <?= ($personal['language'] ?? '') === 'sw' ? 'selected' : '' ?>>Kiswahili</option>
                            </select>
                            <small class="settings-help">Default interface language remains English until you choose another language.</small>
                        </div>

                        <div class="settings-field">
                            <label for="timezone">Your Time Zone</label>
                            <select id="timezone" name="timezone">
                                <option value="Africa/Dar_es_Salaam" <?= ($personal['timezone'] ?? '') === 'Africa/Dar_es_Salaam' ? 'selected' : '' ?>>Africa/Dar_es_Salaam (Tanzania)</option>
                                <option value="UTC" <?= ($personal['timezone'] ?? '') === 'UTC' ? 'selected' : '' ?>>UTC</option>
                                <option value="Africa/Nairobi" <?= ($personal['timezone'] ?? '') === 'Africa/Nairobi' ? 'selected' : '' ?>>Africa/Nairobi</option>
                                <option value="Africa/Kampala" <?= ($personal['timezone'] ?? '') === 'Africa/Kampala' ? 'selected' : '' ?>>Africa/Kampala</option>
                            </select>
                        </div>

                        <div class="settings-field">
                            <label for="date_format">Date Format</label>
                            <select id="date_format" name="date_format">
                                <?php foreach (['d M Y' => '13 Dec 2026', 'd/m/Y' => '13/12/2026', 'Y-m-d' => '2026-12-13', 'M d, Y' => 'Dec 13, 2026'] as $v => $label): ?>
                                    <option value="<?= settings_h($v) ?>" <?= ($personal['date_format'] ?? 'd M Y') === $v ? 'selected' : '' ?>>
                                        <?= settings_h($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="settings-field">
                            <label for="time_format">Time Format</label>
                            <select id="time_format" name="time_format">
                                <option value="24" <?= ($personal['time_format'] ?? '24') === '24' ? 'selected' : '' ?>>24-hour (14:30)</option>
                                <option value="12" <?= ($personal['time_format'] ?? '') === '12' ? 'selected' : '' ?>>12-hour (2:30 PM)</option>
                            </select>
                        </div>

                        <div class="settings-field">
                            <label for="theme">Display Theme</label>
                            <select id="theme" name="theme">
                                <option value="light" <?= ($personal['theme'] ?? 'light') === 'light' ? 'selected' : '' ?>>Light</option>
                                <option value="dark" <?= ($personal['theme'] ?? '') === 'dark' ? 'selected' : '' ?>>Dark</option>
                            </select>
                        </div>

                    </div>

                    <div class="settings-section-label">Notifications</div>

                    <div class="settings-switch-list">

                        <?php
                        $switches = [
                            'email_notifications' => ['Email notifications', 'Receive system messages by email.'],
                            'system_notifications' => ['In-dashboard notifications', 'Show notifications in the admin dashboard.'],
                            'registration_alerts' => ['Registration alerts', 'Notify me when a participant registers.'],
                            'payment_alerts' => ['Payment alerts', 'Notify me about submitted and confirmed payments.'],
                            'training_alerts' => ['Training alerts', 'Notify me about programme and schedule updates.']
                        ];

                        foreach ($switches as $key => $meta):
                        ?>

                            <label class="settings-switch">
                                <span>
                                    <strong><?= settings_h($meta[0]) ?></strong>
                                    <small><?= settings_h($meta[1]) ?></small>
                                </span>
                                <input
                                    type="checkbox"
                                    name="<?= settings_h($key) ?>"
                                    value="1"
                                    <?= ($personal[$key] ?? '1') === '1' ? 'checked' : '' ?>
                                >
                            </label>

                        <?php endforeach; ?>

                    </div>

                    <div class="settings-actions">
                        <span class="settings-note">
                            <i class="bx bx-lock-alt" aria-hidden="true"></i>
                            Personal settings are saved against your admin account.
                        </span>
                        <button class="settings-save" type="submit">
                            <i class="bx bx-save" aria-hidden="true"></i>
                            Save Preferences
                        </button>
                    </div>

                </form>

            <?php elseif ($isSuperAdmin && $activeTab === 'general'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>General System Settings</h2>
                        <p>Core identity and regional defaults for PRIME DIPLOMATS.</p>
                    </div>
                    <span class="settings-chip">Super Admin</span>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= settings_h(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="save_system">
                    <input type="hidden" name="section" value="general">

                    <div class="settings-form-grid">

                        <div class="settings-field">
                            <label for="system_name">System Name</label>
                            <input id="system_name" name="system_name" maxlength="150" required value="<?= settings_h($system['system_name'] ?? '') ?>">
                        </div>

                        <div class="settings-field">
                            <label for="organisation_name">Organisation Name</label>
                            <input id="organisation_name" name="organisation_name" maxlength="150" required value="<?= settings_h($system['organisation_name'] ?? '') ?>">
                        </div>

                        <div class="settings-field">
                            <label for="support_email">Official Support Email</label>
                            <input id="support_email" type="email" name="support_email" value="<?= settings_h($system['support_email'] ?? '') ?>">
                        </div>

                        <div class="settings-field">
                            <label for="support_phone">Official Contact Phone</label>
                            <input id="support_phone" name="support_phone" value="<?= settings_h($system['support_phone'] ?? '') ?>">
                        </div>

                        <div class="settings-field">
                            <label for="default_currency">Default Currency</label>
                            <select id="default_currency" name="default_currency">
                                <?php foreach (['TZS' => 'Tanzanian Shilling (TZS)', 'USD' => 'US Dollar (USD)', 'KES' => 'Kenyan Shilling (KES)', 'UGX' => 'Ugandan Shilling (UGX)'] as $v => $label): ?>
                                    <option value="<?= $v ?>" <?= ($system['default_currency'] ?? 'TZS') === $v ? 'selected' : '' ?>>
                                        <?= settings_h($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="settings-field">
                            <label for="system_timezone">System Time Zone</label>
                            <select id="system_timezone" name="timezone">
                                <option value="Africa/Dar_es_Salaam" <?= ($system['timezone'] ?? '') === 'Africa/Dar_es_Salaam' ? 'selected' : '' ?>>Africa/Dar_es_Salaam (Tanzania)</option>
                                <option value="UTC" <?= ($system['timezone'] ?? '') === 'UTC' ? 'selected' : '' ?>>UTC</option>
                            </select>
                        </div>

                    </div>

                    <div class="settings-actions">
                        <span class="settings-note">
                            Changes here apply system-wide where the relevant modules read these settings.
                        </span>
                        <button class="settings-save" type="submit">
                            <i class="bx bx-save" aria-hidden="true"></i>
                            Save General Settings
                        </button>
                    </div>

                </form>

            <?php elseif ($isSuperAdmin && $activeTab === 'registration'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>Registration Settings</h2>
                        <p>Control whether participants can submit new registrations.</p>
                    </div>
                    <span class="settings-chip">Super Admin</span>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= settings_h(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="save_system">
                    <input type="hidden" name="section" value="registration">

                    <div class="settings-switch-list">

                        <label class="settings-switch">
                            <span>
                                <strong>Accept New Registrations</strong>
                                <small>Allow the public registration form to accept new applications. The public form must be connected to this setting before it takes effect.</small>
                            </span>
                            <input type="checkbox" name="registration_enabled" value="1" <?= ($system['registration_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                        </label>

                        <label class="settings-switch">
                            <span>
                                <strong>Allow Group Registration</strong>
                                <small>Allow an organisation or group to register multiple participants together.</small>
                            </span>
                            <input type="checkbox" name="allow_group_registration" value="1" <?= ($system['allow_group_registration'] ?? '1') === '1' ? 'checked' : '' ?>>
                        </label>

                    </div>

                    <div class="settings-actions">
                        <span class="settings-note">
                            These are stored centrally; registration workflow integration is a separate step.
                        </span>
                        <button class="settings-save" type="submit">
                            <i class="bx bx-save" aria-hidden="true"></i>
                            Save Registration Settings
                        </button>
                    </div>

                </form>

            <?php elseif ($isSuperAdmin && $activeTab === 'payments'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>Payment Configuration</h2>
                        <p>Payment rules and provider credentials will be configured here.</p>
                    </div>
                    <span class="settings-chip">Super Admin</span>
                </div>

                <div class="settings-info">
                    <i class="bx bx-info-circle" aria-hidden="true"></i>
                    <div>
                        <strong>Payment integration is not being changed in this first setup.</strong><br>
                        Your existing payment channels, payment verification workflow and TZS reporting remain untouched. We will connect this section to the existing payment tables after reviewing their exact columns and current payment-channel module.
                    </div>
                </div>

            <?php elseif ($isSuperAdmin && $activeTab === 'security'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>Security Settings</h2>
                        <p>Set the default inactivity timeout for administrator sessions.</p>
                    </div>
                    <span class="settings-chip">Super Admin</span>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= settings_h(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="save_system">
                    <input type="hidden" name="section" value="security">

                    <div class="settings-form-grid">

                        <div class="settings-field">
                            <label for="default_session_timeout">Session Timeout</label>
                            <select id="default_session_timeout" name="default_session_timeout">
                                <?php foreach ([15, 30, 45, 60, 90, 120, 240] as $mins): ?>
                                    <option value="<?= $mins ?>" <?= (string)($system['default_session_timeout'] ?? '30') === (string)$mins ? 'selected' : '' ?>>
                                        <?= $mins ?> minutes
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="settings-help">Stored as the system default. The authentication middleware must be updated to enforce this value.</small>
                        </div>

                    </div>

                    <div class="settings-actions">
                        <span class="settings-note">
                            Existing login and password security remain unchanged.
                        </span>
                        <button class="settings-save" type="submit">
                            <i class="bx bx-save" aria-hidden="true"></i>
                            Save Security Settings
                        </button>
                    </div>

                </form>

            <?php elseif ($isSuperAdmin && $activeTab === 'maintenance'): ?>

                <div class="settings-panel-head">
                    <div>
                        <h2>Maintenance Mode</h2>
                        <p>Control planned maintenance for the public-facing platform.</p>
                    </div>
                    <span class="settings-chip">Super Admin</span>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= settings_h(csrf_token()) ?>">
                    <input type="hidden" name="form_action" value="save_system">
                    <input type="hidden" name="section" value="maintenance">

                    <label class="settings-switch">
                        <span>
                            <strong>Enable Maintenance Mode</strong>
                            <small>Save the maintenance flag for future connection to the public website. This setting does not yet block public access.</small>
                        </span>
                        <input type="checkbox" name="maintenance_mode" value="1" <?= ($system['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>>
                    </label>

                    <div class="settings-actions">
                        <span class="settings-note">
                            Public-site enforcement will be implemented separately and safely.
                        </span>
                        <button class="settings-save" type="submit">
                            <i class="bx bx-save" aria-hidden="true"></i>
                            Save Maintenance Setting
                        </button>
                    </div>

                </form>

            <?php endif; ?>

        </section>

    </div>

</div>


<!-- SUCCESS MODAL -->
<div class="settings-success-overlay" id="settingsSuccessOverlay" role="dialog" aria-modal="true" aria-labelledby="settingsSuccessTitle">
    <div class="settings-success-modal">
        <div class="settings-success-mark" aria-hidden="true">
            <svg viewBox="0 0 48 48"><path d="M10 25.5 19.5 35 38 14"/></svg>
        </div>
        <h3 id="settingsSuccessTitle">Settings saved successfully</h3>
        <p id="settingsSuccessMessage">Your changes have been securely saved.</p>
        <button type="button" class="settings-success-close" id="settingsSuccessClose">Continue</button>
    </div>
</div>


<script>
(function () {
    'use strict';

    const overlay = document.getElementById('settingsSuccessOverlay');
    const closeButton = document.getElementById('settingsSuccessClose');
    const saved = new URLSearchParams(window.location.search).get('saved') === '1';
    const themeSelect = document.getElementById('theme');
    let successTimer = null;

    function persistTheme(value) {
        const theme = value === 'dark' ? 'dark' : 'light';
        try {
            localStorage.setItem('pd.admin.theme', theme);
        } catch (error) {
            // The database remains the authoritative saved preference.
        }
        document.documentElement.setAttribute('data-admin-theme', theme);
        document.body.setAttribute('data-admin-theme', theme);
        document.body.classList.toggle('pd-theme-dark', theme === 'dark');
        window.dispatchEvent(new CustomEvent('pd:admin-theme-change', {
            detail: { theme: theme }
        }));
    }

    function closeSuccessModal() {
        if (!overlay) return;
        if (successTimer) {
            window.clearTimeout(successTimer);
            successTimer = null;
        }
        overlay.classList.remove('is-visible');
        document.body.style.overflow = '';

        const url = new URL(window.location.href);
        url.searchParams.delete('saved');
        window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
    }

    function openSuccessModal() {
        if (!overlay) return;
        window.setTimeout(function () {
            overlay.classList.add('is-visible');
            document.body.style.overflow = 'hidden';
            if (closeButton) closeButton.focus();

            successTimer = window.setTimeout(closeSuccessModal, 3200);
        }, 100);
    }

    if (closeButton) closeButton.addEventListener('click', closeSuccessModal);
    if (overlay) overlay.addEventListener('click', function (event) {
        if (event.target === overlay) closeSuccessModal();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && overlay && overlay.classList.contains('is-visible')) {
            closeSuccessModal();
        }
    });

    if (themeSelect) {
        persistTheme(themeSelect.value);
        themeSelect.addEventListener('change', function () {
            persistTheme(themeSelect.value);
        });
    } else {
        try {
            persistTheme(localStorage.getItem('pd.admin.theme') || 'light');
        } catch (error) {
            persistTheme('light');
        }
    }

    document.querySelectorAll('.settings-panel form').forEach(function (form) {
        form.addEventListener('submit', function () {
            form.classList.add('is-submitting');
            const button = form.querySelector('.settings-save');
            if (button) {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            }
        });
    });

    document.querySelectorAll('.settings-nav a').forEach(function (link) {
        link.addEventListener('click', function (event) {
            const target = new URL(link.href, window.location.href);
            if (target.pathname === window.location.pathname && target.search === window.location.search) {
                event.preventDefault();
            }
        });
    });

    if (saved) openSuccessModal();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>