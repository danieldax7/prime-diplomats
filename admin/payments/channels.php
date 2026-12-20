<?php
require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_admin_login();
require_permission('payments.channels.manage');

$db = db();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'create') {
                $name = trim($_POST['channel_name'] ?? '');
                $type = $_POST['channel_type'] ?? '';
                $provider = trim($_POST['provider_name'] ?? '');
                $instructions = trim($_POST['instructions'] ?? '');

                $allowedTypes = [
                    'mobile_money',
                    'bank_transfer',
                    'card',
                    'other'
                ];

                if ($name === '' || !in_array($type, $allowedTypes, true)) {
                    throw new RuntimeException('Enter a valid channel name and type.');
                }

                $stmt = $db->prepare(
                    "INSERT INTO payment_channels
                    (channel_name, channel_type, provider_name, instructions, is_active)
                    VALUES (:name, :type, :provider, :instructions, 1)"
                );

                $stmt->execute([
                    'name' => $name,
                    'type' => $type,
                    'provider' => $provider !== '' ? $provider : null,
                    'instructions' => $instructions !== '' ? $instructions : null
                ]);

                $message = 'Payment channel added successfully.';

            } elseif ($action === 'update') {
                $id = (int) ($_POST['channel_id'] ?? 0);
                $name = trim($_POST['channel_name'] ?? '');
                $type = $_POST['channel_type'] ?? '';
                $provider = trim($_POST['provider_name'] ?? '');
                $instructions = trim($_POST['instructions'] ?? '');

                $allowedTypes = [
                    'mobile_money',
                    'bank_transfer',
                    'card',
                    'other'
                ];

                if ($id < 1 || $name === '' || !in_array($type, $allowedTypes, true)) {
                    throw new RuntimeException('Invalid payment channel details.');
                }

                $stmt = $db->prepare(
                    "UPDATE payment_channels
                     SET channel_name = :name,
                         channel_type = :type,
                         provider_name = :provider,
                         instructions = :instructions
                     WHERE id = :id"
                );

                $stmt->execute([
                    'name' => $name,
                    'type' => $type,
                    'provider' => $provider !== '' ? $provider : null,
                    'instructions' => $instructions !== '' ? $instructions : null,
                    'id' => $id
                ]);

                $message = 'Payment channel updated successfully.';

            } elseif ($action === 'toggle') {
                $id = (int) ($_POST['channel_id'] ?? 0);

                if ($id < 1) {
                    throw new RuntimeException('Invalid payment channel.');
                }

                $stmt = $db->prepare(
                    "UPDATE payment_channels
                     SET is_active = IF(is_active = 1, 0, 1)
                     WHERE id = :id"
                );

                $stmt->execute(['id' => $id]);

                $message = 'Payment channel status updated.';
            }

        } catch (Throwable $e) {
            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'An error occurred while saving the payment channel.';

            error_log('Payment channel error: ' . $e->getMessage());
        }
    }
}

$stmt = $db->query(
    "SELECT * FROM payment_channels ORDER BY id DESC"
);

$channels = $stmt->fetchAll();

function channelTypeLabel(string $type): string
{
    return match ($type) {
        'mobile_money' => 'Mobile Money',
        'bank_transfer' => 'Bank Transfer',
        'card' => 'Card',
        default => 'Other'
    };
}

$pageTitle = 'Payment Channels';

require __DIR__ . '/../includes/header.php';
?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — PAYMENT CHANNELS
   Premium corporate interface — self-contained, scoped to .channels-page
   ========================================================================== */

.channels-page {
    --pc-surface:         #FFFFFF;
    --pc-surface-tint:    #F5F9FF;
    --pc-border:          #E3EAF4;
    --pc-border-strong:   #C9DBF3;
    --pc-border-hairline: #EEF2F8;

    --pc-heading:         #142B52;
    --pc-text:            #44546B;
    --pc-muted:           #7C8CA4;
    --pc-faint:           #A0AEC0;

    --pc-blue:            #1769C2;
    --pc-blue-deep:       #123B73;
    --pc-blue-soft:       #EAF2FF;
    --pc-blue-glow:       rgba(23, 105, 194, 0.07);

    --pc-green:           #159B72;
    --pc-green-soft:      #E6F7F0;
    --pc-green-deep:      #0F7A59;

    --pc-orange:          #EF941D;
    --pc-orange-soft:     #FFF3DF;
    --pc-orange-deep:     #B4690A;

    --pc-red:             #E94B61;
    --pc-red-soft:        #FFF0F2;
    --pc-red-deep:        #C62F46;

    --pc-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --pc-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --pc-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --pc-radius:          14px;
    --pc-radius-sm:       10px;

    --pc-ease:            cubic-bezier(.2, .7, .2, 1);
    --pc-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--pc-text);
    animation: pcPageEnter 520ms var(--pc-ease) both;
}

.channels-page *,
.channels-page *::before,
.channels-page *::after {
    box-sizing: border-box;
}

.channels-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes pcPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes pcFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes pcPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(23, 105, 194, .35); }
    50%      { box-shadow: 0 0 0 6px rgba(23, 105, 194, 0); }
}

