<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_permission('reports.registrations');

$admin = $_SESSION['admin'];
$db = db();

/*
|--------------------------------------------------------------------------
| Date Filters
|--------------------------------------------------------------------------
*/

$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo   = trim($_GET['date_to'] ?? '');

$errors = [];

$validateDate = static function (string $date): bool {
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
};

if (!$validateDate($dateFrom)) {
    $errors[] = 'Invalid start date.';
}

if (!$validateDate($dateTo)) {
    $errors[] = 'Invalid end date.';
}

if (
    $dateFrom !== '' &&
    $dateTo !== '' &&
    $dateFrom > $dateTo
) {
    $errors[] = 'The start date cannot be after the end date.';
}

$hasValidDates = empty($errors);

/*
|--------------------------------------------------------------------------
| Build Date Conditions
|--------------------------------------------------------------------------
*/

$dateCondition = '';
$params = [];

if ($hasValidDates && $dateFrom !== '') {
    $dateCondition .= ' AND r.registered_at >= :date_from';
    $params['date_from'] = $dateFrom . ' 00:00:00';
}

if ($hasValidDates && $dateTo !== '') {
    $dateCondition .= ' AND r.registered_at < DATE_ADD(:date_to, INTERVAL 1 DAY)';
    $params['date_to'] = $dateTo;
}

/*
|--------------------------------------------------------------------------
| Registration Summary
|--------------------------------------------------------------------------
*/

$summary = [
    'total' => 0,
    'individual' => 0,
    'group' => 0,
    'paid' => 0,
    'pending' => 0,
    'cancelled' => 0,
    'payment_submitted' => 0,
    'invitation_sent' => 0
];

$trainingReports = [];
$registrations = [];

