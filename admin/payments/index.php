<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_permission('payments.view');

$admin = $_SESSION['admin'];
$pdo = db();

/*
|--------------------------------------------------------------------------
| Fetch invoices and latest payment
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        i.id AS invoice_id,
        i.invoice_number,
        i.payment_reference,
        i.amount,
        i.currency,
        i.status AS invoice_status,
        i.issued_at,

        r.id AS registration_id,
        r.registration_code,
        r.registration_type,
        r.group_size,
        r.status AS registration_status,

        t.title AS training_title,

        p.id AS payment_id,
        p.transaction_reference,
        p.provider,
        p.amount AS payment_amount,
        p.status AS payment_status,
        p.created_at AS payment_date,
        p.proof_file_path,

        pc.channel_name

    FROM invoices i

    INNER JOIN registrations r
        ON r.id = i.registration_id

    INNER JOIN trainings t
        ON t.id = r.training_id

    LEFT JOIN payments p
        ON p.id = (
            SELECT p2.id
            FROM payments p2
            WHERE p2.invoice_id = i.id
            ORDER BY p2.id DESC
            LIMIT 1
        )

    LEFT JOIN payment_channels pc
        ON pc.id = p.payment_channel_id

    ORDER BY i.id DESC
";

$stmt = $pdo->query($sql);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Payment statistics
|--------------------------------------------------------------------------
*/

$invoiceCount = (int) $pdo->query("
    SELECT COUNT(*) FROM invoices
")->fetchColumn();

$paymentSummary = $pdo->query("
    SELECT
        COALESCE(
            SUM(
                CASE
                    WHEN status = 'confirmed' AND currency = 'TZS'
                    THEN amount
                    ELSE 0
                END
            ), 0
        ) AS total_collected,

        COALESCE(
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END),
            0
        ) AS confirmed_count,

        COALESCE(
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END),
            0
        ) AS pending_count

    FROM payments
")->fetch(PDO::FETCH_ASSOC);

$totalCollected = (float) ($paymentSummary['total_collected'] ?? 0);
$confirmedCount = (int) ($paymentSummary['confirmed_count'] ?? 0);
$pendingCount = (int) ($paymentSummary['pending_count'] ?? 0);

/*
|--------------------------------------------------------------------------
| Status configuration
|--------------------------------------------------------------------------
*/

$paymentStatusLabels = [
    'pending'   => 'Pending',
    'confirmed' => 'Confirmed',
    'failed'    => 'Failed',
    'reversed'  => 'Reversed',
    'refunded'  => 'Refunded'
];

$paymentStatusClasses = [
    'pending'   => 'status-pending',
    'confirmed' => 'status-confirmed',
    'failed'    => 'status-danger',
    'reversed'  => 'status-danger',
    'refunded'  => 'status-info'
];

$invoiceStatusLabels = [
    'pending'   => 'Pending',
    'paid'      => 'Paid',
    'overdue'   => 'Overdue',
    'cancelled' => 'Cancelled',
    'refunded'  => 'Refunded'
];

$invoiceStatusClasses = [
    'pending'   => 'status-pending',
    'paid'      => 'status-confirmed',
    'overdue'   => 'status-danger',
    'cancelled' => 'status-danger',
    'refunded'  => 'status-info'
];

$recordCount = count($invoices);

$pageTitle = 'Payments';

require __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — PAYMENT MANAGEMENT
   Premium corporate interface — self-contained, scoped to .payments-page
   ========================================================================== */

.payments-page {
    --pay-surface:         #FFFFFF;
    --pay-surface-tint:    #F5F9FF;
    --pay-border:          #E3EAF4;
    --pay-border-strong:   #C9DBF3;
    --pay-border-hairline: #EEF2F8;

    --pay-heading:         #142B52;
    --pay-text:            #44546B;
    --pay-muted:           #7C8CA4;
    --pay-faint:           #A0AEC0;

    --pay-blue:            #1769C2;
    --pay-blue-deep:       #123B73;
    --pay-blue-soft:       #EAF2FF;
    --pay-blue-glow:       rgba(23, 105, 194, 0.07);

    --pay-green:           #159B72;
    --pay-green-soft:      #E6F7F0;
    --pay-green-deep:      #0F7A59;

    --pay-orange:          #EF941D;
    --pay-orange-soft:     #FFF3DF;
    --pay-orange-deep:     #B4690A;

    --pay-red:             #E94B61;
    --pay-red-soft:        #FFF0F2;
    --pay-red-deep:        #C62F46;

    --pay-purple:          #6B47C2;
    --pay-purple-soft:     #F0EAFF;

    --pay-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --pay-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --pay-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --pay-radius:          14px;
    --pay-radius-sm:       10px;

    --pay-ease:            cubic-bezier(.2, .7, .2, 1);
    --pay-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--pay-text);
    animation: payPageEnter 520ms var(--pay-ease) both;
}

