<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../app/models/Registration.php';

require_permission('registrations.view');

$admin = $_SESSION['admin'];

$pdo = db();

$sql = "
    SELECT
        r.id,
        r.registration_code,
        r.registration_type,
        r.group_name,
        r.registered_at,
        r.status,
        COALESCE(
            NULLIF(r.group_name, ''),
            p.full_name,
            r.registration_code
        ) AS participant_name
    FROM registrations r
    LEFT JOIN registration_participants rp
        ON rp.registration_id = r.id
        AND rp.is_primary = 1
    LEFT JOIN participants p
        ON p.id = rp.participant_id
    ORDER BY r.registered_at DESC, r.id DESC
";

$stmt = $pdo->query($sql);
$registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalRegistrations = count($registrations);

$statusCounts = [
    'pending_payment' => 0,
    'payment_submitted' => 0,
    'paid' => 0,
    'invitation_sent' => 0,
    'cancelled' => 0
];

foreach ($registrations as $registration) {
    $status = $registration['status'] ?? '';

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
}

$statusLabels = [
    'pending_payment' => 'Pending Payment',
    'payment_submitted' => 'Payment Submitted',
    'paid' => 'Paid',
    'invitation_sent' => 'Invitation Sent',
    'cancelled' => 'Cancelled'
];

$statusBadgeClasses = [
    'pending_payment' => 'pd-badge-warning',
    'payment_submitted' => 'pd-badge-info',
    'paid' => 'pd-badge-success',
    'invitation_sent' => 'pd-badge-success',
    'cancelled' => 'pd-badge-danger'
];

$pageTitle = 'Registrations';

require __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — REGISTRATION MANAGEMENT
   Premium corporate interface — self-contained, scoped to .registrations-page
   ========================================================================== */

.registrations-page {
    --rg-surface:         #FFFFFF;
    --rg-surface-tint:    #F5F9FF;
    --rg-border:          #E3EAF4;
    --rg-border-strong:   #C9DBF3;
    --rg-border-hairline: #EEF2F8;

    --rg-heading:         #142B52;
    --rg-text:            #44546B;
    --rg-muted:           #7C8CA4;
    --rg-faint:           #A0AEC0;

    --rg-blue:            #1769C2;
    --rg-blue-deep:       #123B73;
    --rg-blue-soft:       #EAF2FF;
    --rg-blue-glow:       rgba(23, 105, 194, 0.07);

    --rg-green:           #159B72;
    --rg-green-soft:      #E6F7F0;
    --rg-green-deep:      #0F7A59;

    --rg-orange:          #EF941D;
    --rg-orange-soft:     #FFF3DF;
    --rg-orange-deep:     #B4690A;

    --rg-red:             #E94B61;
    --rg-red-soft:        #FFF0F2;
    --rg-red-deep:        #C62F46;

    --rg-purple:          #6B47C2;
    --rg-purple-soft:     #F0EAFF;

    --rg-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --rg-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --rg-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --rg-radius:          14px;
    --rg-radius-sm:       10px;

    --rg-ease:            cubic-bezier(.2, .7, .2, 1);
    --rg-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--rg-text);
    animation: rgPageEnter 520ms var(--rg-ease) both;
}

.registrations-page *,
.registrations-page *::before,
.registrations-page *::after {
    box-sizing: border-box;
}

.registrations-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes rgPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes rgFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes rgPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(239, 148, 29, .4); }
    50%      { box-shadow: 0 0 0 6px rgba(239, 148, 29, 0); }
}


/* ---------- Page heading ---------- */

.registrations-page .registration-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--rg-border);
    animation: rgFadeUp 560ms 40ms var(--rg-ease) both;
}