if ($hasValidDates) {

    $summarySql = "
        SELECT
            COUNT(*) AS total,

            SUM(CASE
                WHEN r.registration_type = 'individual'
                THEN 1 ELSE 0
            END) AS individual,

            SUM(CASE
                WHEN r.registration_type = 'group'
                THEN 1 ELSE 0
            END) AS group_count,

            SUM(CASE
                WHEN r.status = 'paid'
                THEN 1 ELSE 0
            END) AS paid,

            SUM(CASE
                WHEN r.status = 'pending_payment'
                THEN 1 ELSE 0
            END) AS pending,

            SUM(CASE
                WHEN r.status = 'cancelled'
                THEN 1 ELSE 0
            END) AS cancelled,

            SUM(CASE
                WHEN r.status = 'payment_submitted'
                THEN 1 ELSE 0
            END) AS payment_submitted,

            SUM(CASE
                WHEN r.status = 'invitation_sent'
                THEN 1 ELSE 0
            END) AS invitation_sent

        FROM registrations r
        WHERE 1 = 1
        $dateCondition
    ";

    $stmt = $db->prepare($summarySql);
    $stmt->execute($params);

    $result = $stmt->fetch();

    if ($result) {
        $summary = [
            'total' => (int) $result['total'],
            'individual' => (int) $result['individual'],
            'group' => (int) $result['group_count'],
            'paid' => (int) $result['paid'],
            'pending' => (int) $result['pending'],
            'cancelled' => (int) $result['cancelled'],
            'payment_submitted' => (int) $result['payment_submitted'],
            'invitation_sent' => (int) $result['invitation_sent']
        ];
    }

    $trainingSql = "
        SELECT
            t.id,
            t.title,
            COUNT(r.id) AS total_registrations,

            SUM(CASE
                WHEN r.status IN ('paid', 'invitation_sent')
                THEN 1 ELSE 0
            END) AS paid_registrations,

            SUM(CASE
                WHEN r.status IN ('pending_payment', 'payment_submitted')
                THEN 1 ELSE 0
            END) AS pending_registrations,

            SUM(CASE
                WHEN r.status = 'cancelled'
                THEN 1 ELSE 0
            END) AS cancelled_registrations

        FROM trainings t

        LEFT JOIN registrations r
            ON r.training_id = t.id
            $dateCondition

        GROUP BY t.id, t.title

        ORDER BY total_registrations DESC, t.title ASC
    ";

    $stmt = $db->prepare($trainingSql);
    $stmt->execute($params);

    $trainingReports = $stmt->fetchAll();

    $registrationsSql = "
        SELECT
            r.id,
            r.registration_code,
            r.registration_type,
            r.group_name,
            r.group_size,
            r.status,
            r.registered_at,

            t.title AS training_title,

            p.full_name AS participant_name,
            p.email AS participant_email,
            p.phone AS participant_phone,
            p.organization AS participant_organization,

            i.invoice_number,
            i.amount AS invoice_amount,
            i.currency AS invoice_currency,
            i.status AS invoice_status

        FROM registrations r

        LEFT JOIN trainings t
            ON t.id = r.training_id

        LEFT JOIN registration_participants rp
            ON rp.registration_id = r.id
            AND rp.is_primary = 1

        LEFT JOIN participants p
            ON p.id = rp.participant_id

        LEFT JOIN invoices i
            ON i.registration_id = r.id

        WHERE 1 = 1
        $dateCondition

        ORDER BY r.registered_at DESC

        LIMIT 200
    ";

    $stmt = $db->prepare($registrationsSql);
    $stmt->execute($params);

    $registrations = $stmt->fetchAll();
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

$pageTitle = 'Registration Reports';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="reports-page">

    <div class="page-heading">
        <div>
            <h1 class="page-title">Registration Reports</h1>
            <p class="page-description">
                Monitor registrations, participant types and programme performance.
            </p>
        </div>

        <div class="report-actions">
            <button type="button" class="pd-btn pd-btn-secondary" onclick="window.print()">
                <i class="bx bx-printer" aria-hidden="true"></i>
                Print Report
            </button>

            <a href="<?= e(BASE_URL) ?>/admin/reports/"
               class="pd-btn pd-btn-primary">
                <i class="bx bx-left-arrow-alt" aria-hidden="true"></i>
                Back to Reports
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="pd-alert pd-alert-danger">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="pd-card report-filter-card">
        <div class="pd-card-header">
            <h3 class="pd-card-title">Report Period</h3>
        </div>

        <div class="pd-card-body">
            <form method="GET" class="report-filter">

                <div class="filter-field">
                    <label for="date_from">Start Date</label>
                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="<?= e($dateFrom) ?>"
                    >
                </div>

                <div class="filter-field">
                    <label for="date_to">End Date</label>
                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="<?= e($dateTo) ?>"
                    >
                </div>

                <div class="report-actions">
                    <button type="submit" class="pd-btn pd-btn-primary">
                        <i class="bx bx-filter-alt" aria-hidden="true"></i>
                        Generate Report
                    </button>

                    <a href="<?= e(BASE_URL) ?>/admin/reports/registrations.php"
                       class="pd-btn pd-btn-secondary">
                        <i class="bx bx-reset" aria-hidden="true"></i>
                        Reset
                    </a>
                </div>

            </form>
        </div>
    </div>

    <?php if ($hasValidDates): ?>

        <div class="stats-grid report-section-space">

            <div class="stat-card report-stat-card">
                <div class="stat-label">Total Registrations</div>
                <div class="stat-value" data-rp-count="<?= (int) $summary['total'] ?>">
                    <?= number_format($summary['total']) ?>
                </div>
            </div>

            <div class="stat-card report-stat-card">
                <div class="stat-label">Individual Registrations</div>
                <div class="stat-value" data-rp-count="<?= (int) $summary['individual'] ?>">
                    <?= number_format($summary['individual']) ?>
                </div>
            </div>

            <div class="stat-card report-stat-card">
                <div class="stat-label">Group Registrations</div>
                <div class="stat-value" data-rp-count="<?= (int) $summary['group'] ?>">
                    <?= number_format($summary['group']) ?>
                </div>
            </div>

            <div class="stat-card report-stat-card">
                <div class="stat-label">Paid Registrations</div>
                <div class="stat-value" data-rp-count="<?= (int) ($summary['paid'] + $summary['invitation_sent']) ?>">
                    <?= number_format($summary['paid'] + $summary['invitation_sent']) ?>
                </div>
            </div>

            <div class="stat-card report-stat-card">
                <div class="stat-label">Pending Payment</div>
                <div class="stat-value" data-rp-count="<?= (int) ($summary['pending'] + $summary['payment_submitted']) ?>">
                    <?= number_format($summary['pending'] + $summary['payment_submitted']) ?>
                </div>
            </div>

            <div class="stat-card report-stat-card">
                <div class="stat-label">Cancelled Registrations</div>
                <div class="stat-value" data-rp-count="<?= (int) $summary['cancelled'] ?>">
                    <?= number_format($summary['cancelled']) ?>
                </div>
            </div>

        </div>

        <div class="pd-card report-section-space">

            <div class="pd-card-header">
                <h3 class="pd-card-title">Registrations by Training Programme</h3>
            </div>

            <div class="pd-card-body">
                <?php if (empty($trainingReports)): ?>

                    <div class="report-empty">
                        No training programmes found.
                    </div>

                <?php else: ?>

                    <div class="report-table-wrap">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>Training Programme</th>
                                    <th>Total</th>
                                    <th>Paid</th>
                                    <th>Pending</th>
                                    <th>Cancelled</th>
                                    <th>Registration Share</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($trainingReports as $training): ?>

                                    <?php
                                        $total = (int) $training['total_registrations'];

                                        $percentage = $summary['total'] > 0
                                            ? ($total / $summary['total']) * 100
                                            : 0;

                                        $percentage = min(100, max(0, $percentage));
                                    ?>

                                    <tr>
                                        <td>
                                            <span class="report-primary">
                                                <?= e($training['title']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <strong><?= number_format($total) ?></strong>
                                        </td>

                                        <td>
                                            <?= number_format((int) $training['paid_registrations']) ?>
                                        </td>

                                        <td>
                                            <?= number_format((int) $training['pending_registrations']) ?>
                                        </td>

                                        <td>
                                            <?= number_format((int) $training['cancelled_registrations']) ?>
                                        </td>

                                        <td>
                                            <div class="report-progress">
                                                <span style="width: <?= number_format($percentage, 2, '.', '') ?>%"></span>
                                            </div>

                                            <span class="report-secondary">
                                                <?= number_format($percentage, 1) ?>%
                                            </span>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>
            </div>
        </div>

        <div class="pd-card report-section-space">

            <div class="pd-card-header">
                <h3 class="pd-card-title">Registration Records</h3>

                <span class="report-secondary">
                    Showing latest <?= number_format(count($registrations)) ?> records
                    (maximum 200)
                </span>
            </div>

            <div class="pd-card-body">

                <?php if (empty($registrations)): ?>

                    <div class="report-empty">
                        <h3>No Registrations Found</h3>
                        <p>No registrations match the selected reporting period.</p>
                    </div>

                <?php else: ?>

                    <div class="report-table-wrap">

                        <table class="report-table">

                            <thead>
                                <tr>
                                    <th>Registration</th>
                                    <th>Participant</th>
                                    <th>Training Programme</th>
                                    <th>Type</th>
                                    <th>Group Size</th>
                                    <th>Invoice</th>
                                    <th>Status</th>
                                    <th>Registered Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($registrations as $registration): ?>

                                    <?php
                                        $status = $registration['status'];

                                        $statusClass = match ($status) {
                                            'paid', 'invitation_sent' => 'paid',
                                            'pending_payment' => 'pending',
                                            'payment_submitted' => 'submitted',
                                            'cancelled' => 'cancelled',
                                            default => 'neutral'
                                        };

                                        $statusLabel = match ($status) {
                                            'pending_payment' => 'Pending Payment',
                                            'payment_submitted' => 'Payment Submitted',
                                            'invitation_sent' => 'Invitation Sent',
                                            'paid' => 'Paid',
                                            'cancelled' => 'Cancelled',
                                            default => ucfirst(str_replace('_', ' ', $status))
                                        };
                                    ?>

                                    <tr>

                                        <td>
                                            <span class="report-primary">
                                                <?= e($registration['registration_code']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="report-primary">
                                                <?= e($registration['participant_name'] ?: ($registration['group_name'] ?: 'Not available')) ?>
                                            </span>

                                            <?php if (!empty($registration['participant_email'])): ?>
                                                <span class="report-secondary">
                                                    <?= e($registration['participant_email']) ?>
                                                </span>
                                            <?php endif; ?>

                                            <?php if (!empty($registration['participant_phone'])): ?>
                                                <span class="report-secondary">
                                                    <?= e($registration['participant_phone']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= e($registration['training_title'] ?? 'Not available') ?>
                                        </td>

                                        <td>
                                            <?= e(ucfirst($registration['registration_type'])) ?>
                                        </td>

                                        <td>
                                            <?= number_format((int) $registration['group_size']) ?>
                                        </td>

                                        <td>
                                            <?php if (!empty($registration['invoice_number'])): ?>

                                                <span class="report-primary">
                                                    <?= e($registration['invoice_number']) ?>
                                                </span>

                                                <span class="report-secondary">
                                                    <?= e($registration['invoice_currency']) ?>
                                                    <?= number_format((float) $registration['invoice_amount'], 2) ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="report-secondary">No invoice</span>

                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <span class="report-status <?= e($statusClass) ?>">
                                                <?= e($statusLabel) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= e(date('d M Y', strtotime($registration['registered_at']))) ?>

                                            <span class="report-secondary">
                                                <?= e(date('H:i', strtotime($registration['registered_at']))) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <a
                                                href="<?= e(BASE_URL) ?>/admin/registrations/view.php?id=<?= (int) $registration['id'] ?>"
                                                class="pd-btn pd-btn-secondary"
                                            >
                                                View
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>
        </div>

    <?php endif; ?>

</div>

<script src="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/reports.js?v=<?= htmlspecialchars((string) @filemtime(__DIR__ . '/../assets/reports.js')) ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>  