.payments-page *,
.payments-page *::before,
.payments-page *::after {
    box-sizing: border-box;
}

.payments-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes payPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes payFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes payPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(239, 148, 29, .4); }
    50%      { box-shadow: 0 0 0 6px rgba(239, 148, 29, 0); }
}


/* ---------- Page heading ---------- */

.payments-page .payment-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--pay-border);
    animation: payFadeUp 560ms 40ms var(--pay-ease) both;
}

.payments-page .payment-heading-content {
    min-width: 0;
}

.payments-page .payment-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin: 0 0 10px;
    color: var(--pay-blue);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.payments-page .payment-eyebrow span {
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--pay-blue);
}

.payments-page .payment-title {
    margin: 0;
    color: var(--pay-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.payments-page .payment-description {
    max-width: 620px;
    margin: 10px 0 0;
    color: var(--pay-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.payments-page .payment-heading-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    flex-shrink: 0;
}

.payments-page .payment-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid var(--pay-border);
    border-radius: var(--pay-radius-sm);
    background: var(--pay-surface);
    color: var(--pay-blue-deep);
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 420ms var(--pay-ease-out),
        border-color 420ms var(--pay-ease-out),
        color 420ms var(--pay-ease-out),
        transform 420ms var(--pay-ease-out),
        box-shadow 420ms var(--pay-ease-out);
}

.payments-page .payment-action-btn:hover {
    background: var(--pay-blue-soft);
    border-color: var(--pay-border-strong);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(20, 43, 82, .08);
    text-decoration: none;
}

.payments-page .payment-action-btn:active {
    transform: translateY(0);
    box-shadow: none;
}

.payments-page .payment-action-btn svg {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

.payments-page .payment-action-primary {
    border-color: var(--pay-blue);
    background: var(--pay-blue);
    color: #FFFFFF;
}

.payments-page .payment-action-primary:hover {
    background: var(--pay-blue-deep);
    border-color: var(--pay-blue-deep);
    color: #FFFFFF;
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
}

.payments-page .payment-action-btn:focus-visible {
    outline: 2px solid var(--pay-blue);
    outline-offset: 2px;
}


/* ---------- Summary cards ---------- */

.payments-page .payment-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin: 0 0 24px;
}

.payments-page .payment-stat-card {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 160px;
    padding: 20px 20px 18px;
    border: 1px solid var(--pay-border);
    border-radius: var(--pay-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--pay-blue-glow) 0%, transparent 55%),
        var(--pay-surface);
    box-shadow: var(--pay-shadow-1);
    transition:
        transform 460ms var(--pay-ease-out),
        box-shadow 460ms var(--pay-ease-out),
        border-color 460ms var(--pay-ease-out);
    animation: payFadeUp 600ms var(--pay-ease) both;
    will-change: transform, box-shadow;
}

.payments-page .payment-stat-card:nth-child(1) { animation-delay: 100ms; }
.payments-page .payment-stat-card:nth-child(2) { animation-delay: 140ms; }
.payments-page .payment-stat-card:nth-child(3) { animation-delay: 180ms; }
.payments-page .payment-stat-card:nth-child(4) { animation-delay: 220ms; }

.payments-page .payment-stat-card:hover {
    transform: translateY(-5px) scale(1.01);
    border-color: var(--pay-border-strong);
    box-shadow: var(--pay-shadow-lift);
}

.payments-page .payment-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 16px;
}

.payments-page .payment-stat-icon {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    font-size: 22px;
    line-height: 1;
    transition:
        transform 460ms var(--pay-ease-out),
        box-shadow 460ms var(--pay-ease-out);
}

.payments-page .payment-stat-card:hover .payment-stat-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.payments-page .payment-icon-blue   { background: var(--pay-blue-soft);   color: var(--pay-blue); }
.payments-page .payment-icon-green  { background: var(--pay-green-soft);  color: var(--pay-green-deep); }
.payments-page .payment-icon-purple { background: var(--pay-purple-soft); color: var(--pay-purple); }
.payments-page .payment-icon-orange { background: var(--pay-orange-soft); color: var(--pay-orange-deep); }