.registrations-page .registration-heading .page-title {
    margin: 0;
    color: var(--rg-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.registrations-page .registration-heading .page-description {
    margin: 10px 0 0;
    max-width: 620px;
    color: var(--rg-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.registrations-page .registration-heading-info {
    display: flex;
    align-items: center;
    flex-shrink: 0;
}

.registrations-page .pd-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 20px;
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.registrations-page .pd-badge::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.registrations-page .pd-badge-info {
    background: var(--rg-blue-soft);
    color: var(--rg-blue-deep);
}

.registrations-page .pd-badge-warning {
    background: var(--rg-orange-soft);
    color: var(--rg-orange-deep);
}

.registrations-page .pd-badge-success {
    background: var(--rg-green-soft);
    color: var(--rg-green-deep);
}

.registrations-page .pd-badge-danger {
    background: var(--rg-red-soft);
    color: var(--rg-red-deep);
}


/* ---------- Stats ---------- */

.registrations-page .registration-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.registrations-page .registration-stat-card {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 20px 20px 18px;
    border: 1px solid var(--rg-border);
    border-radius: var(--rg-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--rg-blue-glow) 0%, transparent 55%),
        var(--rg-surface);
    box-shadow: var(--rg-shadow-1);
    transition:
        transform 460ms var(--rg-ease-out),
        box-shadow 460ms var(--rg-ease-out),
        border-color 460ms var(--rg-ease-out);
    animation: rgFadeUp 600ms var(--rg-ease) both;
    will-change: transform, box-shadow;
}

.registrations-page .registration-stat-card:nth-child(1) { animation-delay: 100ms; }
.registrations-page .registration-stat-card:nth-child(2) { animation-delay: 140ms; }
.registrations-page .registration-stat-card:nth-child(3) { animation-delay: 180ms; }
.registrations-page .registration-stat-card:nth-child(4) { animation-delay: 220ms; }

.registrations-page .registration-stat-card:hover {
    transform: translateY(-5px) scale(1.01);
    border-color: var(--rg-border-strong);
    box-shadow: var(--rg-shadow-lift);
}

.registrations-page .registration-stat-icon {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    display: grid;
    place-items: center;
    margin-bottom: 14px;
    border-radius: 11px;
    font-size: 20px;
    font-weight: 800;
    transition:
        transform 460ms var(--rg-ease-out),
        box-shadow 460ms var(--rg-ease-out);
}

.registrations-page .registration-stat-card:hover .registration-stat-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.registrations-page .registration-icon-blue {
    background: var(--rg-blue-soft);
    color: var(--rg-blue);
}

.registrations-page .registration-icon-orange {
    background: var(--rg-orange-soft);
    color: var(--rg-orange-deep);
}

.registrations-page .registration-icon-green {
    background: var(--rg-green-soft);
    color: var(--rg-green-deep);
}

.registrations-page .registration-icon-purple {
    background: var(--rg-purple-soft);
    color: var(--rg-purple);
}

.registrations-page .stat-label {
    color: var(--rg-muted);
    font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    margin-bottom: 6px;
    transition: color 460ms var(--rg-ease-out);
}

.registrations-page .stat-value {
    color: var(--rg-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
    transition:
        color 460ms var(--rg-ease-out),
        transform 460ms var(--rg-ease-out);
}

.registrations-page .registration-stat-card:hover .stat-value {
    color: var(--rg-blue);
    transform: translateX(2px);
}

.registrations-page .registration-stat-card:hover .stat-label {
    color: var(--rg-heading);
}

.registrations-page .registration-stat-card .page-description {
    margin: 6px 0 0;
    color: var(--rg-muted);
    font: 400 11.5px/1.45 'Inter', system-ui, sans-serif;
}


/* ---------- List panel ---------- */

.registrations-page .registration-list-card {
    width: 100%;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--rg-border);
    border-radius: var(--rg-radius);
    background: var(--rg-surface);
    box-shadow: var(--rg-shadow-1);
    animation: rgFadeUp 600ms var(--rg-ease) both;
    transition:
        box-shadow 360ms var(--rg-ease-out),
        border-color 360ms var(--rg-ease-out);
}

.registrations-page .registration-list-card:hover {
    border-color: var(--rg-border-strong);
    box-shadow: var(--rg-shadow-2);
}

.registrations-page .registration-list-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--rg-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.registrations-page .registration-list-header .pd-card-title {
    margin: 0;
    color: var(--rg-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.registrations-page .registration-list-header .page-description {
    margin: 4px 0 0;
    color: var(--rg-muted);
    font: 400 12px/1.55 'Inter', system-ui, sans-serif;
}

.registrations-page .registration-total-label {
    display: inline-flex;
    align-items: center;
    padding: 7px 13px;
    border: 1px solid var(--rg-border-strong);
    border-radius: 20px;
    background: var(--rg-blue-soft);
    color: var(--rg-blue-deep);
    font: 700 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgba(20, 43, 82, .04);
}


/* ---------- Toolbar ---------- */

.registrations-page .registration-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 24px;
    border-bottom: 1px solid var(--rg-border-hairline);
}

.registrations-page .registration-search {
    position: relative;
    flex: 1;
    max-width: 520px;
    min-width: 0;
}

.registrations-page .registration-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 16px;
    height: 16px;
    color: var(--rg-muted);
    pointer-events: none;
}

.registrations-page .registration-search input {
    width: 100%;
    min-height: 38px;
    padding: 7px 12px 7px 36px;
    border: 1px solid var(--rg-border);
    border-radius: var(--rg-radius-sm);
    background: #FFFFFF;
    color: var(--rg-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms var(--rg-ease),
        box-shadow 200ms var(--rg-ease);
}

.registrations-page .registration-search input::placeholder {
    color: var(--rg-faint);
}

.registrations-page .registration-search input:focus {
    outline: 0;
    border-color: var(--rg-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.registrations-page .registration-filter {
    width: 220px;
    flex-shrink: 0;
}

.registrations-page .registration-filter select {
    width: 100%;
    min-height: 38px;
    padding: 7px 34px 7px 12px;
    border: 1px solid var(--rg-border);
    border-radius: var(--rg-radius-sm);
    background: #FFFFFF;
    color: var(--rg-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
    transition:
        border-color 200ms var(--rg-ease),
        box-shadow 200ms var(--rg-ease);
}

.registrations-page .registration-filter select:focus {
    outline: 0;
    border-color: var(--rg-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}


/* ---------- Table ---------- */

.registrations-page .registration-table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.registrations-page .registration-table-wrapper::-webkit-scrollbar {
    height: 10px;
}

.registrations-page .registration-table-wrapper::-webkit-scrollbar-track {
    background: #F0F3F8;
    border-radius: 6px;
}

.registrations-page .registration-table-wrapper::-webkit-scrollbar-thumb {
    background: #C9D5E5;
    border-radius: 6px;
}

.registrations-page .registration-table-wrapper::-webkit-scrollbar-thumb:hover {
    background: var(--rg-blue);
}

.registrations-page .registration-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    table-layout: auto;
}

.registrations-page .registration-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 11px 12px;
    border-bottom: 1px solid var(--rg-border);
    background: #F6F9FE;
    color: var(--rg-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
}

.registrations-page .registration-table th:first-child,
.registrations-page .registration-table td:first-child {
    padding-left: 24px;
}

.registrations-page .registration-table th:last-child,
.registrations-page .registration-table td:last-child {
    padding-right: 24px;
}

.registrations-page .registration-table td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--rg-border-hairline);
    color: var(--rg-text);
    font: 400 12.5px/1.45 'Inter', system-ui, sans-serif;
    vertical-align: middle;
    overflow-wrap: break-word;
}

.registrations-page .registration-table tbody tr {
    transition: background-color 400ms var(--rg-ease-out);
}

.registrations-page .registration-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.registrations-page .registration-table tbody tr:hover {
    background: #F7FAFE;
}

.registrations-page .registration-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--rg-border-strong);
}

.registrations-page .registration-table tbody tr:last-child td {
    border-bottom: 0;
}

.registrations-page .registration-participant-name {
    color: var(--rg-heading);
    font-weight: 700;
    font-size: 12.5px;
}

.registrations-page .registration-code {
    color: var(--rg-blue);
    font-weight: 600;
    font-size: 11.5px;
    font-family: 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
}

.registrations-page .registration-action-heading,
.registrations-page .registration-action-cell {
    text-align: right !important;
}

.registrations-page .registration-view-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 34px;
    padding: 0 13px;
    border: 1px solid var(--rg-blue);
    border-radius: var(--rg-radius-sm);
    background: var(--rg-blue);
    color: #FFFFFF;
    font: 700 11px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 420ms var(--rg-ease-out),
        border-color 420ms var(--rg-ease-out),
        transform 420ms var(--rg-ease-out),
        box-shadow 420ms var(--rg-ease-out);
}

.registrations-page .registration-view-button:hover {
    background: var(--rg-blue-deep);
    border-color: var(--rg-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
    text-decoration: none;
}

.registrations-page .registration-view-button:active {
    transform: translateY(0);
    box-shadow: none;
}


/* ---------- Empty / No results ---------- */

.registrations-page .registration-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 56px 24px;
    border-top: 1px solid var(--rg-border-hairline);
    background: var(--rg-surface-tint);
    text-align: center;
}

.registrations-page .registration-empty-icon {
    width: 56px;
    height: 56px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--rg-blue-soft);
    color: var(--rg-blue);
    font-size: 26px;
}

.registrations-page .registration-empty h3 {
    margin: 0;
    color: var(--rg-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
}

.registrations-page .registration-empty p {
    max-width: 440px;
    margin: 0;
    color: var(--rg-muted);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}

.registrations-page .registration-no-results {
    padding: 30px 24px;
    border-top: 1px solid var(--rg-border-hairline);
    text-align: center;
    color: var(--rg-muted);
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
}

.registrations-page .registration-no-results[hidden] {
    display: none;
}


/* ---------- Responsive ---------- */

@media (max-width: 1150px) {
    .registrations-page .registration-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .registrations-page .registration-heading {
        flex-direction: column;
        gap: 14px;
    }

    .registrations-page .registration-heading .page-title {
        font-size: 22px;
    }

    .registrations-page .registration-toolbar {
        flex-direction: column;
        align-items: stretch;
        padding: 14px 16px;
    }

    .registrations-page .registration-search {
        max-width: none;
    }

    .registrations-page .registration-filter {
        width: 100%;
    }

    .registrations-page .registration-list-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 16px;
    }
}

@media (max-width: 800px) {
    .registrations-page {
        padding: 18px 0 40px;
    }

    .registrations-page .registration-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .registrations-page .registration-stat-card {
        padding: 16px;
    }

    .registrations-page .registration-table-wrapper {
        overflow-x: visible;
    }

    .registrations-page .registration-table,
    .registrations-page .registration-table tbody,
    .registrations-page .registration-table tr,
    .registrations-page .registration-table td {
        display: block;
        width: 100%;
    }

    .registrations-page .registration-table {
        table-layout: auto;
    }

    .registrations-page .registration-table thead {
        display: none;
    }

    .registrations-page .registration-table tbody {
        padding: 14px;
    }

    .registrations-page .registration-table tbody tr {
        margin-bottom: 14px;
        padding: 6px 16px;
        border: 1px solid var(--rg-border);
        border-radius: 12px;
        background: #FFFFFF;
        box-shadow: var(--rg-shadow-1);
    }

    .registrations-page .registration-table tbody tr:last-child {
        margin-bottom: 0;
    }

    .registrations-page .registration-table tbody tr:nth-child(even) {
        background: #FFFFFF;
    }

    .registrations-page .registration-table tbody tr:hover {
        background: #FFFFFF;
    }

    .registrations-page .registration-table tbody tr:hover td:first-child {
        box-shadow: none;
    }

    .registrations-page .registration-table td,
    .registrations-page .registration-table td:first-child,
    .registrations-page .registration-table td:last-child {
        display: grid;
        grid-template-columns: minmax(110px, 38%) minmax(0, 1fr);
        gap: 12px;
        align-items: flex-start;
        padding: 12px 0;
        padding-left: 0;
        padding-right: 0;
        border-bottom: 1px solid var(--rg-border-hairline);
        font-size: 12px;
    }

    .registrations-page .registration-table td:last-child {
        border-bottom: 0;
    }

    .registrations-page .registration-table td::before {
        content: attr(data-label);
        color: var(--rg-muted);
        font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
        letter-spacing: 0.4px;
        text-transform: uppercase;
    }

    .registrations-page .registration-action-cell {
        justify-items: start;
    }
}

@media (prefers-reduced-motion: reduce) {
    .registrations-page *,
    .registrations-page *::before,
    .registrations-page *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="registrations-page">

    <!-- PAGE HEADING -->

    <section class="registration-heading">

        <div>
            <h1 class="page-title">Registration Management</h1>
            <p class="page-description">
                View and manage participant registrations across PRIME DIPLOMATS training programmes.
            </p>
        </div>

        <div class="registration-heading-info">
            <span class="pd-badge pd-badge-info">
                <?= e(ucwords(str_replace('_', ' ', $admin['role']))) ?>
            </span>
        </div>

    </section>


    <!-- STATS -->

    <section class="registration-stats" aria-label="Registration summary">

        <article class="registration-stat-card">
            <div class="registration-stat-icon registration-icon-blue" aria-hidden="true">
                <i class="bx bx-group"></i>
            </div>
            <div class="stat-label">Total Registrations</div>
            <div class="stat-value" data-rg-count="<?= (int) $totalRegistrations ?>">
                <?= number_format($totalRegistrations) ?>
            </div>
            <p class="page-description">All recorded registrations</p>
        </article>

        <article class="registration-stat-card">
            <div class="registration-stat-icon registration-icon-orange" aria-hidden="true">
                <i class="bx bx-time-five"></i>
            </div>
            <div class="stat-label">Pending Payment</div>
            <div class="stat-value" data-rg-count="<?= (int) $statusCounts['pending_payment'] ?>">
                <?= number_format($statusCounts['pending_payment']) ?>
            </div>
            <p class="page-description">Awaiting payment submission</p>
        </article>

        <article class="registration-stat-card">
            <div class="registration-stat-icon registration-icon-green" aria-hidden="true">
                <i class="bx bx-check-circle"></i>
            </div>
            <div class="stat-label">Paid Registrations</div>
            <div class="stat-value" data-rg-count="<?= (int) ($statusCounts['paid'] + $statusCounts['invitation_sent']) ?>">
                <?= number_format($statusCounts['paid'] + $statusCounts['invitation_sent']) ?>
            </div>
            <p class="page-description">Payments confirmed</p>
        </article>

        <article class="registration-stat-card">
            <div class="registration-stat-icon registration-icon-purple" aria-hidden="true">
                <i class="bx bx-receipt"></i>
            </div>
            <div class="stat-label">Payment Submitted</div>
            <div class="stat-value" data-rg-count="<?= (int) $statusCounts['payment_submitted'] ?>">
                <?= number_format($statusCounts['payment_submitted']) ?>
            </div>
            <p class="page-description">Awaiting verification</p>
        </article>

    </section>


    <!-- LIST PANEL -->

    <section class="registration-list-card">

        <div class="registration-list-header">
            <div>
                <h2 class="pd-card-title">All Registrations</h2>
                <p class="page-description">
                    A complete overview of registered participants.
                </p>
            </div>

            <div class="registration-total-label">
                <?= number_format($totalRegistrations) ?> Records
            </div>
        </div>


        <div class="registration-toolbar">

            <div class="registration-search">
                <svg class="registration-search-icon"
                     viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16 16 4 4"/>
                </svg>

                <input
                    type="search"
                    id="registrationSearch"
                    placeholder="Search name or registration code..."
                    aria-label="Search registrations"
                >
            </div>

            <div class="registration-filter">
                <select
                    id="registrationStatusFilter"
                    aria-label="Filter registration status"
                >
                    <option value="">All Statuses</option>

                    <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>">
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

        </div>


        <div class="registration-table-body">

            <?php if (empty($registrations)): ?>

                <div class="registration-empty">
                    <div class="registration-empty-icon" aria-hidden="true">
                        <i class="bx bx-group"></i>
                    </div>
                    <h3>No Registrations Yet</h3>
                    <p>
                        New participant registrations will appear here.
                    </p>
                </div>

            <?php else: ?>

                <div class="registration-table-wrapper">

                    <table class="registration-table">

                        <thead>
                            <tr>
                                <th>Participant / Group</th>
                                <th>Registration Code</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="registration-action-heading">Action</th>
                            </tr>
                        </thead>

                        <tbody id="registrationTableBody">

                            <?php foreach ($registrations as $registration): ?>

                                <?php
                                $status = $registration['status'] ?? '';

                                $statusLabel = $statusLabels[$status]
                                    ?? ucwords(str_replace('_', ' ', $status));

                                $statusClass = $statusBadgeClasses[$status]
                                    ?? 'pd-badge-info';

                                $typeLabel = ucwords(
                                    str_replace('_', ' ', $registration['registration_type'] ?? '')
                                );

                                $date = !empty($registration['registered_at'])
                                    ? strtotime($registration['registered_at'])
                                    : false;
                                ?>

                                <tr
                                    class="registration-row"
                                    data-status="<?= e($status) ?>"
                                >

                                    <td class="registration-participant-name" data-label="Participant / Group">
                                        <?= e($registration['participant_name']) ?>
                                    </td>

                                    <td class="registration-code" data-label="Registration Code">
                                        <?= e($registration['registration_code']) ?>
                                    </td>

                                    <td data-label="Type"><?= e($typeLabel) ?></td>

                                    <td data-label="Date">
                                        <?= $date !== false ? e(date('M j, Y', $date)) : '—' ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="pd-badge <?= e($statusClass) ?>">
                                            <?= e($statusLabel) ?>
                                        </span>
                                    </td>

                                    <td class="registration-action-cell" data-label="Action">
                                        <a
                                            href="<?= e(BASE_URL) ?>/admin/registrations/view.php?id=<?= (int) $registration['id'] ?>"
                                            class="registration-view-button"
                                        >
                                            <i class="bx bx-show" aria-hidden="true"></i>
                                            View Details
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div id="registrationNoResults" class="registration-no-results" hidden>
                    <p>No registrations match your search.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ------------------------------------------------------------------
       1. Search + status filter
       ------------------------------------------------------------------ */
    const searchInput = document.getElementById('registrationSearch');
    const statusFilter = document.getElementById('registrationStatusFilter');
    const rows = document.querySelectorAll('.registration-row');
    const noResults = document.getElementById('registrationNoResults');

    function filterRegistrations() {

        if (!searchInput || !statusFilter) {
            return;
        }

        const searchTerm = searchInput.value.toLowerCase().trim();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const matchesSearch = row.textContent
                .toLowerCase()
                .includes(searchTerm);

            const matchesStatus = !selectedStatus ||
                row.dataset.status === selectedStatus;

            const visible = matchesSearch && matchesStatus;

            row.style.display = visible ? '' : 'none';

            if (visible) visibleCount++;
        });

        if (noResults) {
            noResults.hidden = visibleCount !== 0;
        }
    }

    if (searchInput && statusFilter) {
        searchInput.addEventListener('input', filterRegistrations);
        statusFilter.addEventListener('change', filterRegistrations);
    }

    /* ------------------------------------------------------------------
       2. Count-up animation for stat numbers
       ------------------------------------------------------------------ */
    (function initCountUp() {

        var reducedMotion = window.matchMedia &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var values = document.querySelectorAll('.registrations-page [data-rg-count]');
        if (!values.length) return;

        if (reducedMotion || !('IntersectionObserver' in window)) {
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                observer.unobserve(entry.target);
                animate(entry.target);
            });
        }, { threshold: 0.35 });

        values.forEach(function (el) { observer.observe(el); });

        function animate(el) {
            var target = parseFloat(el.getAttribute('data-rg-count'));
            if (isNaN(target)) return;

            var duration = 700;
            var start = performance.now();

            function tick(now) {
                var t = Math.min(1, (now - start) / duration);
                var eased = 1 - Math.pow(1 - t, 3);
                el.textContent = formatNumber(target * eased);
                if (t < 1) requestAnimationFrame(tick);
                else el.textContent = formatNumber(target);
            }

            requestAnimationFrame(tick);
        }

        function formatNumber(n) {
            return Math.round(n).toLocaleString('en-US');
        }
    })();

});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>