@keyframes pcGuideGlow {
    0%, 100% { opacity: 0.6; transform: scale(1); }
    50%      { opacity: 1;   transform: scale(1.08); }
}


/* ---------- Page heading ---------- */

.channels-page .channels-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--pc-border);
    animation: pcFadeUp 560ms 40ms var(--pc-ease) both;
}

.channels-page .channels-heading h1 {
    margin: 0;
    color: var(--pc-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.channels-page .channels-heading p {
    margin: 10px 0 0;
    max-width: 620px;
    color: var(--pc-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.channels-page .channels-back-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid var(--pc-border);
    border-radius: var(--pc-radius-sm);
    background: var(--pc-surface);
    color: var(--pc-blue-deep);
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    flex-shrink: 0;
    transition:
        background-color 420ms var(--pc-ease-out),
        border-color 420ms var(--pc-ease-out),
        transform 420ms var(--pc-ease-out),
        box-shadow 420ms var(--pc-ease-out);
}

.channels-page .channels-back-link:hover {
    background: var(--pc-blue-soft);
    border-color: var(--pc-border-strong);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(20, 43, 82, .08);
    text-decoration: none;
}


/* ---------- Alerts ---------- */

.channels-page .channels-alert {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: var(--pc-radius-sm);
    font: 600 12.5px/1.5 'Inter', system-ui, sans-serif;
    animation: pcFadeUp 520ms var(--pc-ease) both;
}

.channels-page .channels-alert-icon {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
    border-radius: 50%;
    font-size: 13px;
    font-weight: 800;
}

.channels-page .channels-alert-success {
    border: 1px solid #CDECDD;
    background: var(--pc-green-soft);
    color: var(--pc-green-deep);
}

.channels-page .channels-alert-success .channels-alert-icon {
    background: #D3F0E0;
    color: var(--pc-green-deep);
}

.channels-page .channels-alert-danger {
    border: 1px solid #F5D5D5;
    background: var(--pc-red-soft);
    color: #A52A2A;
}

.channels-page .channels-alert-danger .channels-alert-icon {
    background: #F9DCDC;
    color: #A52A2A;
}


/* ---------- Panels ---------- */

.channels-page .channels-panel {
    margin-bottom: 20px;
    border: 1px solid var(--pc-border);
    border-radius: var(--pc-radius);
    background: var(--pc-surface);
    box-shadow: var(--pc-shadow-1);
    overflow: hidden;
    animation: pcFadeUp 600ms var(--pc-ease) both;
    transition:
        box-shadow 360ms var(--pc-ease-out),
        border-color 360ms var(--pc-ease-out);
}

.channels-page .channels-panel:hover {
    border-color: var(--pc-border-strong);
    box-shadow: var(--pc-shadow-2);
}

.channels-page .channels-panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--pc-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.channels-page .channels-panel-heading h2 {
    margin: 0;
    color: var(--pc-heading);
    font: 700 14.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.channels-page .channels-panel-heading p {
    margin: 3px 0 0;
    color: var(--pc-muted);
    font: 400 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.channels-page .channels-panel-body {
    padding: 18px 20px;
}


/* ==========================================================================
   CREATE CHANNEL — QUICK GUIDE LEFT, FORM RIGHT
   ========================================================================== */

.channels-page .channels-create-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);
    gap: 22px;
    align-items: start;
    margin-bottom: 16px;
}

.channels-page .channels-create-form {
    min-width: 0;
}

.channels-page .channels-form-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
    align-items: start;
}

.channels-page .channels-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
    width: 100%;
    max-width: 420px;
}

.channels-page .channels-field.is-full {
    grid-column: 1 / -1;
}

.channels-page .channels-field label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--pc-heading);
    font: 600 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.25px;
}

.channels-page .channels-field label i {
    font-size: 14px;
    color: var(--pc-blue);
}

.channels-page .channels-field label .req {
    color: var(--pc-red);
    font-weight: 700;
    margin-left: 2px;
}

.channels-page .channels-field input[type="text"],
.channels-page .channels-field select,
.channels-page .channels-field textarea {
    width: 100%;
    min-height: 44px;
    padding: 10px 13px;
    border: 1px solid var(--pc-border);
    border-radius: var(--pc-radius-sm);
    background: #FFFFFF;
    color: var(--pc-heading);
    font: 500 13px/1.45 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms var(--pc-ease),
        box-shadow 200ms var(--pc-ease);
}

.channels-page .channels-field textarea {
    min-height: 96px;
    max-height: 200px;
    resize: vertical;
    line-height: 1.55;
    padding: 11px 13px;
}

.channels-page .channels-field input:focus,
.channels-page .channels-field select:focus,
.channels-page .channels-field textarea:focus {
    outline: 0;
    border-color: var(--pc-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.channels-page .channels-field select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 38px;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 14px center;
    cursor: pointer;
}


/* ==========================================================================
   QUICK GUIDE
   ========================================================================== */

.channels-page .channels-guidance {
    position: relative;
    padding: 18px 18px 16px;
    border: 1px solid var(--pc-border-hairline);
    border-radius: var(--pc-radius-sm);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--pc-blue-glow) 0%, transparent 55%),
        var(--pc-surface-tint);
    min-width: 0;
    overflow: hidden;
    animation: pcFadeUp 640ms 200ms var(--pc-ease) both;
}