.payments-page .payment-stat-icon svg {
    width: 21px;
    height: 21px;
}

.payments-page .payment-stat-index {
    color: var(--pay-muted);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    white-space: nowrap;
}

.payments-page .payment-stat-label {
    margin: 0 0 4px;
    color: var(--pay-muted);
    font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.payments-page .payment-stat-value {
    margin: 0;
    color: var(--pay-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
    transition:
        color 460ms var(--pay-ease-out),
        transform 460ms var(--pay-ease-out);
}

.payments-page .payment-stat-card:hover .payment-stat-value {
    color: var(--pay-blue);
    transform: translateX(2px);
}

.payments-page .payment-stat-note {
    margin: 6px 0 0;
    color: var(--pay-muted);
    font: 400 11.5px/1.45 'Inter', system-ui, sans-serif;
    transition: color 460ms var(--pay-ease-out);
}

.payments-page .payment-stat-card:hover .payment-stat-note {
    color: var(--pay-text);
}


/* ---------- Records panel ---------- */

.payments-page .payment-list-card {
    width: 100%;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--pay-border);
    border-radius: var(--pay-radius);
    background: var(--pay-surface);
    box-shadow: var(--pay-shadow-1);
    container-type: inline-size;
    container-name: paylist;
    animation: payFadeUp 600ms var(--pay-ease) both;
    transition:
        box-shadow 360ms var(--pay-ease-out),
        border-color 360ms var(--pay-ease-out);
}

.payments-page .payment-list-card:hover {
    border-color: var(--pay-border-strong);
    box-shadow: var(--pay-shadow-2);
}

.payments-page .payment-list-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--pay-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.payments-page .payment-list-heading {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.payments-page .payment-list-icon {
    width: 46px;
    height: 46px;
    flex: 0 0 46px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: var(--pay-blue-soft);
    color: var(--pay-blue);
}

.payments-page .payment-list-icon svg {
    width: 22px;
    height: 22px;
}

.payments-page .payment-list-title {
    margin: 0;
    color: var(--pay-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.payments-page .payment-list-subtitle {
    margin: 3px 0 0;
    color: var(--pay-muted);
    font: 400 12px/1.55 'Inter', system-ui, sans-serif;
}

.payments-page .payment-total-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 13px;
    border: 1px solid var(--pay-border-strong);
    border-radius: 20px;
    background: var(--pay-blue-soft);
    color: var(--pay-blue-deep);
    font: 700 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgba(20, 43, 82, .04);
}

.payments-page .payment-total-label svg {
    width: 14px;
    height: 14px;
}


/* ---------- Toolbar ---------- */

.payments-page .payment-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 24px;
    border-bottom: 1px solid var(--pay-border-hairline);
}

.payments-page .payment-search {
    position: relative;
    flex: 1;
    max-width: 520px;
    min-width: 0;
}

.payments-page .payment-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 16px;
    height: 16px;
    color: var(--pay-muted);
    pointer-events: none;
}

.payments-page .payment-search input {
    width: 100%;
    min-height: 38px;
    padding: 7px 12px 7px 36px;
    border: 1px solid var(--pay-border);
    border-radius: var(--pay-radius-sm);
    background: #FFFFFF;
    color: var(--pay-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms var(--pay-ease),
        box-shadow 200ms var(--pay-ease);
}

.payments-page .payment-search input::placeholder {
    color: var(--pay-faint);
}

.payments-page .payment-search input:focus {
    outline: 0;
    border-color: var(--pay-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.payments-page .payment-filter {
    width: 220px;
    flex-shrink: 0;
}

.payments-page .payment-filter select {
    width: 100%;
    min-height: 38px;
    padding: 7px 34px 7px 12px;
    border: 1px solid var(--pay-border);
    border-radius: var(--pay-radius-sm);
    background: #FFFFFF;
    color: var(--pay-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
    transition:
        border-color 200ms var(--pay-ease),
        box-shadow 200ms var(--pay-ease);
}

.payments-page .payment-filter select:focus {
    outline: 0;
    border-color: var(--pay-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}


/* ---------- Table ---------- */

.payments-page .payment-table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.payments-page .payment-table-wrapper::-webkit-scrollbar {
    height: 10px;
}

.payments-page .payment-table-wrapper::-webkit-scrollbar-track {
    background: #F0F3F8;
    border-radius: 6px;
}

.payments-page .payment-table-wrapper::-webkit-scrollbar-thumb {
    background: #C9D5E5;
    border-radius: 6px;
}

.payments-page .payment-table-wrapper::-webkit-scrollbar-thumb:hover {
    background: var(--pay-blue);
}

.payments-page .payment-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    table-layout: auto;
}

/* Column widths are hints only (auto layout will adapt to content) */
.payments-page .payment-table col:nth-child(1) { width: 12%; }
.payments-page .payment-table col:nth-child(2) { width: 12%; }
.payments-page .payment-table col:nth-child(3) { width: 20%; }
.payments-page .payment-table col:nth-child(4) { width: 11%; }
.payments-page .payment-table col:nth-child(5) { width: 11%; }
.payments-page .payment-table col:nth-child(6) { width: 12%; }
.payments-page .payment-table col:nth-child(7) { width: 12%; }
.payments-page .payment-table col:nth-child(8) { width: 14%; }

.payments-page .payment-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 11px 8px;
    border-bottom: 1px solid var(--pay-border);
    background: #F6F9FE;
    color: var(--pay-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
}

.payments-page .payment-table th:first-child,
.payments-page .payment-table td:first-child {
    padding-left: 20px;
}

.payments-page .payment-table th:last-child,
.payments-page .payment-table td:last-child {
    padding-right: 14px;
}

.payments-page .payment-table td {
    padding: 13px 8px;
    border-bottom: 1px solid var(--pay-border-hairline);
    color: var(--pay-text);
    font: 400 12px/1.45 'Inter', system-ui, sans-serif;
    vertical-align: middle;
    overflow-wrap: break-word;
}

.payments-page .payment-table tbody tr {
    transition: background-color 400ms var(--pay-ease-out);
}

.payments-page .payment-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.payments-page .payment-table tbody tr:hover {
    background: #F7FAFE;
}

.payments-page .payment-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--pay-border-strong);
}

.payments-page .payment-table tbody tr:last-child td {
    border-bottom: 0;
}

.payments-page .payment-invoice-number,
.payments-page .payment-registration-code {
    display: block;
    color: var(--pay-blue);
    font: 700 11.5px/1.35 'Inter', system-ui, sans-serif;
    overflow-wrap: break-word;
    word-break: normal;
}

.payments-page .payment-training-cell {
    color: var(--pay-heading);
    font-size: 11.5px;
    line-height: 1.45;
    overflow-wrap: break-word;
}

.payments-page .payment-amount-cell {
    color: var(--pay-heading);
    font: 700 11.5px/1.3 'Inter', system-ui, sans-serif;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.payments-page .payment-details-cell strong {
    display: block;
    color: var(--pay-heading);
    font: 600 11.5px/1.4 'Inter', system-ui, sans-serif;
}

.payments-page .payment-details-cell small {
    display: block;
    margin-top: 2px;
    color: var(--pay-muted);
    font: 500 10.5px/1.4 'Manrope', 'Inter', sans-serif;
    overflow-wrap: anywhere;
}

.payments-page .payment-training-cell {
    color: var(--pay-heading);
    font-size: 12px;
    line-height: 1.5;
    overflow-wrap: break-word;
}

.payments-page .payment-amount-cell {
    color: var(--pay-heading);
    font: 700 12px/1.3 'Inter', system-ui, sans-serif;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.payments-page .payment-details-cell strong {
    display: block;
    color: var(--pay-heading);
    font: 600 12px/1.4 'Inter', system-ui, sans-serif;
}

.payments-page .payment-details-cell small {
    display: block;
    margin-top: 2px;
    color: var(--pay-muted);
    font: 500 11px/1.4 'Manrope', 'Inter', sans-serif;
    overflow-wrap: anywhere;
}


/* ---------- Status badges ---------- */

.payments-page .payment-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 20px;
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
    transition:
        transform 220ms var(--pay-ease-out),
        box-shadow 220ms var(--pay-ease-out);
}

.payments-page .payment-status::before {
    content: "";
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: currentColor;
}

.payments-page .payment-status:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(20, 43, 82, .10);
}

.payments-page .status-pending   { background: var(--pay-orange-soft); color: var(--pay-orange-deep); }
.payments-page .status-confirmed { background: var(--pay-green-soft);  color: var(--pay-green-deep); }
.payments-page .status-danger    { background: var(--pay-red-soft);    color: var(--pay-red-deep); }
.payments-page .status-info      { background: var(--pay-blue-soft);   color: var(--pay-blue-deep); }

.payments-page .status-pending {
    animation: payPulse 2.4s var(--pay-ease) infinite;
}


/* ---------- Action links ---------- */

.payments-page .payment-row-actions {
    display: flex;
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 14px;
    min-width: 0;
}

.payments-page .payment-text-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--pay-blue);
    font: 700 11px/1.4 'Inter', system-ui, sans-serif;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    transition:
        color 220ms var(--pay-ease-out),
        transform 220ms var(--pay-ease-out);
}

.payments-page .payment-text-link:hover {
    color: var(--pay-blue-deep);
    transform: translateX(2px);
    text-decoration: none;
}

.payments-page .payment-text-link svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
}

