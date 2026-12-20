<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_admin_login();
require_permission('payments.verify');

$db = db();

$message = '';
$error = '';

/*
|--------------------------------------------------------------------------
| Process payment verification
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {

        $error = 'Your session has expired. Please refresh and try again.';

    } else {

        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';
        $notes = trim($_POST['notes'] ?? '');

        if (
            $paymentId < 1 ||
            !in_array($decision, ['approved', 'rejected'], true)
        ) {

            $error = 'Invalid payment verification request.';

        } elseif ($decision === 'rejected' && $notes === '') {

            $error = 'Please provide a reason for rejecting this payment.';

        } elseif (strlen($notes) > 5000) {

            $error = 'Verification notes are too long.';

        } else {

            try {

                $db->beginTransaction();

                $stmt = $db->prepare(
                    "SELECT
                        p.id AS payment_id,
                        p.invoice_id,
                        p.amount AS payment_amount,
                        p.currency AS payment_currency,
                        p.status AS payment_status,
                        i.registration_id,
                        i.amount AS invoice_amount,
                        i.currency AS invoice_currency,
                        i.status AS invoice_status,
                        r.status AS registration_status
                     FROM payments p
                     INNER JOIN invoices i ON i.id = p.invoice_id
                     INNER JOIN registrations r ON r.id = i.registration_id
                     WHERE p.id = :payment_id
                     LIMIT 1
                     FOR UPDATE"
                );

                $stmt->execute([
                    'payment_id' => $paymentId
                ]);

                $payment = $stmt->fetch();

                if (!$payment) {
                    throw new RuntimeException(
                        'Payment record was not found.'
                    );
                }

                if ($payment['payment_status'] !== 'pending') {
                    throw new RuntimeException(
                        'This payment has already been processed.'
                    );
                }

                if (
                    !in_array(
                        $payment['invoice_status'],
                        ['pending', 'overdue'],
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'The invoice is no longer available for verification.'
                    );
                }

                if (
                    !in_array(
                        $payment['registration_status'],
                        ['pending_payment', 'payment_submitted'],
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'The registration is no longer awaiting payment verification.'
                    );
                }

                if (
                    (float) $payment['payment_amount'] !==
                    (float) $payment['invoice_amount']
                ) {
                    throw new RuntimeException(
                        'Payment amount does not match the invoice amount.'
                    );
                }

                if (
                    $payment['payment_currency'] !==
                    $payment['invoice_currency']
                ) {
                    throw new RuntimeException(
                        'Payment currency does not match the invoice currency.'
                    );
                }

                $stmt = $db->prepare(
                    "SELECT id
                     FROM payment_verifications
                     WHERE payment_id = :payment_id
                       AND decision = 'pending'
                     ORDER BY id DESC
                     LIMIT 1
                     FOR UPDATE"
                );

                $stmt->execute([
                    'payment_id' => $paymentId
                ]);

                $verification = $stmt->fetch();

                $adminId = $_SESSION['admin']['id']
                    ?? $_SESSION['admin_id']
                    ?? null;

                if ($decision === 'approved') {

                    $stmt = $db->prepare(
                        "UPDATE payments
                         SET status = 'confirmed',
                             verified_by = :admin_id,
                             verified_at = NOW()
                         WHERE id = :payment_id
                           AND status = 'pending'"
                    );

                    $stmt->execute([
                        'admin_id' => $adminId,
                        'payment_id' => $paymentId
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException(
                            'Payment could not be confirmed.'
                        );
                    }

                    $stmt = $db->prepare(
                        "UPDATE invoices
                         SET status = 'paid',
                             paid_at = NOW()
                         WHERE id = :invoice_id
                           AND status IN ('pending', 'overdue')"
                    );

                    $stmt->execute([
                        'invoice_id' => $payment['invoice_id']
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException(
                            'Invoice status could not be updated.'
                        );
                    }

                    $stmt = $db->prepare(
                        "UPDATE registrations
                         SET status = 'paid'
                         WHERE id = :registration_id"
                    );

                    $stmt->execute([
                        'registration_id' => $payment['registration_id']
                    ]);

                    $successMessage =
                        'Payment approved. Invoice and registration are now marked as paid.';

                } else {

                    $stmt = $db->prepare(
                        "UPDATE payments
                         SET status = 'failed',
                             verified_by = :admin_id,
                             verified_at = NOW()
                         WHERE id = :payment_id
                           AND status = 'pending'"
                    );

                    $stmt->execute([
                        'admin_id' => $adminId,
                        'payment_id' => $paymentId
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException(
                            'Payment rejection could not be saved.'
                        );
                    }

                    $stmt = $db->prepare(
                        "UPDATE registrations
                         SET status = 'pending_payment'
                         WHERE id = :registration_id"
                    );

                    $stmt->execute([
                        'registration_id' => $payment['registration_id']
                    ]);

                    $successMessage =
                        'Payment rejected. The registration is awaiting a new payment submission.';
                }

                if ($verification) {

                    $stmt = $db->prepare(
                        "UPDATE payment_verifications
                         SET decision = :decision,
                             verified_by = :admin_id,
                             notes = :notes
                         WHERE id = :verification_id
                           AND decision = 'pending'"
                    );

                    $stmt->execute([
                        'decision' => $decision,
                        'admin_id' => $adminId,
                        'notes' => $notes !== '' ? $notes : null,
                        'verification_id' => $verification['id']
                    ]);

                } else {

                    $stmt = $db->prepare(
                        "INSERT INTO payment_verifications (
                            payment_id,
                            verification_method,
                            decision,
                            verified_by,
                            notes
                        ) VALUES (
                            :payment_id,
                            'manual',
                            :decision,
                            :admin_id,
                            :notes
                        )"
                    );

                    $stmt->execute([
                        'payment_id' => $paymentId,
                        'decision' => $decision,
                        'admin_id' => $adminId,
                        'notes' => $notes !== '' ? $notes : null
                    ]);
                }

                $db->commit();

                $message = $successMessage;

            } catch (Throwable $e) {

                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                if ($e instanceof RuntimeException) {

                    $error = $e->getMessage();

                } else {

                    error_log(
                        'Payment verification error: ' . $e->getMessage()
                    );

                    $error =
                        'An unexpected error occurred during verification.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Fetch pending payments
|--------------------------------------------------------------------------
*/

