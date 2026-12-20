<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_permission('reports.financial');

$pdo = db();

$pageTitle = 'Financial Reports';

/*
|--------------------------------------------------------------------------
| Reporting period
|--------------------------------------------------------------------------
*/

$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

$error = '';

$validDate = static function (string $date): bool {
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};

if (!$validDate($startDate) || !$validDate($endDate)) {

    $error = 'Please select valid reporting dates.';
    $startDate = '';
    $endDate = '';

} elseif (
    $startDate !== '' &&
    $endDate !== '' &&
    $startDate > $endDate
) {

    $error = 'The start date cannot be later than the end date.';
    $startDate = '';
    $endDate = '';
}

/*
|--------------------------------------------------------------------------
| Separate PDO parameters for invoices and payments
|--------------------------------------------------------------------------
*/

$invoiceConditions = [];
$paymentConditions = [];

$invoiceParams = [];
$paymentParams = [];

if ($startDate !== '') {

    $invoiceConditions[] = 'DATE(i.issued_at) >= :invoice_start';
    $paymentConditions[] = 'DATE(p.created_at) >= :payment_start';

    $invoiceParams['invoice_start'] = $startDate;
    $paymentParams['payment_start'] = $startDate;
}

if ($endDate !== '') {

    $invoiceConditions[] = 'DATE(i.issued_at) <= :invoice_end';
    $paymentConditions[] = 'DATE(p.created_at) <= :payment_end';

    $invoiceParams['invoice_end'] = $endDate;
    $paymentParams['payment_end'] = $endDate;
}

$invoiceWhere = !empty($invoiceConditions)
    ? 'WHERE ' . implode(' AND ', $invoiceConditions)
    : '';

$paymentWhere = !empty($paymentConditions)
    ? 'WHERE ' . implode(' AND ', $paymentConditions)
    : '';

/*
|--------------------------------------------------------------------------
| Default report values
|--------------------------------------------------------------------------
*/

$invoiceStats = [
    'invoice_count' => 0,
    'total_invoiced' => 0,
    'paid_invoices' => 0,
    'outstanding_amount' => 0,
];

$paymentStats = [
    'payment_count' => 0,
    'confirmed_count' => 0,
    'confirmed_amount' => 0,
    'pending_count' => 0,
    'pending_amount' => 0,
    'failed_count' => 0,
    'failed_amount' => 0,
    'reversed_count' => 0,
    'refunded_count' => 0,
];

$paymentBreakdown = [];
$payments = [];