.channels-page .channels-guidance::before {
    content: "";
    position: absolute;
    top: -40px;
    right: -40px;
    width: 140px;
    height: 140px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(23, 105, 194, 0.10), transparent 70%);
    pointer-events: none;
    animation: pcGuideGlow 6s ease-in-out infinite;
}

.channels-page .channels-guidance > * {
    position: relative;
    z-index: 1;
}

.channels-page .channels-guidance-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 12px;
    color: var(--pc-blue);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.channels-page .channels-guidance-eyebrow::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--pc-blue);
    animation: pcPulse 2.4s var(--pc-ease) infinite;
}

.channels-page .channels-guidance h3 {
    margin: 0 0 8px;
    color: var(--pc-heading);
    font: 700 14px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.15px;
}

.channels-page .channels-guidance > p {
    margin: 0 0 14px;
    color: var(--pc-muted);
    font: 400 11.5px/1.6 'Inter', system-ui, sans-serif;
}

.channels-page .channels-guidance-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 6px;
}

.channels-page .channels-guidance-item {
    position: relative;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 8px 10px;
    border: 1px solid transparent;
    border-radius: var(--pc-radius-sm);
    background: transparent;
    color: var(--pc-text);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
    cursor: default;
    transition:
        background-color 320ms var(--pc-ease-out),
        border-color 320ms var(--pc-ease-out),
        transform 320ms var(--pc-ease-out),
        box-shadow 320ms var(--pc-ease-out);
    animation: pcFadeUp 560ms var(--pc-ease) both;
}

.channels-page .channels-guidance-item:nth-child(1) { animation-delay: 260ms; }
.channels-page .channels-guidance-item:nth-child(2) { animation-delay: 320ms; }
.channels-page .channels-guidance-item:nth-child(3) { animation-delay: 380ms; }
.channels-page .channels-guidance-item:nth-child(4) { animation-delay: 440ms; }

.channels-page .channels-guidance-item:hover {
    background: rgba(255, 255, 255, 0.7);
    border-color: var(--pc-border);
    transform: translateX(2px);
}

.channels-page .channels-guidance-item i {
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    flex: 0 0 26px;
    border-radius: 7px;
    background: var(--pc-blue-soft);
    color: var(--pc-blue);
    font-size: 15px;
    transition:
        transform 320ms var(--pc-ease-out),
        background-color 320ms var(--pc-ease-out),
        color 320ms var(--pc-ease-out),
        box-shadow 320ms var(--pc-ease-out);
}

.channels-page .channels-guidance-item:hover i {
    transform: translateY(-1px) scale(1.06);
}

.channels-page .channels-guidance-item strong {
    display: block;
    margin-bottom: 2px;
    color: var(--pc-heading);
    font: 700 11.5px/1.3 'Inter', system-ui, sans-serif;
    transition: color 320ms var(--pc-ease-out);
}

.channels-page .channels-guidance-item span {
    display: block;
    color: var(--pc-muted);
    font: 400 11px/1.4 'Inter', system-ui, sans-serif;
    transition: color 320ms var(--pc-ease-out);
}

.channels-page .channels-guidance-item.is-active {
    background: #FFFFFF;
    border-color: var(--pc-blue);
    box-shadow:
        0 1px 2px rgba(20, 43, 82, .04),
        0 6px 16px rgba(23, 105, 194, .10);
    transform: translateX(3px);
}

.channels-page .channels-guidance-item.is-active i {
    background: var(--pc-blue);
    color: #FFFFFF;
    transform: scale(1.08);
    box-shadow: 0 6px 14px rgba(23, 105, 194, .28);
    animation: pcPulse 2.4s var(--pc-ease) infinite;
}

.channels-page .channels-guidance-item.is-active strong {
    color: var(--pc-blue-deep);
}

.channels-page .channels-guidance-item.is-active span {
    color: var(--pc-text);
}


/* ---------- Form footer ---------- */

.channels-page .channels-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 14px;
    border: 1px solid var(--pc-border-hairline);
    border-radius: var(--pc-radius-sm);
    background: var(--pc-surface-tint);
    margin-top: 0;
}

.channels-page .channels-form-footer p {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    color: var(--pc-muted);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.channels-page .channels-form-footer p i {
    font-size: 14px;
    color: var(--pc-blue);
}


/* ---------- Primary button ---------- */

.channels-page .channels-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 16px;
    border: 1px solid var(--pc-blue);
    border-radius: var(--pc-radius-sm);
    background: var(--pc-blue);
    color: #FFFFFF;
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 420ms var(--pc-ease-out),
        border-color 420ms var(--pc-ease-out),
        transform 420ms var(--pc-ease-out),
        box-shadow 420ms var(--pc-ease-out);
}