$stmt = $db->query(
    "SELECT
        p.id AS payment_id,
        p.transaction_reference,
        p.amount,
        p.currency,
        p.status AS payment_status,
        p.proof_file_path,
        p.created_at,

        i.invoice_number,
        i.payment_reference,

        r.registration_code,
        r.registration_type,
        r.group_size,

        t.title AS training_title,

        pc.channel_name,
        pc.provider_name,

        pv.notes AS submission_notes

     FROM payments p

     INNER JOIN invoices i
        ON i.id = p.invoice_id

     INNER JOIN registrations r
        ON r.id = i.registration_id

     INNER JOIN trainings t
        ON t.id = r.training_id

     LEFT JOIN payment_channels pc
        ON pc.id = p.payment_channel_id

     LEFT JOIN payment_verifications pv
        ON pv.id = (
            SELECT MAX(pv2.id)
            FROM payment_verifications pv2
            WHERE pv2.payment_id = p.id
        )

     WHERE p.status = 'pending'

     ORDER BY p.created_at ASC"
);

$pendingPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Verification dashboard statistics
|--------------------------------------------------------------------------
*/

$pendingCount = count($pendingPayments);

$pendingAmount = 0;

foreach ($pendingPayments as $pendingPayment) {
    $pendingAmount += (float) $pendingPayment['amount'];
}

$pageTitle = 'Payment Verification';

require __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — PAYMENT VERIFICATION
   Premium corporate interface — self-contained, scoped to .verification-page
   ========================================================================== */

.verification-page {
    --vf-surface:         #FFFFFF;
    --vf-surface-tint:    #F5F9FF;
    --vf-border:          #E3EAF4;
    --vf-border-strong:   #C9DBF3;
    --vf-border-hairline: #EEF2F8;

    --vf-heading:         #142B52;
    --vf-text:            #44546B;
    --vf-muted:           #7C8CA4;
    --vf-faint:           #A0AEC0;

    --vf-blue:            #1769C2;
    --vf-blue-deep:       #123B73;
    --vf-blue-soft:       #EAF2FF;
    --vf-blue-glow:       rgba(23, 105, 194, 0.07);

    --vf-green:           #159B72;
    --vf-green-soft:      #E6F7F0;
    --vf-green-deep:      #0F7A59;

    --vf-orange:          #EF941D;
    --vf-orange-soft:     #FFF3DF;
    --vf-orange-deep:     #B4690A;

    --vf-red:             #E94B61;
    --vf-red-soft:        #FFF0F2;
    --vf-red-deep:        #C62F46;

    --vf-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --vf-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --vf-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --vf-radius:          14px;
    --vf-radius-sm:       10px;

    --vf-ease:            cubic-bezier(.2, .7, .2, 1);
    --vf-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--vf-text);
    animation: vfPageEnter 520ms var(--vf-ease) both;
}

.verification-page *,
.verification-page *::before,
.verification-page *::after {
    box-sizing: border-box;
}

.verification-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes vfPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes vfFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes vfFadeIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}

@keyframes vfModalEnter {
    from { opacity: 0; transform: translateY(24px) scale(0.94); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}


/* ---------- Page heading ---------- */

.verification-page .verification-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--vf-border);
    animation: vfFadeUp 560ms 40ms var(--vf-ease) both;
}