.payments-page .payment-text-link:hover {
    color: var(--pay-blue-deep);
    transform: translateX(3px);
    text-decoration: none;
}

.payments-page .payment-text-link svg {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
}

.payments-page .payment-text-link:focus-visible {
    outline: 2px solid var(--pay-blue);
    outline-offset: 2px;
}


/* ---------- Footer ---------- */

.payments-page .payment-table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 50px;
    padding: 12px 24px;
    border-top: 1px solid var(--pay-border-hairline);
    background: #FFFFFF;
}

.payments-page .payment-table-note {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--pay-muted);
    font: 400 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.payments-page .payment-table-note svg {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
    color: var(--pay-blue);
}

.payments-page .payment-table-count {
    color: var(--pay-muted);
    font: 700 11.5px/1 'Manrope', 'Inter', sans-serif;
    white-space: nowrap;
}


/* ---------- Empty / no results ---------- */

.payments-page .payment-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 48px 24px;
    border-top: 1px solid var(--pay-border-hairline);
    background: var(--pay-surface-tint);
    text-align: center;
}

.payments-page .payment-empty-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--pay-blue-soft);
    color: var(--pay-blue);
}

.payments-page .payment-empty-icon svg {
    width: 26px;
    height: 26px;
}

.payments-page .payment-empty h3 {
    margin: 0;
    color: var(--pay-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
}

.payments-page .payment-empty p {
    max-width: 420px;
    margin: 0;
    color: var(--pay-muted);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}

.payments-page .payment-no-results {
    padding: 30px 24px;
    border-top: 1px solid var(--pay-border-hairline);
    text-align: center;
    color: var(--pay-muted);
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
}

.payments-page .payment-no-results[hidden] {
    display: none;
}


/* ---------- Responsive: tablet ---------- */

@media (max-width: 1150px) {
    .payments-page .payment-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .payments-page .payment-heading {
        flex-direction: column;
        gap: 14px;
    }

    .payments-page .payment-heading-actions {
        justify-content: flex-start;
    }

    .payments-page .payment-toolbar {
        flex-direction: column;
        align-items: stretch;
    }

    .payments-page .payment-search {
        max-width: none;
    }

    .payments-page .payment-filter {
        width: 100%;
    }
}


/* ---------- Responsive: mobile — table → stacked records ---------- */

@media (max-width: 800px) {
    .payments-page {
        padding: 18px 0 40px;
    }

    .payments-page .payment-title {
        font-size: 22px;
    }

    .payments-page .payment-heading-actions {
        width: 100%;
    }

    .payments-page .payment-action-btn {
        flex: 1;
    }

    .payments-page .payment-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .payments-page .payment-stat-card {
        min-height: 0;
        padding: 16px;
    }

    .payments-page .payment-stat-value {
        font-size: 22px;
    }

    .payments-page .payment-list-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 16px;
    }

    .payments-page .payment-toolbar {
        padding: 14px 16px;
    }

    .payments-page .payment-table-wrapper {
        overflow-x: visible;
    }

    .payments-page .payment-table,
    .payments-page .payment-table tbody,
    .payments-page .payment-table tr,
    .payments-page .payment-table td {
        display: block;
        width: 100%;
    }

    .payments-page .payment-table {
        table-layout: auto;
    }

    .payments-page .payment-table colgroup,
    .payments-page .payment-table thead {
        display: none;
    }

    .payments-page .payment-table tbody {
        padding: 14px;
    }

    .payments-page .payment-table tbody tr {
        margin-bottom: 14px;
        padding: 6px 16px;
        border: 1px solid var(--pay-border);
        border-radius: 12px;
        background: #FFFFFF;
        box-shadow: var(--pay-shadow-1);
    }

    .payments-page .payment-table tbody tr:last-child {
        margin-bottom: 0;
    }

    .payments-page .payment-table tbody tr:nth-child(even) {
        background: #FFFFFF;
    }

    .payments-page .payment-table tbody tr:hover {
        background: #FFFFFF;
    }

    .payments-page .payment-table tbody tr:hover td:first-child {
        box-shadow: none;
    }

    .payments-page .payment-table td,
    .payments-page .payment-table td:first-child,
    .payments-page .payment-table td:last-child {
        display: grid;
        grid-template-columns: minmax(110px, 38%) minmax(0, 1fr);
        gap: 12px;
        align-items: center;
        padding: 12px 0;
        padding-left: 0;
        padding-right: 0;
        border-bottom: 1px solid var(--pay-border-hairline);
        font-size: 12.5px;
    }

    .payments-page .payment-table td:last-child {
        border-bottom: 0;
    }

    .payments-page .payment-table td::before {
        content: attr(data-label);
        color: var(--pay-muted);
        font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
        letter-spacing: 0.5px;
        text-transform: uppercase;
    }

    .payments-page .payment-row-actions {
        flex-direction: row;
        flex-wrap: wrap;
        gap: 8px 18px;
    }

    .payments-page .payment-table-footer {
        flex-direction: column;
        align-items: flex-start;
        padding: 14px 16px;
    }
}