.channels-page .channels-primary-btn:hover {
    background: var(--pc-blue-deep);
    border-color: var(--pc-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
}

.channels-page .channels-primary-btn:active {
    transform: translateY(0);
    box-shadow: none;
}

.channels-page .channels-primary-btn i {
    font-size: 14px;
}


/* ---------- Table ---------- */

.channels-page .channels-table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.channels-page .channels-table-wrapper::-webkit-scrollbar {
    height: 10px;
}

.channels-page .channels-table-wrapper::-webkit-scrollbar-track {
    background: #F0F3F8;
    border-radius: 6px;
}

.channels-page .channels-table-wrapper::-webkit-scrollbar-thumb {
    background: #C9D5E5;
    border-radius: 6px;
}

.channels-page .channels-table-wrapper::-webkit-scrollbar-thumb:hover {
    background: var(--pc-blue);
}

.channels-page .channels-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    table-layout: auto;
}

.channels-page .channels-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 11px 12px;
    border-bottom: 1px solid var(--pc-border);
    background: #F6F9FE;
    color: var(--pc-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
}

.channels-page .channels-table th:first-child,
.channels-page .channels-table td:first-child {
    padding-left: 20px;
}

.channels-page .channels-table th:last-child,
.channels-page .channels-table td:last-child {
    padding-right: 20px;
}

.channels-page .channels-table td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--pc-border-hairline);
    color: var(--pc-text);
    font: 400 12px/1.45 'Inter', system-ui, sans-serif;
    vertical-align: middle;
    overflow-wrap: break-word;
}

.channels-page .channels-table tbody tr {
    transition: background-color 400ms var(--pc-ease-out);
}

.channels-page .channels-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.channels-page .channels-table tbody tr:hover {
    background: #F7FAFE;
}

.channels-page .channels-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--pc-border-strong);
}

.channels-page .channels-table tbody tr:last-child td {
    border-bottom: 0;
}

.channels-page .channels-name {
    display: block;
    color: var(--pc-heading);
    font: 700 12.5px/1.35 'Inter', system-ui, sans-serif;
}

.channels-page .channels-provider {
    display: block;
    margin-top: 2px;
    color: var(--pc-muted);
    font: 500 11px/1.4 'Manrope', 'Inter', sans-serif;
}

.channels-page .channels-type {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 20px;
    background: var(--pc-blue-soft);
    color: var(--pc-blue-deep);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.channels-page .channels-type i {
    font-size: 13px;
}

.channels-page .channels-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 20px;
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.channels-page .channels-status::before {
    content: "";
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: currentColor;
}

.channels-page .channels-status.is-active {
    background: var(--pc-green-soft);
    color: var(--pc-green-deep);
}

.channels-page .channels-status.is-inactive {
    background: var(--pc-red-soft);
    color: var(--pc-red-deep);
}


/* ---------- Row actions (Edit + Toggle) ---------- */

.channels-page .channels-row-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.channels-page .channels-edit-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 34px;
    padding: 0 12px;
    border: 1px solid var(--pc-border-strong);
    border-radius: var(--pc-radius-sm);
    background: var(--pc-blue-soft);
    color: var(--pc-blue-deep);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 220ms var(--pc-ease-out),
        border-color 220ms var(--pc-ease-out),
        color 220ms var(--pc-ease-out),
        transform 220ms var(--pc-ease-out),
        box-shadow 220ms var(--pc-ease-out);
}

.channels-page .channels-edit-btn:hover {
    background: var(--pc-blue);
    border-color: var(--pc-blue);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(23, 105, 194, .18);
}

.channels-page .channels-edit-btn i {
    font-size: 13px;
}

.channels-page .channels-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 34px;
    padding: 0 12px;
    border-radius: var(--pc-radius-sm);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 220ms var(--pc-ease-out),
        border-color 220ms var(--pc-ease-out),
        color 220ms var(--pc-ease-out),
        transform 220ms var(--pc-ease-out),
        box-shadow 220ms var(--pc-ease-out);
}

.channels-page .channels-toggle-btn.is-deactivate {
    border: 1px solid #F5D5D5;
    background: var(--pc-red-soft);
    color: var(--pc-red-deep);
}

.channels-page .channels-toggle-btn.is-deactivate:hover {
    background: var(--pc-red);
    border-color: var(--pc-red);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(233, 75, 97, .22);
}

.channels-page .channels-toggle-btn.is-activate {
    border: 1px solid #CDECDD;
    background: var(--pc-green-soft);
    color: var(--pc-green-deep);
}

.channels-page .channels-toggle-btn.is-activate:hover {
    background: var(--pc-green);
    border-color: var(--pc-green);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(21, 155, 114, .22);
}

.channels-page .channels-toggle-btn i {
    font-size: 13px;
}


/* ---------- Empty state ---------- */

.channels-page .channels-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 56px 24px;
    background: var(--pc-surface-tint);
    text-align: center;
}

.channels-page .channels-empty-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--pc-orange-soft);
    color: var(--pc-orange-deep);
    font-size: 24px;
}