/*
|--------------------------------------------------------------------------
| Generate financial reports
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS invoice_count,

            COALESCE(SUM(i.amount), 0) AS total_invoiced,

            COALESCE(SUM(
                CASE
                    WHEN i.status = 'paid' THEN 1
                    ELSE 0
                END
            ), 0) AS paid_invoices,

            COALESCE(SUM(
                CASE
                    WHEN i.status IN ('pending', 'overdue')
                    THEN i.amount
                    ELSE 0
                END
            ), 0) AS outstanding_amount

        FROM invoices i

        $invoiceWhere
    ");

    $stmt->execute($invoiceParams);

    $invoiceStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: $invoiceStats;


    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS payment_count,

            COALESCE(SUM(
                CASE WHEN p.status = 'confirmed' THEN 1 ELSE 0 END
            ), 0) AS confirmed_count,

            COALESCE(SUM(
                CASE WHEN p.status = 'confirmed' THEN p.amount ELSE 0 END
            ), 0) AS confirmed_amount,

            COALESCE(SUM(
                CASE WHEN p.status = 'pending' THEN 1 ELSE 0 END
            ), 0) AS pending_count,

            COALESCE(SUM(
                CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END
            ), 0) AS pending_amount,

            COALESCE(SUM(
                CASE WHEN p.status = 'failed' THEN 1 ELSE 0 END
            ), 0) AS failed_count,

            COALESCE(SUM(
                CASE WHEN p.status = 'failed' THEN p.amount ELSE 0 END
            ), 0) AS failed_amount,

            COALESCE(SUM(
                CASE WHEN p.status = 'reversed' THEN 1 ELSE 0 END
            ), 0) AS reversed_count,

            COALESCE(SUM(
                CASE WHEN p.status = 'refunded' THEN 1 ELSE 0 END
            ), 0) AS refunded_count

        FROM payments p

        $paymentWhere
    ");

    $stmt->execute($paymentParams);

    $paymentStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: $paymentStats;


    $stmt = $pdo->prepare("
        SELECT
            p.status,
            COUNT(*) AS transaction_count,
            COALESCE(SUM(p.amount), 0) AS total_amount

        FROM payments p

        $paymentWhere

        GROUP BY p.status

        ORDER BY transaction_count DESC
    ");

    $stmt->execute($paymentParams);

    $paymentBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);


    $stmt = $pdo->prepare("
        SELECT
            p.id,
            p.transaction_reference,
            p.amount,
            p.currency,
            p.status,
            p.created_at,

            i.invoice_number,

            r.registration_code,

            t.title AS training_title,

            pc.channel_name

        FROM payments p

        INNER JOIN invoices i
            ON i.id = p.invoice_id

        INNER JOIN registrations r
            ON r.id = i.registration_id

        LEFT JOIN trainings t
            ON t.id = r.training_id

        LEFT JOIN payment_channels pc
            ON pc.id = p.payment_channel_id

        $paymentWhere

        ORDER BY p.id DESC

        LIMIT 100
    ");

    $stmt->execute($paymentParams);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('Financial report error: ' . $e->getMessage());

    http_response_code(500);

    exit('Unable to generate financial reports. Please try again later.');
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

$money = static function ($amount): string {
    return 'TZS ' . number_format((float) $amount, 2);
};

$formatDate = static function ($date): string {

    if (empty($date)) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('d M Y, h:i A');
    } catch (Throwable $e) {
        return '—';
    }
};

$statusClass = static function ($status): string {

    $classes = [
        'confirmed' => 'success',
        'pending' => 'warning',
        'failed' => 'danger',
        'reversed' => 'neutral',
        'refunded' => 'info',
    ];

    return $classes[$status] ?? 'neutral';
};

require __DIR__ . '/../includes/header.php';

?>

<div class="reports-page">

    <div class="financial-report-page">

        <div class="financial-page-heading">

            <div>
                <span class="financial-eyebrow">Reporting Centre</span>

                <h1>Financial Reports</h1>

                <p>
                    Monitor invoices, payment collections and outstanding balances.
                </p>
            </div>

            <a
                href="<?= e(BASE_URL) ?>/admin/reports/"
                class="financial-back-link"
            >
                <i class="bx bx-left-arrow-alt" aria-hidden="true"></i>
                Back to Reports
            </a>

        </div>


        <?php if ($error !== ''): ?>

            <div class="financial-alert">
                <?= e($error) ?>
            </div>

        <?php endif; ?>


        <section class="financial-filter-panel">

            <form method="GET" class="financial-filter-form">

                <div class="financial-filter-field">
                    <label for="financialStartDate">From Date</label>
                    <input
                        type="date"
                        id="financialStartDate"
                        name="start_date"
                        value="<?= e($startDate) ?>"
                    >
                </div>

                <div class="financial-filter-field">
                    <label for="financialEndDate">To Date</label>
                    <input
                        type="date"
                        id="financialEndDate"
                        name="end_date"
                        value="<?= e($endDate) ?>"
                    >
                </div>

                <button type="submit" class="financial-filter-btn">
                    Apply Filter
                </button>

                <a
                    href="<?= e(BASE_URL) ?>/admin/reports/financial.php"
                    class="financial-reset-btn"
                >
                    Reset
                </a>

            </form>

            <p class="financial-filter-note">
                Invoice figures use invoice issue dates. Payment figures use
                payment submission dates.
            </p>

        </section>


        <div class="financial-stats-grid">

            <div class="financial-stat-card">
                <div class="financial-stat-top">
                    <span>Total Invoiced</span>
                    <span class="financial-stat-icon icon-blue">
                        <i class="bx bx-receipt" aria-hidden="true"></i>
                    </span>
                </div>

                <strong>
                    <?= e($money($invoiceStats['total_invoiced'])) ?>
                </strong>

                <small>
                    <?= number_format((int) $invoiceStats['invoice_count']) ?>
                    invoices issued
                </small>
            </div>


            <div class="financial-stat-card">
                <div class="financial-stat-top">
                    <span>Confirmed Collections</span>
                    <span class="financial-stat-icon icon-green">
                        <i class="bx bx-check-circle" aria-hidden="true"></i>
                    </span>
                </div>

                <strong>
                    <?= e($money($paymentStats['confirmed_amount'])) ?>
                </strong>

                <small>
                    <?= number_format((int) $paymentStats['confirmed_count']) ?>
                    confirmed payments
                </small>
            </div>


            <div class="financial-stat-card">
                <div class="financial-stat-top">
                    <span>Outstanding Invoices</span>
                    <span class="financial-stat-icon icon-orange">
                        <i class="bx bx-time-five" aria-hidden="true"></i>
                    </span>
                </div>

                <strong>
                    <?= e($money($invoiceStats['outstanding_amount'])) ?>
                </strong>

                <small>
                    Pending and overdue invoice balances
                </small>
            </div>


            <div class="financial-stat-card">
                <div class="financial-stat-top">
                    <span>Paid Invoices</span>
                    <span class="financial-stat-icon icon-purple">
                        <i class="bx bx-badge-check" aria-hidden="true"></i>
                    </span>
                </div>

                <strong data-rp-count="<?= (int) $invoiceStats['paid_invoices'] ?>">
                    <?= number_format((int) $invoiceStats['paid_invoices']) ?>
                </strong>

                <small>
                    Invoices marked as paid
                </small>
            </div>

        </div>


        <section class="financial-panel">

            <div class="financial-panel-heading">

                <div>
                    <h2>Payment Status Overview</h2>
                    <p>
                        Summary of payment transactions within the selected period.
                    </p>
                </div>

                <span class="financial-total-transactions">
                    <?= number_format((int) $paymentStats['payment_count']) ?>
                    Transactions
                </span>

            </div>


            <div class="financial-status-grid">

                <?php foreach ($paymentBreakdown as $item): ?>

                    <?php
                    $status = $item['status'] ?? 'unknown';
                    $class = $statusClass($status);
                    ?>

                    <div class="financial-status-item">

                        <div>
                            <span class="financial-status-dot dot-<?= e($class) ?>"></span>
                            <strong><?= e(ucfirst($status)) ?></strong>
                        </div>

                        <strong>
                            <?= number_format((int) $item['transaction_count']) ?>
                        </strong>

                        <small>
                            <?= e($money($item['total_amount'])) ?>
                        </small>

                    </div>

                <?php endforeach; ?>


                <?php if (empty($paymentBreakdown)): ?>

                <div class="financial-empty-message financial-empty-message--centered">
                    <i class="bx bx-receipt" aria-hidden="true" style="font-size: 32px; color: var(--rp-muted); margin-bottom: 4px;"></i>
                    <div>No payment transactions found for this period.</div>
                </div>

            <?php endif; ?>

            </div>

        </section>


        <section class="financial-panel">

            <div class="financial-panel-heading">

                <div>
                    <h2>Payment Transactions</h2>
                    <p>
                        Latest payment submissions, up to 100 records.
                    </p>
                </div>

            </div>


            <?php if (empty($payments)): ?>

                <div class="financial-empty-message financial-empty-message--centered">
                    <i class="bx bx-file-blank" aria-hidden="true" style="font-size: 32px; color: var(--rp-muted); margin-bottom: 4px;"></i>
                    <div>No payment transactions have been recorded for this period.</div>
                </div>

            <?php else: ?>

                <div class="financial-table-wrapper">

                    <table class="financial-table">

                        <thead>
                            <tr>
                                <th>Transaction</th>
                                <th>Invoice</th>
                                <th>Training Programme</th>
                                <th>Payment Channel</th>
                                <th>Amount</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($payments as $payment): ?>

                                <?php
                                $status = $payment['status'] ?? 'pending';
                                ?>

                                <tr>

                                    <td>
                                        <strong class="financial-reference">
                                            <?= e($payment['transaction_reference'] ?: 'Not provided') ?>
                                        </strong>
                                        <small>
                                            <?= e($payment['registration_code']) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?= e($payment['invoice_number']) ?>
                                    </td>

                                    <td>
                                        <span class="financial-training-title">
                                            <?= e($payment['training_title'] ?? '—') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($payment['channel_name'] ?? '—') ?>
                                    </td>

                                    <td>
                                        <strong class="financial-amount">
                                            <?= e($money($payment['amount'])) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($formatDate($payment['created_at'])) ?>
                                    </td>

                                    <td>
                                        <span class="financial-status-badge badge-<?= e($statusClass($status)) ?>">
                                            <?= e(ucfirst($status)) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>


        <div class="financial-report-footnote">
            Financial figures are generated from the recorded invoices and
            payment transactions in PRIME DIPLOMATS.
        </div>

    </div>

</div>

<script src="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/reports.js?v=<?= htmlspecialchars((string) @filemtime(__DIR__ . '/../assets/reports.js')) ?>"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>