@media (max-width: 420px) {
    .payments-page .payment-action-btn {
        flex: 1 1 100%;
    }

    .payments-page .payment-table td,
    .payments-page .payment-table td:first-child,
    .payments-page .payment-table td:last-child {
        grid-template-columns: 1fr;
        gap: 4px;
    }
}


/* ---------- Reduced motion ---------- */

@media (prefers-reduced-motion: reduce) {
    .payments-page *,
    .payments-page *::before,
    .payments-page *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="payments-page">

    <section class="payment-heading">

        <div class="payment-heading-content">

            <div class="payment-eyebrow">
                <span></span>
                Financial Administration
            </div>

            <h1 class="payment-title">Payment Management</h1>

            <p class="payment-description">
                Monitor invoices, review payment submissions and manage
                financial transactions across your training programmes.
            </p>

        </div>

        <div class="payment-heading-actions">

            <?php if (Permission::check('payments.verify')): ?>

                <a
                    href="<?= e(BASE_URL) ?>/admin/payments/verify.php"
                    class="payment-action-btn payment-action-primary"
                >
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="m5 12 4 4L19 6"/>
                    </svg>
                    Verify Payments
                </a>

            <?php endif; ?>

            <?php if (Permission::check('payments.channels.manage')): ?>

                <a
                    href="<?= e(BASE_URL) ?>/admin/payments/channels.php"
                    class="payment-action-btn"
                >
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.9"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="M3 10h18M7 15h4"/>
                    </svg>
                    Payment Channels
                </a>

            <?php endif; ?>

        </div>

    </section>


    <section class="payment-stats" aria-label="Payment summary">

        <article class="payment-stat-card">

            <div class="payment-stat-top">
                <div class="payment-stat-icon payment-icon-blue">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <rect x="5" y="3" width="14" height="18" rx="2"/>
                        <path d="M9 8h6M9 12h6M9 16h4"/>
                    </svg>
                </div>
                <span class="payment-stat-index">01 / INVOICES</span>
            </div>

            <p class="payment-stat-label">Total Invoices</p>

            <h2 class="payment-stat-value">
                <?= number_format($invoiceCount) ?>
            </h2>

            <p class="payment-stat-note">All issued invoices</p>

        </article>


        <article class="payment-stat-card">

            <div class="payment-stat-top">
                <div class="payment-stat-icon payment-icon-green">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M12 3v18M6 8h9a3 3 0 0 1 0 6H7a3 3 0 0 0 0 6h11"/>
                    </svg>
                </div>
                <span class="payment-stat-index">02 / REVENUE</span>
            </div>

            <p class="payment-stat-label">Total Collected</p>

            <h2 class="payment-stat-value">
                TZS <?= number_format($totalCollected, 0) ?>
            </h2>

            <p class="payment-stat-note">Confirmed TZS payments only</p>

        </article>


        <article class="payment-stat-card">

            <div class="payment-stat-top">
                <div class="payment-stat-icon payment-icon-purple">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="m5 12.5 4.5 4.5L19 7"/>
                    </svg>
                </div>
                <span class="payment-stat-index">03 / VERIFIED</span>
            </div>

            <p class="payment-stat-label">Confirmed Payments</p>

            <h2 class="payment-stat-value">
                <?= number_format($confirmedCount) ?>
            </h2>

            <p class="payment-stat-note">Successfully verified payments</p>

        </article>


        <article class="payment-stat-card">

            <div class="payment-stat-top">
                <div class="payment-stat-icon payment-icon-orange">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </div>
                <span class="payment-stat-index">04 / PENDING</span>
            </div>

            <p class="payment-stat-label">Pending Payments</p>

            <h2 class="payment-stat-value">
                <?= number_format($pendingCount) ?>
            </h2>

            <p class="payment-stat-note">Awaiting payment verification</p>

        </article>

    </section>


    <section class="payment-list-card">

        <div class="payment-list-header">

            <div class="payment-list-heading">

                <div class="payment-list-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.9"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="5" y="3" width="14" height="18" rx="2"/>
                        <path d="M9 8h6M9 12h6M9 16h6"/>
                    </svg>
                </div>

                <div>
                    <h2 class="payment-list-title">
                        Invoices &amp; Payment Records
                    </h2>

                    <p class="payment-list-subtitle">
                        Review issued invoices and the latest payment activity.
                    </p>
                </div>

            </div>

            <div class="payment-total-label">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round"
                     aria-hidden="true">
                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                    <path d="M3 10h18"/>
                </svg>
                <?= number_format($recordCount) ?>
                <?= $recordCount === 1 ? 'Record' : 'Records' ?>
            </div>

        </div>


        <div class="payment-toolbar">

            <div class="payment-search">

                <svg class="payment-search-icon"
                     viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16 16 4 4"/>
                </svg>

                <input
                    type="search"
                    id="paymentSearch"
                    placeholder="Search invoice, registration, programme or transaction..."
                    aria-label="Search payment records"
                    autocomplete="off"
                >

            </div>

            <div class="payment-filter">

                <select
                    id="paymentStatusFilter"
                    aria-label="Filter payment status"
                >
                    <option value="">All Payment Statuses</option>
                    <option value="awaiting_payment">Awaiting Payment</option>
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="failed">Failed</option>
                    <option value="reversed">Reversed</option>
                    <option value="refunded">Refunded</option>
                </select>

            </div>

        </div>


        <?php if (empty($invoices)): ?>

            <div class="payment-empty">

                <div class="payment-empty-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="5" y="3" width="14" height="18" rx="2"/>
                        <path d="M9 8h6M9 12h6M9 16h6"/>
                    </svg>
                </div>

                <h3>No Invoices Yet</h3>

                <p>
                    Invoices generated from participant registrations
                    will appear here.
                </p>

            </div>

        <?php else: ?>

            <div class="payment-table-wrapper">

                <table class="payment-table">

                    <colgroup>
                        <col><col><col><col><col><col><col><col>
                    </colgroup>

                    <thead>
                        <tr>
                            <th scope="col">Invoice</th>
                            <th scope="col">Registration</th>
                            <th scope="col">Training Programme</th>
                            <th scope="col">Amount Due</th>
                            <th scope="col">Invoice Status</th>
                            <th scope="col">Payment Details</th>
                            <th scope="col">Payment Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>

                    <tbody id="paymentTableBody">

                        <?php foreach ($invoices as $invoice): ?>

                            <?php

                            $paymentStatus = $invoice['payment_status']
                                ?: 'awaiting_payment';

                            $paymentStatusLabel =
                                $paymentStatus === 'awaiting_payment'
                                    ? 'Awaiting Payment'
                                    : ($paymentStatusLabels[$paymentStatus]
                                        ?? ucfirst($paymentStatus));

                            $paymentStatusClass =
                                $paymentStatus === 'awaiting_payment'
                                    ? 'status-pending'
                                    : ($paymentStatusClasses[$paymentStatus]
                                        ?? 'status-info');

                            $invoiceStatus = $invoice['invoice_status'] ?? '';

                            $invoiceStatusLabel =
                                $invoiceStatusLabels[$invoiceStatus]
                                ?? ucfirst($invoiceStatus);

                            $invoiceStatusClass =
                                $invoiceStatusClasses[$invoiceStatus]
                                ?? 'status-info';

                            ?>

                            <tr
                                class="payment-row"
                                data-status="<?= e($paymentStatus) ?>"
                            >

                                <td data-label="Invoice">
                                    <span class="payment-invoice-number">
                                        <?= e($invoice['invoice_number']) ?>
                                    </span>
                                </td>

                                <td data-label="Registration">
                                    <span class="payment-registration-code">
                                        <?= e($invoice['registration_code']) ?>
                                    </span>
                                </td>

                                <td
                                    data-label="Training Programme"
                                    class="payment-training-cell"
                                >
                                    <?= e($invoice['training_title']) ?>
                                </td>

                                <td
                                    data-label="Amount Due"
                                    class="payment-amount-cell"
                                >
                                    <?= e($invoice['currency']) ?>
                                    <?= e(number_format((float) $invoice['amount'], 0)) ?>
                                </td>

                                <td data-label="Invoice Status">
                                    <span class="payment-status <?= e($invoiceStatusClass) ?>">
                                        <?= e($invoiceStatusLabel) ?>
                                    </span>
                                </td>

                                <td
                                    data-label="Payment Details"
                                    class="payment-details-cell"
                                >
                                    <strong>
                                        <?= e($invoice['channel_name'] ?? 'Not selected') ?>
                                    </strong>
                                    <small>
                                        <?= e($invoice['transaction_reference'] ?? 'No transaction reference') ?>
                                    </small>
                                </td>

                                <td data-label="Payment Status">
                                    <span class="payment-status <?= e($paymentStatusClass) ?>">
                                        <?= e($paymentStatusLabel) ?>
                                    </span>
                                </td>

                                <td data-label="Action">
                                    <div class="payment-row-actions">

                                        <a
                                            href="<?= e(BASE_URL) ?>/admin/registrations/view.php?id=<?= (int) $invoice['registration_id'] ?>"
                                            class="payment-text-link"
                                        >
                                            <svg viewBox="0 0 24 24" fill="none"
                                                 stroke="currentColor" stroke-width="2"
                                                 stroke-linecap="round" stroke-linejoin="round"
                                                 aria-hidden="true">
                                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                            View Registration
                                        </a>

                                        <?php if (
                                            !empty($invoice['payment_id'])
                                            && !empty($invoice['proof_file_path'])
                                            && Permission::check('payments.verify')
                                        ): ?>

                                            <a
                                                href="<?= e(BASE_URL) ?>/admin/payments/receipt.php?id=<?= (int) $invoice['payment_id'] ?>"
                                                class="payment-text-link"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="2"
                                                     stroke-linecap="round" stroke-linejoin="round"
                                                     aria-hidden="true">
                                                    <path d="M6 2h9l5 5v15H6z"/>
                                                    <path d="M14 2v6h6M9 14h7M9 18h7"/>
                                                </svg>
                                                View Receipt
                                            </a>

                                        <?php endif; ?>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div id="paymentNoResults" class="payment-no-results" hidden>
                No payment records match your search.
            </div>

        <?php endif; ?>


        <div class="payment-table-footer">

            <div class="payment-table-note">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8"
                     stroke-linecap="round" stroke-linejoin="round"
                     aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 11v5M12 8h.01"/>
                </svg>
                Showing the latest payment record associated with each invoice.
            </div>

            <span class="payment-table-count">
                <?= number_format($recordCount) ?>
                <?= $recordCount === 1 ? 'record' : 'records' ?>
            </span>

        </div>

    </section>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    var searchInput = document.getElementById('paymentSearch');
    var statusFilter = document.getElementById('paymentStatusFilter');
    var rows = document.querySelectorAll('.payments-page .payment-row');
    var noResults = document.getElementById('paymentNoResults');

    if (!searchInput || !statusFilter) {
        return;
    }

    function filterPayments() {

        var searchTerm = searchInput.value.toLowerCase().trim();
        var selectedStatus = statusFilter.value;
        var visibleCount = 0;

        rows.forEach(function (row) {

            var matchesSearch = row.textContent
                .toLowerCase()
                .indexOf(searchTerm) !== -1;

            var matchesStatus = !selectedStatus ||
                row.dataset.status === selectedStatus;

            var visible = matchesSearch && matchesStatus;

            row.style.display = visible ? '' : 'none';

            if (visible) {
                visibleCount++;
            }

        });

        if (noResults) {
            noResults.hidden = visibleCount !== 0;
        }
    }

    searchInput.addEventListener('input', filterPayments);
    statusFilter.addEventListener('change', filterPayments);

});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>