.channels-page .channels-empty h3 {
    margin: 0;
    color: var(--pc-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
}

.channels-page .channels-empty p {
    max-width: 420px;
    margin: 0;
    color: var(--pc-muted);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}


/* ==========================================================================
   EDIT MODAL (rendered at body level, outside .channels-page)
   ========================================================================== */

.channels-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: none;
    place-items: center;
    padding: 20px;
    background: rgba(20, 43, 82, 0.45);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
    animation: pcFadeIn 280ms cubic-bezier(.22, 1, .36, 1) both;
}

.channels-modal-backdrop.is-open {
    display: grid;
}

@keyframes pcFadeIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}

.channels-modal {
    width: 100%;
    max-width: 560px;
    max-height: calc(100vh - 40px);
    overflow-y: auto;
    overscroll-behavior: contain;
    border: 1px solid #E3EAF4;
    border-radius: 14px;
    background: #FFFFFF;
    box-shadow:
        0 8px 24px rgba(20, 43, 82, .14),
        0 32px 64px rgba(20, 43, 82, .16);
    animation: pcModalEnter 380ms cubic-bezier(.22, 1, .36, 1) both;
}

@keyframes pcModalEnter {
    from { opacity: 0; transform: translateY(24px) scale(0.94); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.channels-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 22px;
    border-bottom: 1px solid #EEF2F8;
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.channels-modal-header h2 {
    margin: 0;
    color: #142B52;
    font: 700 15px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.channels-modal-header p {
    margin: 3px 0 0;
    color: #7C8CA4;
    font: 400 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.channels-modal-close {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border: 1px solid #E3EAF4;
    border-radius: 10px;
    background: #FFFFFF;
    color: #7C8CA4;
    font-size: 20px;
    cursor: pointer;
    transition:
        background-color 280ms cubic-bezier(.22, 1, .36, 1),
        border-color 280ms cubic-bezier(.22, 1, .36, 1),
        color 280ms cubic-bezier(.22, 1, .36, 1),
        transform 320ms cubic-bezier(.22, 1, .36, 1),
        box-shadow 280ms cubic-bezier(.22, 1, .36, 1);
}

.channels-modal-close:hover {
    background: #FFF0F2;
    border-color: #F5D5D5;
    color: #C62F46;
    transform: rotate(90deg) scale(1.06);
    box-shadow: 0 4px 12px rgba(233, 75, 97, .18);
}

.channels-modal-close:active {
    transform: rotate(90deg) scale(0.96);
}

.channels-modal-close:focus-visible {
    outline: 2px solid #1769C2;
    outline-offset: 2px;
}

.channels-modal-close i {
    font-size: 20px;
    line-height: 1;
}

.channels-modal-body {
    padding: 20px 22px 22px;
}

.channels-modal-body .channels-form-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
    align-items: start;
}

.channels-modal-body .channels-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
    width: 100%;
    max-width: none;
}

.channels-modal-body .channels-field label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #142B52;
    font: 600 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.25px;
}

.channels-modal-body .channels-field label i {
    font-size: 14px;
    color: #1769C2;
}

.channels-modal-body .channels-field label .req {
    color: #E94B61;
    font-weight: 700;
    margin-left: 2px;
}

.channels-modal-body .channels-field input[type="text"],
.channels-modal-body .channels-field select,
.channels-modal-body .channels-field textarea {
    width: 100%;
    min-height: 44px;
    padding: 10px 13px;
    border: 1px solid #E3EAF4;
    border-radius: 10px;
    background: #FFFFFF;
    color: #142B52;
    font: 500 13px/1.45 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms cubic-bezier(.2, .7, .2, 1),
        box-shadow 200ms cubic-bezier(.2, .7, .2, 1);
}

.channels-modal-body .channels-field textarea {
    min-height: 120px;
    max-height: 240px;
    resize: vertical;
    line-height: 1.55;
    padding: 11px 13px;
}

.channels-modal-body .channels-field input:focus,
.channels-modal-body .channels-field select:focus,
.channels-modal-body .channels-field textarea:focus {
    outline: 0;
    border-color: #1769C2;
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.channels-modal-body .channels-field select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 38px;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 14px center;
    cursor: pointer;
}

.channels-modal-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 22px;
    border-top: 1px solid #EEF2F8;
    background: #F5F9FF;
}

.channels-modal-cancel {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 38px;
    padding: 0 16px;
    border: 1px solid #E3EAF4;
    border-radius: 10px;
    background: #FFFFFF;
    color: #123B73;
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 220ms cubic-bezier(.22, 1, .36, 1),
        border-color 220ms cubic-bezier(.22, 1, .36, 1),
        transform 220ms cubic-bezier(.22, 1, .36, 1);
}

.channels-modal-cancel:hover {
    background: #EAF2FF;
    border-color: #C9DBF3;
    transform: translateY(-2px);
}

.channels-modal-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 16px;
    border: 1px solid #1769C2;
    border-radius: 10px;
    background: #1769C2;
    color: #FFFFFF;
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 420ms cubic-bezier(.22, 1, .36, 1),
        border-color 420ms cubic-bezier(.22, 1, .36, 1),
        transform 420ms cubic-bezier(.22, 1, .36, 1),
        box-shadow 420ms cubic-bezier(.22, 1, .36, 1);
}