.verification-page .verification-heading .page-title {
    margin: 0;
    color: var(--vf-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.verification-page .verification-heading .page-description {
    margin: 10px 0 0;
    max-width: 620px;
    color: var(--vf-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.verification-page .verification-heading-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.verification-page .verification-back-button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid var(--vf-border);
    border-radius: var(--vf-radius-sm);
    background: var(--vf-surface);
    color: var(--vf-blue-deep);
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    transition:
        background-color 420ms var(--vf-ease-out),
        border-color 420ms var(--vf-ease-out),
        transform 420ms var(--vf-ease-out),
        box-shadow 420ms var(--vf-ease-out);
}

.verification-page .verification-back-button:hover {
    background: var(--vf-blue-soft);
    border-color: var(--vf-border-strong);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(20, 43, 82, .08);
    text-decoration: none;
}


/* ---------- Alerts ---------- */

.verification-page .verification-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: var(--vf-radius-sm);
    font: 500 12.5px/1.55 'Inter', system-ui, sans-serif;
    animation: vfFadeUp 520ms var(--vf-ease) both;
}

.verification-page .verification-alert-icon {
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    flex: 0 0 26px;
    border-radius: 50%;
    font-size: 13px;
    font-weight: 800;
}

.verification-page .verification-alert strong {
    display: block;
    margin-bottom: 2px;
    font-weight: 700;
}

.verification-page .verification-alert p {
    margin: 0;
}

.verification-page .verification-alert-success {
    border: 1px solid #CDECDD;
    background: var(--vf-green-soft);
    color: var(--vf-green-deep);
}

.verification-page .verification-alert-success .verification-alert-icon {
    background: #D3F0E0;
    color: var(--vf-green-deep);
}

.verification-page .verification-alert-danger {
    border: 1px solid #F5D5D5;
    background: var(--vf-red-soft);
    color: #A52A2A;
}

.verification-page .verification-alert-danger .verification-alert-icon {
    background: #F9DCDC;
    color: #A52A2A;
}


/* ---------- Stats ---------- */

.verification-page .verification-stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.verification-page .verification-stat-card {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 20px 20px 18px;
    border: 1px solid var(--vf-border);
    border-radius: var(--vf-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--vf-blue-glow) 0%, transparent 55%),
        var(--vf-surface);
    box-shadow: var(--vf-shadow-1);
    transition:
        transform 460ms var(--vf-ease-out),
        box-shadow 460ms var(--vf-ease-out),
        border-color 460ms var(--vf-ease-out);
    animation: vfFadeUp 600ms var(--vf-ease) both;
    will-change: transform, box-shadow;
}

.verification-page .verification-stat-card:nth-child(1) { animation-delay: 100ms; }
.verification-page .verification-stat-card:nth-child(2) { animation-delay: 140ms; }

.verification-page .verification-stat-card:hover {
    transform: translateY(-5px) scale(1.01);
    border-color: var(--vf-border-strong);
    box-shadow: var(--vf-shadow-lift);
}

.verification-page .verification-stat-icon {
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
        transform 460ms var(--vf-ease-out),
        box-shadow 460ms var(--vf-ease-out);
}

.verification-page .verification-stat-card:hover .verification-stat-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.verification-page .verification-icon-orange {
    background: var(--vf-orange-soft);
    color: var(--vf-orange-deep);
}

.verification-page .verification-icon-blue {
    background: var(--vf-blue-soft);
    color: var(--vf-blue);
}

.verification-page .stat-label {
    color: var(--vf-muted);
    font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    margin-bottom: 6px;
}

.verification-page .stat-value {
    color: var(--vf-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
    transition:
        color 460ms var(--vf-ease-out),
        transform 460ms var(--vf-ease-out);
}

.verification-page .verification-stat-card:hover .stat-value {
    color: var(--vf-blue);
    transform: translateX(2px);
}

.verification-page .verification-stat-card .page-description {
    margin: 6px 0 0;
    color: var(--vf-muted);
    font: 400 11.5px/1.45 'Inter', system-ui, sans-serif;
}


/* ---------- Verification List Panel ---------- */

.verification-page .verification-list-card {
    width: 100%;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--vf-border);
    border-radius: var(--vf-radius);
    background: var(--vf-surface);
    box-shadow: var(--vf-shadow-1);
    animation: vfFadeUp 600ms var(--vf-ease) both;
    transition:
        box-shadow 360ms var(--vf-ease-out),
        border-color 360ms var(--vf-ease-out);
}

.verification-page .verification-list-card:hover {
    border-color: var(--vf-border-strong);
    box-shadow: var(--vf-shadow-2);
}

.verification-page .verification-list-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--vf-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.verification-page .verification-list-header .pd-card-title {
    margin: 0;
    color: var(--vf-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.verification-page .verification-list-header .page-description {
    margin: 4px 0 0;
    color: var(--vf-muted);
    font: 400 12px/1.55 'Inter', system-ui, sans-serif;
}

.verification-page .verification-total-label {
    display: inline-flex;
    align-items: center;
    padding: 7px 13px;
    border: 1px solid var(--vf-border-strong);
    border-radius: 20px;
    background: var(--vf-blue-soft);
    color: var(--vf-blue-deep);
    font: 700 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgba(20, 43, 82, .04);
}


/* ---------- Toolbar ---------- */

.verification-page .verification-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 24px;
    border-bottom: 1px solid var(--vf-border-hairline);
}

.verification-page .verification-search {
    position: relative;
    flex: 1;
    max-width: 520px;
    min-width: 0;
}

.verification-page .verification-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 16px;
    height: 16px;
    color: var(--vf-muted);
    pointer-events: none;
}

.verification-page .verification-search input {
    width: 100%;
    min-height: 38px;
    padding: 7px 12px 7px 36px;
    border: 1px solid var(--vf-border);
    border-radius: var(--vf-radius-sm);
    background: #FFFFFF;
    color: var(--vf-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms var(--vf-ease),
        box-shadow 200ms var(--vf-ease);
}

.verification-page .verification-search input::placeholder {
    color: var(--vf-faint);
}

.verification-page .verification-search input:focus {
    outline: 0;
    border-color: var(--vf-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}


/* ---------- Table ---------- */

.verification-page .verification-table-body {
    padding: 0;
}

.verification-page .verification-table-wrapper {
    width: 100%;
    overflow-x: hidden;
    -webkit-overflow-scrolling: touch;
}

.verification-page .verification-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    table-layout: auto;
}

.verification-page .verification-table col:nth-child(1) { width: 14%; }
.verification-page .verification-table col:nth-child(2) { width: 16%; }
.verification-page .verification-table col:nth-child(3) { width: 11%; }
.verification-page .verification-table col:nth-child(4) { width: 16%; }
.verification-page .verification-table col:nth-child(5) { width: 10%; }
.verification-page .verification-table col:nth-child(6) { width: 33%; }

.verification-page .verification-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 11px 10px;
    border-bottom: 1px solid var(--vf-border);
    background: #F6F9FE;
    color: var(--vf-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
}

.verification-page .verification-table th:first-child,
.verification-page .verification-table td:first-child {
    padding-left: 24px;
}

.verification-page .verification-table th:last-child,
.verification-page .verification-table td:last-child {
    padding-right: 24px;
}

.verification-page .verification-table td {
    padding: 16px 10px;
    border-bottom: 1px solid var(--vf-border-hairline);
    color: var(--vf-text);
    font: 400 12px/1.45 'Inter', system-ui, sans-serif;
    vertical-align: top;
    overflow-wrap: break-word;
}

.verification-page .verification-table tbody tr {
    transition: background-color 400ms var(--vf-ease-out);
}

.verification-page .verification-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.verification-page .verification-table tbody tr:hover {
    background: #F7FAFE;
}

.verification-page .verification-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--vf-border-strong);
}

.verification-page .verification-table tbody tr:last-child td {
    border-bottom: 0;
}

.verification-page .verification-reference-cell strong {
    display: block;
    color: var(--vf-blue);
    font: 700 12px/1.35 'Inter', system-ui, sans-serif;
    overflow-wrap: break-word;
}

.verification-page .verification-reference-cell span {
    display: block;
    margin-top: 2px;
    color: var(--vf-heading);
    font: 600 11.5px/1.35 'Inter', system-ui, sans-serif;
}

.verification-page .verification-reference-cell small {
    display: block;
    margin-top: 4px;
    color: var(--vf-muted);
    font: 500 10.5px/1.4 'Manrope', 'Inter', sans-serif;
}

