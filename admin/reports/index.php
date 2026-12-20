<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_admin_login();

$admin = $_SESSION['admin'];

$canViewFinancial = Permission::check('reports.financial');
$canViewRegistrations = Permission::check('reports.registrations');

/*
|--------------------------------------------------------------------------
| Optional preview data — read-only, try/catch, never blocks the page.
|--------------------------------------------------------------------------
*/

$preview = [
    'financial' => [
        'outstanding_count' => null,
        'outstanding_amount' => null,
        'has_data' => false,
    ],
    'registrations' => [
        'pending_count' => null,
        'recent_weekly' => [],
        'has_data' => false,
    ],
];

try {
    if ($canViewFinancial) {
        $row = db()->query("
            SELECT
                COUNT(*) AS c,
                COALESCE(SUM(amount), 0) AS s
            FROM invoices
            WHERE status IN ('pending', 'overdue')
        ")->fetch(PDO::FETCH_ASSOC);

        if ($row !== false) {
            $preview['financial']['outstanding_count'] = (int) $row['c'];
            $preview['financial']['outstanding_amount'] = (float) $row['s'];
            $preview['financial']['has_data'] = true;
        }
    }

    if ($canViewRegistrations) {
        $row = db()->query("
            SELECT COUNT(*) AS c
            FROM registrations
            WHERE status = 'pending_payment'
        ")->fetch(PDO::FETCH_ASSOC);

        if ($row !== false) {
            $preview['registrations']['pending_count'] = (int) $row['c'];
        }

        $weekly = db()->query("
            SELECT
                DATE_FORMAT(registered_at, '%Y-%u') AS wk,
                COUNT(*) AS c
            FROM registrations
            WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 4 WEEK)
            GROUP BY wk
            ORDER BY wk ASC
            LIMIT 4
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($weekly)) {
            $preview['registrations']['recent_weekly'] = array_map(
                static fn ($r) => (int) $r['c'],
                $weekly
            );
        }

        $preview['registrations']['has_data'] = true;
    }
} catch (Throwable $e) {
    error_log('Reports preview: ' . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| Sparkline path builder
|--------------------------------------------------------------------------
*/

$sparklinePath = static function (array $series, int $width = 48, int $height = 16): string {
    if (count($series) < 2) {
        return 'M0 ' . ($height / 2) . ' L' . $width . ' ' . ($height / 2);
    }

    $max = max($series);
    if ($max <= 0) {
        return 'M0 ' . ($height / 2) . ' L' . $width . ' ' . ($height / 2);
    }

    $step = $width / (count($series) - 1);
    $points = [];

    foreach ($series as $i => $value) {
        $x = $i * $step;
        $y = $height - (($value / $max) * ($height - 2)) - 1;
        $points[] = round($x, 2) . ' ' . round($y, 2);
    }

    return 'M' . implode(' L', $points);
};

$money = static function ($amount): string {
    return 'TZS ' . number_format((float) $amount, 0);
};

$pageTitle = 'Reports';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="reports-page">

    <header class="rp-heading">
        <div>
            <div class="rp-eyebrow">Reporting Centre</div>
            <h1 class="rp-title">Reports &amp; Analytics</h1>
            <p>
                Access financial insights and registration performance
                reports from one central reporting workspace.
            </p>
        </div>

        <div class="rp-heading-icon" aria-hidden="true">
            <i class="bx bx-line-chart"></i>
        </div>
    </header>

    <section class="rp-welcome">
        <div class="rp-welcome-icon" aria-hidden="true">
            <i class="bx bx-shield-quarter"></i>
        </div>

        <div class="rp-welcome-body">
            <h2>Welcome back, <?= e($admin['name'] ?? 'Administrator') ?></h2>
            <p>
                Select a reporting area to access detailed information
                and monitor organisational performance.
            </p>
        </div>
    </section>

    <div class="rp-section-heading">
        <div>
            <h2>Available Reports</h2>
            <p>Reporting modules available to your account</p>
        </div>
        <span class="rp-section-line" aria-hidden="true"></span>
    </div>

    <?php if ($canViewFinancial || $canViewRegistrations): ?>

        <div class="rp-grid">

            <?php if ($canViewFinancial): ?>

                <article class="rp-module" data-rp-reveal>

                    <div class="rp-module-top">
                        <div class="rp-module-icon is-finance" aria-hidden="true">
                            <i class="bx bx-wallet"></i>
                        </div>

                        <span class="rp-module-category">Financial Management</span>
                    </div>

                    <h3>Financial Reports</h3>

                    <p class="rp-module-description">
                        Review financial performance, invoices, payments,
                        outstanding balances and transaction activity.
                    </p>

                    <?php if ($preview['financial']['has_data']): ?>
                        <div class="rp-module-preview">
                            <div class="rp-preview-metric">
                                <strong data-rp-count="<?= (int) $preview['financial']['outstanding_count'] ?>">
                                    <?= number_format((int) $preview['financial']['outstanding_count']) ?>
                                </strong>
                                <span>Outstanding</span>
                            </div>

                            <span class="rp-preview-divider" aria-hidden="true"></span>

                            <div class="rp-preview-metric">
                                <strong><?= e($money($preview['financial']['outstanding_amount'])) ?></strong>
                                <span>Balance</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="rp-module-features">
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Invoice summaries
                        </div>
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Payment transactions
                        </div>
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Outstanding balances
                        </div>
                    </div>

                    <a
                        href="<?= e(BASE_URL) ?>/admin/reports/financial.php"
                        class="rp-module-cta"
                    >
                        Explore Financial Reports
                        <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
                    </a>

                </article>

            <?php endif; ?>


            <?php if ($canViewRegistrations): ?>

                <article class="rp-module" data-rp-reveal>

                    <div class="rp-module-top">
                        <div class="rp-module-icon is-registration" aria-hidden="true">
                            <i class="bx bx-group"></i>
                        </div>

                        <span class="rp-module-category">Registration Analytics</span>
                    </div>

                    <h3>Registration Reports</h3>

                    <p class="rp-module-description">
                        Monitor participant registrations, programme activity,
                        group participation and registration status.
                    </p>

                    <?php if ($preview['registrations']['has_data']): ?>
                        <div class="rp-module-preview">
                            <div class="rp-preview-metric">
                                <strong data-rp-count="<?= (int) $preview['registrations']['pending_count'] ?>">
                                    <?= number_format((int) $preview['registrations']['pending_count']) ?>
                                </strong>
                                <span>Pending Payment</span>
                            </div>

                            <?php if (count($preview['registrations']['recent_weekly']) >= 2): ?>
                                <span class="rp-preview-divider" aria-hidden="true"></span>

                                <svg
                                    class="rp-preview-spark"
                                    width="48"
                                    height="16"
                                    viewBox="0 0 48 16"
                                    aria-hidden="true"
                                    focusable="false"
                                >
                                    <path
                                        d="<?= e($sparklinePath($preview['registrations']['recent_weekly'])) ?>"
                                        fill="none"
                                        stroke="#1769C2"
                                        stroke-width="1.6"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    />
                                </svg>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="rp-module-features">
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Registration summaries
                        </div>
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Programme performance
                        </div>
                        <div class="rp-module-feature">
                            <i class="bx bx-check" aria-hidden="true"></i>
                            Participant records
                        </div>
                    </div>

                    <a
                        href="<?= e(BASE_URL) ?>/admin/reports/registrations.php"
                        class="rp-module-cta"
                    >
                        Explore Registration Reports
                        <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
                    </a>

                </article>

            <?php endif; ?>

        </div>

    <?php else: ?>

        <div class="rp-empty">
            <div class="rp-empty-icon" aria-hidden="true">
                <i class="bx bx-error-circle"></i>
            </div>
            <h3>No Reports Available</h3>
            <p>
                Your account does not currently have permission to access
                reports. Please contact the system administrator.
            </p>
        </div>

    <?php endif; ?>

</div>

<script src="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/reports.js?v=<?= htmlspecialchars((string) @filemtime(__DIR__ . '/../assets/reports.js')) ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>