.channels-modal-save:hover {
    background: #123B73;
    border-color: #123B73;
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
}

.channels-modal-save:active {
    transform: translateY(0);
    box-shadow: none;
}

.channels-modal-save i {
    font-size: 14px;
}


/* ---------- Responsive ---------- */

@media (max-width: 1000px) {
    .channels-page .channels-create-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 900px) {
    .channels-page .channels-heading {
        flex-direction: column;
        gap: 14px;
    }

    .channels-page .channels-heading h1 {
        font-size: 22px;
    }
}

@media (max-width: 800px) {
    .channels-page {
        padding: 18px 0 40px;
    }

    .channels-page .channels-panel-heading {
        padding: 14px 16px;
    }

    .channels-page .channels-panel-body {
        padding: 14px 16px;
    }

    .channels-page .channels-form-grid {
        grid-template-columns: 1fr;
    }

    .channels-page .channels-field {
        max-width: none;
    }

    .channels-page .channels-form-footer {
        flex-direction: column;
        align-items: stretch;
    }

    .channels-page .channels-primary-btn {
        width: 100%;
    }

    .channels-page .channels-table-wrapper {
        overflow-x: visible;
    }

    .channels-page .channels-table,
    .channels-page .channels-table tbody,
    .channels-page .channels-table tr,
    .channels-page .channels-table td {
        display: block;
        width: 100%;
    }

    .channels-page .channels-table {
        table-layout: auto;
    }

    .channels-page .channels-table thead {
        display: none;
    }

    .channels-page .channels-table tbody {
        padding: 14px 16px;
    }

    .channels-page .channels-table tbody tr {
        margin-bottom: 14px;
        padding: 6px 16px;
        border: 1px solid var(--pc-border);
        border-radius: 12px;
        background: #FFFFFF;
        box-shadow: var(--pc-shadow-1);
    }

    .channels-page .channels-table tbody tr:last-child {
        margin-bottom: 0;
    }

    .channels-page .channels-table tbody tr:nth-child(even) {
        background: #FFFFFF;
    }

    .channels-page .channels-table tbody tr:hover {
        background: #FFFFFF;
    }

    .channels-page .channels-table tbody tr:hover td:first-child {
        box-shadow: none;
    }

    .channels-page .channels-table td,
    .channels-page .channels-table td:first-child,
    .channels-page .channels-table td:last-child {
        display: grid;
        grid-template-columns: minmax(90px, 30%) minmax(0, 1fr);
        gap: 10px;
        align-items: flex-start;
        padding: 12px 0;
        padding-left: 0;
        padding-right: 0;
        border-bottom: 1px solid var(--pc-border-hairline);
        font-size: 12px;
    }

    .channels-page .channels-table td:last-child {
        border-bottom: 0;
    }

    .channels-page .channels-table td::before {
        content: attr(data-label);
        color: var(--pc-muted);
        font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        padding-top: 2px;
    }

    .channels-page .channels-row-actions {
        flex-direction: row;
        flex-wrap: wrap;
    }

    .channels-modal {
        max-width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .channels-page *,
    .channels-page *::before,
    .channels-page *::after,
    .channels-modal-backdrop *,
    .channels-modal-backdrop *::before,
    .channels-modal-backdrop *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="channels-page">

    <!-- PAGE HEADING -->

    <section class="channels-heading">

        <div>
            <h1>Payment Channels</h1>
            <p>
                Manage available payment methods, provider details and
                participant-facing instructions.
            </p>
        </div>

        <a class="channels-back-link" href="../index.php">
            <i class="bx bx-left-arrow-alt" aria-hidden="true"></i>
            Back to Payments
        </a>

    </section>


    <!-- ALERTS -->

    <?php if ($message): ?>
        <div class="channels-alert channels-alert-success">
            <span class="channels-alert-icon" aria-hidden="true">
                <i class="bx bx-check"></i>
            </span>
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="channels-alert channels-alert-danger">
            <span class="channels-alert-icon" aria-hidden="true">
                <i class="bx bx-error"></i>
            </span>
            <?= e($error) ?>
        </div>
    <?php endif; ?>


    <!-- ADD CHANNEL PANEL -->

    <section class="channels-panel">

        <div class="channels-panel-heading">
            <div>
                <h2>Add Payment Channel</h2>
                <p>Register a new payment method participants can use.</p>
            </div>
        </div>

        <div class="channels-panel-body">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create">

                <div class="channels-create-grid">

                    <!-- Left: Guidance panel -->

                    <aside class="channels-guidance">

                        <div class="channels-guidance-eyebrow">Quick Guide</div>

                        <h3>Payment Channel Types</h3>

                        <p>
                            Choose the category that best describes how participants
                            will submit payments. The active type is highlighted
                            below as you select it.
                        </p>

                        <ul class="channels-guidance-list">

                            <li class="channels-guidance-item" data-type="mobile_money">
                                <i class="bx bx-mobile" aria-hidden="true"></i>
                                <div>
                                    <strong>Mobile Money</strong>
                                    <span>M-Pesa, Airtel Money, Tigo Pesa and similar wallets.</span>
                                </div>
                            </li>

                            <li class="channels-guidance-item" data-type="bank_transfer">
                                <i class="bx bx-building" aria-hidden="true"></i>
                                <div>
                                    <strong>Bank Transfer</strong>
                                    <span>Direct deposits or online transfers to a bank account.</span>
                                </div>
                            </li>

                            <li class="channels-guidance-item" data-type="card">
                                <i class="bx bx-credit-card" aria-hidden="true"></i>
                                <div>
                                    <strong>Card</strong>
                                    <span>Visa, Mastercard or other card-based gateways.</span>
                                </div>
                            </li>

                            <li class="channels-guidance-item" data-type="other">
                                <i class="bx bx-dots-horizontal-rounded" aria-hidden="true"></i>
                                <div>
                                    <strong>Other</strong>
                                    <span>Any payment method that does not fit the categories above.</span>
                                </div>
                            </li>

                        </ul>

                    </aside>

                    <!-- Right: Form fields -->

                    <div class="channels-create-form">

                        <div class="channels-form-grid">

                            <div class="channels-field">
                                <label for="channelName">
                                    <i class="bx bxs-credit-card" aria-hidden="true"></i>
                                    Channel Name <span class="req">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="channelName"
                                    name="channel_name"
                                    placeholder="e.g. M-Pesa"
                                    required
                                >
                            </div>

                            <div class="channels-field">
                                <label for="channelType">
                                    <i class="bx bxs-category" aria-hidden="true"></i>
                                    Channel Type <span class="req">*</span>
                                </label>
                                <select id="channelType" name="channel_type" required>
                                    <option value="">Select type</option>
                                    <option value="mobile_money">Mobile Money</option>
                                    <option value="bank_transfer">Bank Transfer</option>
                                    <option value="card">Card</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>

                            <div class="channels-field is-full">
                                <label for="providerName">
                                    <i class="bx bxs-buildings" aria-hidden="true"></i>
                                    Provider Name
                                </label>
                                <input
                                    type="text"
                                    id="providerName"
                                    name="provider_name"
                                    placeholder="e.g. Vodacom, Airtel, Bank name"
                                >
                            </div>

                            <div class="channels-field is-full">
                                <label for="instructions">
                                    <i class="bx bxs-info-circle" aria-hidden="true"></i>
                                    Payment Instructions
                                </label>
                                <textarea
                                    id="instructions"
                                    name="instructions"
                                    placeholder="Enter payment instructions for participants..."
                                ></textarea>
                            </div>

                        </div>

                    </div>

                </div>

                <div class="channels-form-footer">
                    <p>
                        <i class="bx bxs-info-circle" aria-hidden="true"></i>
                        New channels are active immediately after saving.
                    </p>

                    <button type="submit" class="channels-primary-btn">
                        <i class="bx bx-plus" aria-hidden="true"></i>
                        Add Payment Channel
                    </button>
                </div>

            </form>

        </div>

    </section>


    <!-- EXISTING CHANNELS PANEL -->

    <section class="channels-panel">

        <div class="channels-panel-heading">
            <div>
                <h2>Existing Payment Channels</h2>
                <p>Update details or toggle availability for each channel.</p>
            </div>
        </div>

        <?php if (!$channels): ?>

            <div class="channels-empty">

                <div class="channels-empty-icon" aria-hidden="true">
                    <i class="bx bx-credit-card"></i>
                </div>

                <h3>No payment channels yet</h3>

                <p>
                    Add your first payment channel above so participants can
                    submit payment evidence.
                </p>

            </div>

        <?php else: ?>

            <div class="channels-table-wrapper">

                <table class="channels-table">

                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($channels as $channel): ?>

                            <?php
                            $type = (string) ($channel['channel_type'] ?? 'other');
                            $isActive = ((int) $channel['is_active']) === 1;

                            $typeIcon = match ($type) {
                                'mobile_money'  => 'bx-mobile',
                                'bank_transfer' => 'bx-building',
                                'card'          => 'bx-credit-card',
                                default         => 'bx-credit-card',
                            };
                            ?>

                            <tr>

                                <td data-label="Channel">
                                    <span class="channels-name">
                                        <?= e($channel['channel_name']) ?>
                                    </span>
                                    <?php if (!empty($channel['provider_name'])): ?>
                                        <span class="channels-provider">
                                            <?= e($channel['provider_name']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td data-label="Type">
                                    <span class="channels-type">
                                        <i class="bx <?= e($typeIcon) ?>" aria-hidden="true"></i>
                                        <?= e(channelTypeLabel($type)) ?>
                                    </span>
                                </td>

                                <td data-label="Status">
                                    <span class="channels-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>

                                <td data-label="Action">
                                    <div class="channels-row-actions">

                                        <button
                                            type="button"
                                            class="channels-edit-btn"
                                            data-channel-id="<?= (int) $channel['id'] ?>"
                                            data-channel-name="<?= e($channel['channel_name']) ?>"
                                            data-channel-type="<?= e($type) ?>"
                                            data-provider-name="<?= e($channel['provider_name'] ?? '') ?>"
                                            data-instructions="<?= e($channel['instructions'] ?? '') ?>"
                                        >
                                            <i class="bx bx-edit" aria-hidden="true"></i>
                                            Edit
                                        </button>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="channel_id"
                                                   value="<?= (int) $channel['id'] ?>">

                                            <button
                                                type="submit"
                                                class="channels-toggle-btn <?= $isActive ? 'is-deactivate' : 'is-activate' ?>"
                                            >
                                                <i class="bx <?= $isActive ? 'bx-hide' : 'bx-show' ?>" aria-hidden="true"></i>
                                                <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</div>


<!-- ==========================================================================
     EDIT MODAL — placed at body level so it's never clipped by layout containers
     ========================================================================== -->

<div class="channels-modal-backdrop" id="channelsEditModal" aria-hidden="true">

    <div class="channels-modal" role="dialog" aria-modal="true" aria-labelledby="channelsEditTitle">

        <div class="channels-modal-header">
            <div>
                <h2 id="channelsEditTitle">Edit Payment Channel</h2>
                <p>Update the channel details below.</p>
            </div>

            <button type="button" class="channels-modal-close" id="channelsEditClose" aria-label="Close edit dialog">
                <i class="bx bx-x" aria-hidden="true"></i>
            </button>
        </div>

        <form method="POST" id="channelsEditForm">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="channel_id" id="editChannelId" value="">

            <div class="channels-modal-body">

                <div class="channels-form-grid">

                    <div class="channels-field">
                        <label for="editChannelName">
                            <i class="bx bxs-credit-card" aria-hidden="true"></i>
                            Channel Name <span class="req">*</span>
                        </label>
                        <input type="text" id="editChannelName" name="channel_name" required>
                    </div>

                    <div class="channels-field">
                        <label for="editChannelType">
                            <i class="bx bxs-category" aria-hidden="true"></i>
                            Channel Type <span class="req">*</span>
                        </label>
                        <select id="editChannelType" name="channel_type" required>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                            <option value="other">Other</option>
                        </select>
                    </div>

                    <div class="channels-field is-full">
                        <label for="editProviderName">
                            <i class="bx bxs-buildings" aria-hidden="true"></i>
                            Provider Name
                        </label>
                        <input type="text" id="editProviderName" name="provider_name">
                    </div>

                    <div class="channels-field is-full">
                        <label for="editInstructions">
                            <i class="bx bxs-info-circle" aria-hidden="true"></i>
                            Payment Instructions
                        </label>
                        <textarea id="editInstructions" name="instructions"></textarea>
                    </div>

                </div>

            </div>

            <div class="channels-modal-footer">
                <button type="button" class="channels-modal-cancel" id="channelsEditCancel">
                    Cancel
                </button>

                <button type="submit" class="channels-modal-save">
                    <i class="bx bx-save" aria-hidden="true"></i>
                    Save Changes
                </button>
            </div>

        </form>

    </div>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ------------------------------------------------------------------
       1. Quick Guide → active highlight synced with Channel Type select
       ------------------------------------------------------------------ */
    var typeSelect = document.getElementById('channelType');
    var guideItems = document.querySelectorAll('.channels-guidance-item');

    if (typeSelect && guideItems.length) {

        function syncActive() {
            var current = typeSelect.value;

            guideItems.forEach(function (item) {
                if (item.dataset.type === current) {
                    item.classList.add('is-active');
                } else {
                    item.classList.remove('is-active');
                }
            });
        }

        typeSelect.addEventListener('change', syncActive);
        syncActive();
    }

    /* ------------------------------------------------------------------
       2. Edit modal — opens on Edit button, populates form, closes cleanly
       ------------------------------------------------------------------ */
    var modal = document.getElementById('channelsEditModal');
    var editForm = document.getElementById('channelsEditForm');
    var editClose = document.getElementById('channelsEditClose');
    var editCancel = document.getElementById('channelsEditCancel');

    var fieldId = document.getElementById('editChannelId');
    var fieldName = document.getElementById('editChannelName');
    var fieldType = document.getElementById('editChannelType');
    var fieldProvider = document.getElementById('editProviderName');
    var fieldInstructions = document.getElementById('editInstructions');

    if (modal && editForm && fieldId && fieldName && fieldType) {

        function openModal(btn) {
            fieldId.value = btn.dataset.channelId || '';
            fieldName.value = btn.dataset.channelName || '';
            fieldType.value = btn.dataset.channelType || 'other';
            if (fieldProvider) fieldProvider.value = btn.dataset.providerName || '';
            if (fieldInstructions) fieldInstructions.value = btn.dataset.instructions || '';

            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            window.setTimeout(function () {
                fieldName.focus();
            }, 380);
        }

        function closeModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        document.querySelectorAll('.channels-edit-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(btn);
            });
        });

        if (editClose) editClose.addEventListener('click', closeModal);
        if (editCancel) editCancel.addEventListener('click', closeModal);

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                closeModal();
            }
        });
    }

});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>