.verification-page .verification-training-cell {
    color: var(--vf-heading);
    font-size: 12px;
    line-height: 1.5;
    overflow-wrap: break-word;
}

.verification-page .verification-amount-cell strong {
    color: var(--vf-heading);
    font: 700 12.5px/1.3 'Inter', system-ui, sans-serif;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.verification-page .verification-payment-details strong {
    display: block;
    color: var(--vf-heading);
    font: 600 12px/1.4 'Inter', system-ui, sans-serif;
}

.verification-page .verification-payment-details small {
    display: block;
    margin-top: 2px;
    color: var(--vf-muted);
    font: 500 11px/1.4 'Manrope', 'Inter', sans-serif;
}

.verification-page .verification-payment-details span {
    display: block;
    margin-top: 4px;
    color: var(--vf-blue);
    font: 600 11.5px/1.4 'Manrope', 'Inter', sans-serif;
    overflow-wrap: anywhere;
}

/* Receipt trigger button (opens modal) */

.verification-page .verification-receipt-button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 34px;
    padding: 0 12px;
    border: 1px solid var(--vf-border-strong);
    border-radius: var(--vf-radius-sm);
    background: var(--vf-blue-soft);
    color: var(--vf-blue-deep);
    font: 700 11px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 220ms var(--vf-ease-out),
        border-color 220ms var(--vf-ease-out),
        color 220ms var(--vf-ease-out),
        transform 220ms var(--vf-ease-out),
        box-shadow 220ms var(--vf-ease-out);
}

.verification-page .verification-receipt-button i {
    font-size: 14px;
}

.verification-page .verification-receipt-button:hover {
    background: var(--vf-blue);
    border-color: var(--vf-blue);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(23, 105, 194, .22);
    text-decoration: none;
}

.verification-page .verification-receipt-button:focus-visible {
    outline: 2px solid var(--vf-blue);
    outline-offset: 2px;
}

.verification-page .verification-no-receipt {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 20px;
    background: var(--vf-border-hairline);
    color: var(--vf-muted);
    font: 600 10.5px/1 'Manrope', 'Inter', sans-serif;
    white-space: nowrap;
}

/* Decision form */

.verification-page .verification-decision-cell {
    min-width: 240px;
}

.verification-page .verification-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.verification-page .verification-form textarea {
    width: 100%;
    min-height: 56px;
    padding: 8px 10px;
    border: 1px solid var(--vf-border);
    border-radius: var(--vf-radius-sm);
    background: #FFFFFF;
    color: var(--vf-heading);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
    resize: vertical;
    transition:
        border-color 200ms var(--vf-ease),
        box-shadow 200ms var(--vf-ease);
}

.verification-page .verification-form textarea::placeholder {
    color: var(--vf-faint);
}

.verification-page .verification-form textarea:focus {
    outline: 0;
    border-color: var(--vf-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.verification-page .verification-form button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 34px;
    padding: 0 12px;
    border-radius: var(--vf-radius-sm);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    transition:
        background-color 220ms var(--vf-ease-out),
        border-color 220ms var(--vf-ease-out),
        color 220ms var(--vf-ease-out),
        transform 220ms var(--vf-ease-out),
        box-shadow 220ms var(--vf-ease-out);
}

.verification-page .verification-form button i {
    font-size: 13px;
}

.verification-page .verification-approve-button {
    border: 1px solid var(--vf-green);
    background: var(--vf-green-soft);
    color: var(--vf-green-deep);
}

.verification-page .verification-approve-button:hover {
    background: var(--vf-green);
    border-color: var(--vf-green);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(21, 155, 114, .22);
}

.verification-page .verification-reject-button {
    border: 1px solid #F5D5D5;
    background: var(--vf-red-soft);
    color: var(--vf-red-deep);
}

.verification-page .verification-reject-button:hover {
    background: var(--vf-red);
    border-color: var(--vf-red);
    color: #FFFFFF;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(233, 75, 97, .22);
}


/* ---------- Empty / No results ---------- */

.verification-page .verification-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 56px 24px;
    border-top: 1px solid var(--vf-border-hairline);
    background: var(--vf-surface-tint);
    text-align: center;
}

.verification-page .verification-empty-icon {
    width: 56px;
    height: 56px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--vf-green-soft);
    color: var(--vf-green-deep);
    font-size: 26px;
}

.verification-page .verification-empty h3 {
    margin: 0;
    color: var(--vf-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
}

.verification-page .verification-empty p {
    max-width: 440px;
    margin: 0;
    color: var(--vf-muted);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}

.verification-page .verification-no-results {
    padding: 30px 24px;
    border-top: 1px solid var(--vf-border-hairline);
    text-align: center;
    color: var(--vf-muted);
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
}

.verification-page .verification-no-results[hidden] {
    display: none;
}


/* ==========================================================================
   RECEIPT PREVIEW MODAL — portal at body level
   ========================================================================== */

.vf-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: none;
    place-items: center;
    padding: 20px;
    background: rgba(20, 43, 82, 0.5);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
    animation: vfFadeIn 280ms cubic-bezier(.22, 1, .36, 1) both;
}

.vf-modal-backdrop.is-open {
    display: grid;
}

.vf-modal {
    width: 100%;
    max-width: 820px;
    max-height: calc(100vh - 40px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #E3EAF4;
    border-radius: 14px;
    background: #FFFFFF;
    box-shadow:
        0 8px 24px rgba(20, 43, 82, .14),
        0 32px 64px rgba(20, 43, 82, .16);
    animation: vfModalEnter 380ms cubic-bezier(.22, 1, .36, 1) both;
}

.vf-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 20px;
    border-bottom: 1px solid #EEF2F8;
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
    flex-shrink: 0;
}

.vf-modal-header-text {
    min-width: 0;
}

.vf-modal-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 4px;
    color: #1769C2;
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.vf-modal-eyebrow::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: #1769C2;
}

.vf-modal-header h2 {
    margin: 0;
    color: #142B52;
    font: 700 15px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.vf-modal-close {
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

.vf-modal-close:hover {
    background: #FFF0F2;
    border-color: #F5D5D5;
    color: #C62F46;
    transform: rotate(90deg) scale(1.06);
    box-shadow: 0 4px 12px rgba(233, 75, 97, .18);
}

.vf-modal-close:active {
    transform: rotate(90deg) scale(0.96);
}

.vf-modal-close:focus-visible {
    outline: 2px solid #1769C2;
    outline-offset: 2px;
}

.vf-modal-close i {
    font-size: 20px;
    line-height: 1;
}


/* Metadata strip inside modal */

.vf-modal-meta {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0;
    border-bottom: 1px solid #EEF2F8;
    background: #F5F9FF;
    flex-shrink: 0;
}

.vf-modal-meta-item {
    padding: 12px 16px;
    border-right: 1px solid #E3EAF4;
    min-width: 0;
}

.vf-modal-meta-item:last-child {
    border-right: 0;
}

.vf-modal-meta-label {
    display: block;
    margin-bottom: 4px;
    color: #7C8CA4;
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.vf-modal-meta-value {
    display: block;
    color: #142B52;
    font: 600 12px/1.35 'Inter', system-ui, sans-serif;
    overflow-wrap: anywhere;
}

.vf-modal-meta-value.is-amount {
    font: 800 13px/1.2 'Inter', system-ui, sans-serif;
    color: #123B73;
    font-variant-numeric: tabular-nums;
}


/* Preview area */

.vf-modal-preview {
    position: relative;
    flex: 1;
    min-height: 280px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #F0F3F8;
    overflow: hidden;
}

.vf-modal-preview img,
.vf-modal-preview iframe {
    display: block;
    max-width: 100%;
    max-height: 100%;
    width: 100%;
    height: 100%;
    border: 0;
    object-fit: contain;
    background: #FFFFFF;
}

.vf-modal-preview iframe {
    height: 560px;
}

.vf-modal-preview-loading {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    color: #7C8CA4;
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    background: #F0F3F8;
}

.vf-modal-preview-loading i {
    font-size: 26px;
    color: #1769C2;
    animation: vfSpin 900ms linear infinite;
}

@keyframes vfSpin {
    from { transform: rotate(0); }
    to   { transform: rotate(360deg); }
}

.vf-modal-preview-error {
    display: none;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 32px 24px;
    color: #7C8CA4;
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
    text-align: center;
}

.vf-modal-preview-error.is-visible {
    display: flex;
}

.vf-modal-preview-error i {
    font-size: 34px;
    color: #C62F46;
}

.vf-modal-preview-error strong {
    color: #142B52;
    font: 700 13px/1.4 'Inter', system-ui, sans-serif;
}


/* Footer */

.vf-modal-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 20px;
    border-top: 1px solid #EEF2F8;
    background: #FFFFFF;
    flex-shrink: 0;
}

.vf-modal-footer-left,
.vf-modal-footer-right {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.vf-modal-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 38px;
    padding: 0 15px;
    border-radius: 10px;
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 240ms cubic-bezier(.22, 1, .36, 1),
        border-color 240ms cubic-bezier(.22, 1, .36, 1),
        color 240ms cubic-bezier(.22, 1, .36, 1),
        transform 240ms cubic-bezier(.22, 1, .36, 1),
        box-shadow 240ms cubic-bezier(.22, 1, .36, 1);
}

.vf-modal-btn i {
    font-size: 14px;
}

.vf-modal-btn-primary {
    border: 1px solid #1769C2;
    background: #1769C2;
    color: #FFFFFF;
}

.vf-modal-btn-primary:hover {
    background: #123B73;
    border-color: #123B73;
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
    text-decoration: none;
}

.vf-modal-btn-secondary {
    border: 1px solid #E3EAF4;
    background: #FFFFFF;
    color: #123B73;
}

.vf-modal-btn-secondary:hover {
    background: #EAF2FF;
    border-color: #C9DBF3;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(20, 43, 82, .08);
    text-decoration: none;
}

.vf-modal-btn:active {
    transform: translateY(0);
    box-shadow: none;
}

.vf-modal-btn:focus-visible {
    outline: 2px solid #1769C2;
    outline-offset: 2px;
}


/* ---------- Responsive ---------- */

@media (max-width: 1100px) {
    .verification-page .verification-table col:nth-child(1) { width: 15%; }
    .verification-page .verification-table col:nth-child(2) { width: 16%; }
    .verification-page .verification-table col:nth-child(3) { width: 11%; }
    .verification-page .verification-table col:nth-child(4) { width: 16%; }
    .verification-page .verification-table col:nth-child(5) { width: 10%; }
    .verification-page .verification-table col:nth-child(6) { width: 32%; }
}

@media (max-width: 900px) {
    .verification-page .verification-heading {
        flex-direction: column;
        gap: 14px;
    }

    .verification-page .verification-heading .page-title {
        font-size: 22px;
    }

    .verification-page .verification-toolbar {
        padding: 14px 16px;
    }

    .verification-page .verification-search {
        max-width: none;
    }

    .verification-page .verification-list-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 16px;
    }

    .vf-modal-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vf-modal-meta-item:nth-child(2n) {
        border-right: 0;
    }

    .vf-modal-meta-item:nth-child(-n+2) {
        border-bottom: 1px solid #E3EAF4;
    }
}

@media (max-width: 800px) {
    .verification-page {
        padding: 18px 0 40px;
    }

    .verification-page .verification-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .verification-page .verification-stat-card {
        padding: 16px;
    }

    .verification-page .verification-table-wrapper {
        overflow-x: visible;
    }

    .verification-page .verification-table,
    .verification-page .verification-table tbody,
    .verification-page .verification-table tr,
    .verification-page .verification-table td {
        display: block;
        width: 100%;
    }

    .verification-page .verification-table {
        table-layout: auto;
    }

    .verification-page .verification-table colgroup,
    .verification-page .verification-table thead {
        display: none;
    }

    .verification-page .verification-table tbody {
        padding: 14px;
    }

    .verification-page .verification-table tbody tr {
        margin-bottom: 14px;
        padding: 6px 16px;
        border: 1px solid var(--vf-border);
        border-radius: 12px;
        background: #FFFFFF;
        box-shadow: var(--vf-shadow-1);
    }

    .verification-page .verification-table tbody tr:last-child {
        margin-bottom: 0;
    }

    .verification-page .verification-table tbody tr:nth-child(even) {
        background: #FFFFFF;
    }

    .verification-page .verification-table tbody tr:hover {
        background: #FFFFFF;
    }

    .verification-page .verification-table tbody tr:hover td:first-child {
        box-shadow: none;
    }

    .verification-page .verification-table td,
    .verification-page .verification-table td:first-child,
    .verification-page .verification-table td:last-child {
        display: grid;
        grid-template-columns: minmax(110px, 38%) minmax(0, 1fr);
        gap: 12px;
        align-items: flex-start;
        padding: 12px 0;
        border-bottom: 1px solid var(--vf-border-hairline);
        font-size: 12px;
    }

    .verification-page .verification-table td:last-child {
        border-bottom: 0;
    }

    .verification-page .verification-table td::before {
        content: attr(data-label);
        color: var(--vf-muted);
        font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
        letter-spacing: 0.4px;
        text-transform: uppercase;
    }

    .verification-page .verification-decision-cell {
        min-width: 0;
    }

    .verification-page .verification-form {
        width: 100%;
    }

    .vf-modal {
        max-width: 100%;
    }

    .vf-modal-preview {
        min-height: 220px;
    }

    .vf-modal-preview iframe {
        height: 380px;
    }

    .vf-modal-footer {
        flex-direction: column;
        align-items: stretch;
    }

    .vf-modal-footer-left,
    .vf-modal-footer-right {
        width: 100%;
        flex-direction: column;
        align-items: stretch;
    }

    .vf-modal-btn {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .verification-page *,
    .verification-page *::before,
    .verification-page *::after,
    .vf-modal-backdrop *,
    .vf-modal-backdrop *::before,
    .vf-modal-backdrop *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="verification-page">

    <!-- PAGE HEADING -->

    <section class="verification-heading">

        <div>
            <h1 class="page-title">Payment Verification</h1>

            <p class="page-description">
                Review submitted payment evidence and approve or reject transactions.
            </p>
        </div>

        <div class="verification-heading-actions">

            <a
                href="<?= e(BASE_URL) ?>/admin/payments/index.php"
                class="verification-back-button"
            >
                <i class="bx bx-left-arrow-alt" aria-hidden="true"></i>
                Back to Payments
            </a>

        </div>

    </section>


    <!-- VERIFICATION ALERTS -->

    <?php if ($message): ?>

        <div class="verification-alert verification-alert-success">
            <span class="verification-alert-icon" aria-hidden="true">
                <i class="bx bx-check"></i>
            </span>

            <div>
                <strong>Verification Completed</strong>
                <p><?= e($message) ?></p>
            </div>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="verification-alert verification-alert-danger">
            <span class="verification-alert-icon" aria-hidden="true">
                <i class="bx bx-error"></i>
            </span>

            <div>
                <strong>Verification Error</strong>
                <p><?= e($error) ?></p>
            </div>
        </div>

    <?php endif; ?>


    <!-- VERIFICATION STATISTICS -->

    <section class="verification-stats" aria-label="Verification summary">

        <article class="verification-stat-card">

            <div class="verification-stat-icon verification-icon-orange" aria-hidden="true">
                <i class="bx bx-time-five"></i>
            </div>

            <div class="stat-label">Pending Verification</div>

            <div class="stat-value">
                <?= number_format($pendingCount) ?>
            </div>

            <p class="page-description">
                Transactions awaiting review
            </p>

        </article>

        <article class="verification-stat-card">

            <div class="verification-stat-icon verification-icon-blue" aria-hidden="true">
                <i class="bx bx-money"></i>
            </div>

            <div class="stat-label">Pending Amount</div>

            <div class="stat-value verification-money-value">
                TZS <?= e(number_format($pendingAmount, 0)) ?>
            </div>

            <p class="page-description">
                Total amount awaiting verification
            </p>

        </article>

    </section>


    <!-- PAYMENT VERIFICATION QUEUE -->

    <section class="verification-list-card">

        <div class="verification-list-header">

            <div>
                <h2 class="pd-card-title">Payments Awaiting Verification</h2>

                <p class="page-description">
                    Review transaction details and supporting receipts before making a decision.
                </p>
            </div>

            <div class="verification-total-label">
                <?= number_format($pendingCount) ?> Pending
            </div>

        </div>


        <div class="verification-toolbar">

            <div class="verification-search">

                <svg class="verification-search-icon"
                     viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16 16 4 4"/>
                </svg>

                <input
                    type="search"
                    id="verificationSearch"
                    placeholder="Search invoice, registration or reference..."
                    aria-label="Search pending payments"
                >

            </div>

        </div>


        <div class="verification-table-body">

            <?php if (empty($pendingPayments)): ?>

                <div class="verification-empty">

                    <div class="verification-empty-icon" aria-hidden="true">
                        <i class="bx bx-check"></i>
                    </div>

                    <h3>No Pending Payments</h3>

                    <p>
                        There are currently no payments awaiting verification.
                        Newly submitted payments will appear here.
                    </p>

                </div>

            <?php else: ?>

                <div class="verification-table-wrapper">

                    <table class="verification-table">

                        <colgroup>
                            <col><col><col><col><col><col>
                        </colgroup>

                        <thead>
                            <tr>
                                <th>Invoice / Registration</th>
                                <th>Training Programme</th>
                                <th>Amount</th>
                                <th>Payment Details</th>
                                <th>Receipt</th>
                                <th>Verification Decision</th>
                            </tr>
                        </thead>

                        <tbody id="verificationTableBody">

                            <?php foreach ($pendingPayments as $payment): ?>

                                <?php
                                $submittedTimestamp = !empty($payment['created_at'])
                                    ? strtotime($payment['created_at'])
                                    : false;

                                $hasProof = !empty($payment['proof_file_path']);
                                ?>

                                <tr class="verification-row">

                                    <td class="verification-reference-cell" data-label="Invoice / Registration">

                                        <strong>
                                            <?= e($payment['invoice_number']) ?>
                                        </strong>

                                        <span>
                                            <?= e($payment['registration_code']) ?>
                                        </span>

                                        <small>
                                            <?= e(ucwords(str_replace('_', ' ', $payment['registration_type']))) ?>
                                            &middot;
                                            <?= (int) $payment['group_size'] ?>
                                            participant(s)
                                        </small>

                                    </td>

                                    <td class="verification-training-cell" data-label="Training Programme">
                                        <?= e($payment['training_title']) ?>
                                    </td>

                                    <td class="verification-amount-cell" data-label="Amount">

                                        <strong>
                                            <?= e($payment['currency']) ?>
                                            <?= e(number_format((float) $payment['amount'], 2)) ?>
                                        </strong>

                                    </td>

                                    <td class="verification-payment-details" data-label="Payment Details">

                                        <strong>
                                            <?= e($payment['channel_name'] ?? 'Unknown channel') ?>
                                        </strong>

                                        <?php if (!empty($payment['provider_name'])): ?>
                                            <small>
                                                <?= e($payment['provider_name']) ?>
                                            </small>
                                        <?php endif; ?>

                                        <span>
                                            <?= e($payment['transaction_reference'] ?? 'No transaction reference') ?>
                                        </span>

                                        <small>
                                            Submitted:
                                            <?= $submittedTimestamp !== false
                                                ? e(date('M j, Y · H:i', $submittedTimestamp))
                                                : '—'
                                            ?>
                                        </small>

                                    </td>

                                    <td class="verification-receipt-cell" data-label="Receipt">

                                        <?php if ($hasProof): ?>

                                            <button
                                                type="button"
                                                class="verification-receipt-button"
                                                data-receipt-open
                                                data-payment-id="<?= (int) $payment['payment_id'] ?>"
                                                data-invoice="<?= e($payment['invoice_number']) ?>"
                                                data-registration="<?= e($payment['registration_code']) ?>"
                                                data-training="<?= e($payment['training_title']) ?>"
                                                data-amount="<?= e($payment['currency']) ?> <?= e(number_format((float) $payment['amount'], 2)) ?>"
                                                data-channel="<?= e($payment['channel_name'] ?? 'Unknown channel') ?>"
                                                data-submitted="<?= $submittedTimestamp !== false ? e(date('M j, Y · H:i', $submittedTimestamp)) : '—' ?>"
                                            >
                                                <i class="bx bx-receipt" aria-hidden="true"></i>
                                                View Receipt
                                            </button>

                                        <?php else: ?>

                                            <span class="verification-no-receipt">
                                                No receipt attached
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="verification-decision-cell" data-label="Verification Decision">

                                        <form
                                            method="POST"
                                            class="verification-form"
                                            data-payment-id="<?= (int) $payment['payment_id'] ?>"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int) $payment['payment_id'] ?>"
                                            >

                                            <textarea
                                                name="notes"
                                                maxlength="5000"
                                                placeholder="Verification notes. Required when rejecting."
                                                aria-label="Verification notes"
                                            ></textarea>

                                            <button
                                                type="submit"
                                                name="decision"
                                                value="approved"
                                                class="verification-approve-button"
                                            >
                                                <i class="bx bx-check" aria-hidden="true"></i>
                                                Approve Payment
                                            </button>

                                            <button
                                                type="submit"
                                                name="decision"
                                                value="rejected"
                                                class="verification-reject-button"
                                            >
                                                <i class="bx bx-x" aria-hidden="true"></i>
                                                Reject Payment
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div id="verificationNoResults" class="verification-no-results" hidden>
                    <p>No pending payments match your search.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</div>


<!-- ==========================================================================
     RECEIPT PREVIEW MODAL — body-level portal (never clipped)
     ========================================================================== -->

<div class="vf-modal-backdrop" id="receiptModal" aria-hidden="true">

    <div class="vf-modal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">

        <div class="vf-modal-header">

            <div class="vf-modal-header-text">
                <div class="vf-modal-eyebrow">Payment Receipt</div>
                <h2 id="receiptModalTitle">Receipt Preview</h2>
            </div>

            <button
                type="button"
                class="vf-modal-close"
                id="receiptModalClose"
                aria-label="Close receipt preview"
            >
                <i class="bx bx-x" aria-hidden="true"></i>
            </button>

        </div>

        <div class="vf-modal-meta">

            <div class="vf-modal-meta-item">
                <span class="vf-modal-meta-label">Invoice</span>
                <span class="vf-modal-meta-value" id="receiptMetaInvoice">—</span>
            </div>

            <div class="vf-modal-meta-item">
                <span class="vf-modal-meta-label">Registration</span>
                <span class="vf-modal-meta-value" id="receiptMetaRegistration">—</span>
            </div>

            <div class="vf-modal-meta-item">
                <span class="vf-modal-meta-label">Amount</span>
                <span class="vf-modal-meta-value is-amount" id="receiptMetaAmount">—</span>
            </div>

            <div class="vf-modal-meta-item">
                <span class="vf-modal-meta-label">Submitted</span>
                <span class="vf-modal-meta-value" id="receiptMetaSubmitted">—</span>
            </div>

        </div>

        <div class="vf-modal-preview" id="receiptPreview">

            <div class="vf-modal-preview-loading" id="receiptPreviewLoading">
                <i class="bx bx-loader-alt" aria-hidden="true"></i>
                Loading receipt preview…
            </div>

            <div class="vf-modal-preview-error" id="receiptPreviewError">
                <i class="bx bx-error-circle" aria-hidden="true"></i>
                <strong>Preview unavailable</strong>
                <span>Open in a new tab to view the receipt file.</span>
            </div>

        </div>

        <div class="vf-modal-footer">

            <div class="vf-modal-footer-left">
                <a
                    href="#"
                    class="vf-modal-btn vf-modal-btn-secondary"
                    id="receiptOpenNewTab"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <i class="bx bx-link-external" aria-hidden="true"></i>
                    Open in New Tab
                </a>
            </div>

            <div class="vf-modal-footer-right">
                <button
                    type="button"
                    class="vf-modal-btn vf-modal-btn-secondary"
                    id="receiptModalCloseBtn"
                >
                    Close
                </button>
            </div>

        </div>

    </div>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ------------------------------------------------------------------
       1. Search filter for verification rows
       ------------------------------------------------------------------ */
    const searchInput = document.getElementById('verificationSearch');
    const rows = document.querySelectorAll('.verification-row');
    const noResults = document.getElementById('verificationNoResults');

    if (searchInput) {

        searchInput.addEventListener('input', function () {

            const searchTerm = searchInput.value.toLowerCase().trim();

            let visibleCount = 0;

            rows.forEach(function (row) {

                const matches = row.textContent
                    .toLowerCase()
                    .includes(searchTerm);

                row.style.display = matches ? '' : 'none';

                if (matches) {
                    visibleCount++;
                }

            });

            if (noResults) {
                noResults.hidden = visibleCount !== 0;
            }

        });

    }

    /* ------------------------------------------------------------------
       2. Decision form submit confirmation
       ------------------------------------------------------------------ */
    document.querySelectorAll('.verification-form').forEach(function (form) {

        form.addEventListener('submit', function (event) {

            const submitter = event.submitter;

            if (!submitter) {
                return;
            }

            const decision = submitter.value;
            const notes = form.querySelector('textarea[name="notes"]');

            if (decision === 'rejected' && !notes.value.trim()) {

                event.preventDefault();

                notes.focus();
                notes.setCustomValidity(
                    'Please provide a reason for rejecting this payment.'
                );
                notes.reportValidity();

                return;
            }

            notes.setCustomValidity('');

            if (decision === 'approved') {

                if (!confirm(
                    'Confirm that this payment has been received and verified?'
                )) {
                    event.preventDefault();
                }

            } else if (decision === 'rejected') {

                if (!confirm(
                    'Are you sure you want to reject this payment?'
                )) {
                    event.preventDefault();
                }

            }

        });

    });

    /* ------------------------------------------------------------------
       3. Receipt preview modal
       ------------------------------------------------------------------ */
    const modal = document.getElementById('receiptModal');
    const modalTitle = document.getElementById('receiptModalTitle');
    const modalClose = document.getElementById('receiptModalClose');
    const modalCloseBtn = document.getElementById('receiptModalCloseBtn');
    const preview = document.getElementById('receiptPreview');
    const previewLoading = document.getElementById('receiptPreviewLoading');
    const previewError = document.getElementById('receiptPreviewError');
    const openNewTab = document.getElementById('receiptOpenNewTab');

    const metaInvoice = document.getElementById('receiptMetaInvoice');
    const metaRegistration = document.getElementById('receiptMetaRegistration');
    const metaAmount = document.getElementById('receiptMetaAmount');
    const metaSubmitted = document.getElementById('receiptMetaSubmitted');

    if (!modal) {
        return;
    }

    function clearPreviewContent() {
        preview.querySelectorAll('img, iframe').forEach(function (el) {
            el.remove();
        });
        if (previewLoading) previewLoading.style.display = '';
        if (previewError) previewError.classList.remove('is-visible');
    }

    function showPreviewError() {
        if (previewLoading) previewLoading.style.display = 'none';
        if (previewError) previewError.classList.add('is-visible');
    }

    function openReceiptModal(btn) {
        const paymentId = btn.dataset.paymentId || '';
        const receiptUrl = '<?= e(BASE_URL) ?>/admin/payments/receipt.php?id=' + encodeURIComponent(paymentId);

        /* Metadata */
        if (modalTitle) modalTitle.textContent = 'Receipt Preview · Invoice ' + (btn.dataset.invoice || '');
        if (metaInvoice) metaInvoice.textContent = btn.dataset.invoice || '—';
        if (metaRegistration) metaRegistration.textContent = btn.dataset.registration || '—';
        if (metaAmount) metaAmount.textContent = btn.dataset.amount || '—';
        if (metaSubmitted) metaSubmitted.textContent = btn.dataset.submitted || '—';
        if (openNewTab) openNewTab.href = receiptUrl;

        /* Clear previous preview */
        clearPreviewContent();

        /* Heuristic: assume image first; if it fails to load, try iframe (PDF) */
        const img = document.createElement('img');
        img.alt = 'Payment receipt';
        img.loading = 'eager';

        img.addEventListener('load', function () {
            if (previewLoading) previewLoading.style.display = 'none';
        });

        img.addEventListener('error', function () {
            /* Fallback: use iframe (works for PDF, and for images the browser handles) */
            img.remove();

            const iframe = document.createElement('iframe');
            iframe.src = receiptUrl;
            iframe.title = 'Payment receipt';
            iframe.loading = 'eager';

            iframe.addEventListener('load', function () {
                if (previewLoading) previewLoading.style.display = 'none';
            });

            iframe.addEventListener('error', function () {
                iframe.remove();
                showPreviewError();
            });

            preview.appendChild(iframe);

            /* Safety: if nothing loads in 6s, show error */
            window.setTimeout(function () {
                if (!preview.querySelector('iframe, img')) {
                    showPreviewError();
                }
            }, 6000);
        });

        img.src = receiptUrl;
        preview.appendChild(img);

        /* Safety: if no load event in 6s, show error */
        window.setTimeout(function () {
            if (preview.querySelector('img') && previewLoading && previewLoading.style.display !== 'none') {
                /* Still loading after 6s — show error as fallback */
                showPreviewError();
            }
        }, 6000);

        /* Open modal */
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        window.setTimeout(function () {
            if (modalClose) modalClose.focus();
        }, 380);
    }

    function closeReceiptModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        clearPreviewContent();
    }

    document.querySelectorAll('[data-receipt-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openReceiptModal(btn);
        });
    });

    if (modalClose) modalClose.addEventListener('click', closeReceiptModal);
    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeReceiptModal);

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeReceiptModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) {
            closeReceiptModal();
        }
    });

});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>