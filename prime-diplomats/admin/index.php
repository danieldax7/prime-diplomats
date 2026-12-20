<?php
require_once __DIR__ . '/../app/middleware/AuthMiddleware.php';

require_permission('dashboard.view');

$admin = $_SESSION['admin'];

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/functions.php';

$canRegistrations = Permission::check('registrations.view');
$canPayments      = Permission::check('payments.view');
$canTrainings     = Permission::check('trainings.view');
$canVerify        = Permission::check('payments.verify');

$tz    = new DateTimeZone('Africa/Dar_es_Salaam');
$now   = new DateTimeImmutable('now', $tz);
$today = $now->format('Y-m-d');

$errors      = [];
$statusCount = [];   // registrations.status => count
$totalRegs   = null;
$latest      = [];
$chart       = [];
$weekTotal   = 0;
$payStats    = null;
$trainStats  = null;
$training    = null;

try {
    $pdo = db();
} catch (Throwable $ex) {
    error_log('Dashboard connection: ' . $ex->getMessage());
    $pdo = null;
    $errors = ['registrations' => true, 'payments' => true, 'trainings' => true];
}

/* ---------- Registrations: totals, status split, 7-day trend, latest 5 ---------- */
if ($pdo && $canRegistrations) {
    try {
        foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM registrations GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $statusCount[(string) $row['status']] = (int) $row['c'];
        }
        $totalRegs = array_sum($statusCount);

        // One bucket per day, in Tanzania time, for the last 7 days including today.
        $start = $now->modify('-6 days')->setTime(0, 0);
        $end   = $now->modify('+1 day')->setTime(0, 0);
        $stmt = $pdo->prepare(
            'SELECT DATE(registered_at) AS d, COUNT(*) AS c
               FROM registrations
              WHERE registered_at >= :start AND registered_at < :end
              GROUP BY DATE(registered_at)'
        );
        $stmt->execute([':start' => $start->format('Y-m-d H:i:s'), ':end' => $end->format('Y-m-d H:i:s')]);
        $perDay = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $perDay[(string) $row['d']] = (int) $row['c'];
        }
        for ($i = 0; $i < 7; $i++) {
            $day = $start->modify("+$i days");
            $count = $perDay[$day->format('Y-m-d')] ?? 0;
            $weekTotal += $count;
            $chart[] = ['label' => $day->format('D'), 'date' => $day->format('M j'), 'count' => $count];
        }

        // Correlated subqueries keep one row per registration (no JOIN fan-out).
        $latest = $pdo->query(
            "SELECT r.id, r.registration_code, r.registration_type, r.group_name, r.status, r.registered_at,
                    (SELECT p.full_name
                       FROM registration_participants rp
                       JOIN participants p ON p.id = rp.participant_id
                      WHERE rp.registration_id = r.id
                      ORDER BY rp.is_primary DESC, rp.id
                      LIMIT 1) AS primary_name,
                    (SELECT COUNT(*) FROM registration_participants rp2 WHERE rp2.registration_id = r.id) AS group_size
               FROM registrations r
              ORDER BY r.registered_at DESC, r.id DESC
              LIMIT 5"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ex) {
        error_log('Dashboard registrations: ' . $ex->getMessage());
        $errors['registrations'] = true;
        $totalRegs = null;
        $latest = $chart = [];
    }
}

/* ---------- Payments: confirmed TZS revenue and pending count ---------- */
if ($pdo && $canPayments) {
    try {
        $payStats = $pdo->query(
            "SELECT COALESCE(SUM(CASE WHEN status = 'confirmed' AND currency = 'TZS' THEN amount ELSE 0 END), 0) AS total,
                    COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending
               FROM payments"
        )->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $ex) {
        error_log('Dashboard payments: ' . $ex->getMessage());
        $errors['payments'] = true;
    }
}

/* ---------- Trainings: counts and next published programme ---------- */
if ($pdo && $canTrainings) {
    try {
        $trainStats = $pdo->query(
            "SELECT COUNT(*) AS total, COALESCE(SUM(status = 'published'), 0) AS published FROM trainings"
        )->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare(
            "SELECT title, venue, start_date, end_date, fee, currency
               FROM trainings
              WHERE status = 'published' AND start_date >= :today
              ORDER BY start_date ASC, id ASC
              LIMIT 1"
        );
        $stmt->execute([':today' => $today]);
        $training = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $ex) {
        error_log('Dashboard trainings: ' . $ex->getMessage());
        $errors['trainings'] = true;
    }
}

/* ---------- Presentation helpers ---------- */
$statusMap = [
    'pending_payment'   => ['Pending',   'orange'],
    'payment_submitted' => ['Submitted', 'blue'],
    'paid'              => ['Paid',      'green'],
    'invitation_sent'   => ['Invited',   'purple'],
    'cancelled'         => ['Cancelled', 'red'],
];

// Mutually exclusive donut groups, so segments always add up to the real total.
$donutGroups = [
    ['Paid',      '#15956C', ['paid']],
    ['Pending',   '#1769C2', ['pending_payment', 'payment_submitted']],
    ['Invited',   '#EF941D', ['invitation_sent']],
    ['Cancelled', '#E94B61', ['cancelled']],
];
$donut = [];
$grouped = 0;
foreach ($donutGroups as [$label, $color, $keys]) {
    $c = 0;
    foreach ($keys as $k) {
        $c += $statusCount[$k] ?? 0;
    }
    $grouped += $c;
    $donut[] = ['label' => $label, 'color' => $color, 'count' => $c];
}
if ($totalRegs !== null && $totalRegs > $grouped) {
    $donut[] = ['label' => 'Other', 'color' => '#8A97AA', 'count' => $totalRegs - $grouped];
}

$fmtDate = static function (?string $v): string {
    $t = $v ? strtotime($v) : false;
    return $t ? date('M j, Y', $t) : '—';
};
$dateRange = static function (?string $s, ?string $f) use ($fmtDate): string {
    $a = $s ? strtotime($s) : false;
    $b = $f ? strtotime($f) : false;
    if (!$a || !$b || date('Y-m-d', $a) === date('Y-m-d', $b)) {
        return $fmtDate($s);
    }
    if (date('Y-m', $a) === date('Y-m', $b)) {
        return date('M j', $a) . ' – ' . date('j, Y', $b);
    }
    return $fmtDate($s) . ' – ' . $fmtDate($f);
};

// Hero photo: first matching file in assets/images; otherwise the CSS gradient alone.
$heroUrl = null;
$heroFiles = glob(dirname(__DIR__) . '/assets/images/{hero,building,office,headquarters,campus}*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
if ($heroFiles) {
    $heroUrl = BASE_URL . '/assets/images/' . rawurlencode(basename($heroFiles[0]));
}

$adminName = trim((string) ($admin['name'] ?? '')) ?: 'Administrator';

$icons = [
    'users'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.4c2.1.8 3.5 2.8 3.5 5.6"/>',
    'wallet' => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M16 14.5h2"/>',
    'clock'  => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
    'cap'    => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-4.5"/>',
    'cal'    => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>',
    'pin'    => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.2"/>',
    'tag'    => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'bars'   => '<path d="M5 20V11M12 20V4M19 20v-6"/>',
    'pie'    => '<path d="M12 3a9 9 0 1 0 9 9h-9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/>',
    'clock2' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
];
$arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
$svg = static fn (string $k): string => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icons[$k] . '</svg>';

/* ---------- KPI cards (each only for roles allowed to see the data) ---------- */
$kpis = [];
if ($canRegistrations) {
    $kpis[] = ['blue', 'users', 'Total Registrations',
        $totalRegs === null ? '—' : number_format($totalRegs),
        $totalRegs === null ? '' : number_format($weekTotal) . ' in the last 7 days',
        'registrations/index.php'];
}
if ($canPayments) {
    $kpis[] = ['green', 'wallet', 'Total Payments',
        $payStats ? 'TZS ' . number_format((float) $payStats['total']) : '—',
        $payStats ? number_format((int) $payStats['confirmed']) . ' confirmed payments' : '',
        'payments/index.php'];
    $kpis[] = ['orange', 'clock', 'Pending Payments',
        $payStats ? number_format((int) $payStats['pending']) : '—',
        'Awaiting verification',
        $canVerify ? 'payments/verify.php' : 'payments/index.php'];
}
if ($canTrainings) {
    $kpis[] = ['purple', 'cap', 'Training Programmes',
        $trainStats ? number_format((int) $trainStats['total']) : '—',
        $trainStats ? number_format((int) $trainStats['published']) . ' published' : '',
        'trainings/index.php'];
}

$row2 = (int) $canRegistrations + (int) $canTrainings;           // overview + upcoming
$row3 = $canRegistrations ? 2 : 0;                                 // recent + status

$pageTitle = 'Dashboard';

// Optional photos dropped into assets/images; otherwise the built-in artwork / gradient is used.
$trainImg = null;
$trainFiles = glob(dirname(__DIR__) . '/assets/images/{training,seminar,conference,course}*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
if ($trainFiles) {
    $trainImg = BASE_URL . '/assets/images/' . rawurlencode(basename($trainFiles[0]));
}
$daysToStart = null;
$startTs = null;
if ($training) {
    $startTs = strtotime((string) $training['start_date']) ?: null;
    if ($startTs) {
        $daysToStart = (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable(date('Y-m-d', $startTs)))->days;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="dash">

    <section class="dash-hero dash-anim<?= $heroUrl ? ' has-photo' : '' ?>" style="--i:0<?= $heroUrl ? ';--hero-img:url(&quot;' . e($heroUrl) . '&quot;)' : '' ?>">
        <div class="dash-hero-art" aria-hidden="true"></div>
        <svg class="dash-hero-curve" viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="hc-main" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#072A6C"/><stop offset="1" stop-color="#1358BE"/></linearGradient>
                <linearGradient id="hc-rim" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#2A74E0"/><stop offset="1" stop-color="#9CC6FF"/></linearGradient>
            </defs>
            <path d="M0,0 H736 C728,62 686,136 590,186 C514,224 414,240 322,240 H0 Z" fill="url(#hc-rim)" opacity=".75"/>
            <path d="M0,0 H706 C698,56 656,126 562,176 C488,214 396,236 304,240 H0 Z" fill="url(#hc-main)"/>
        </svg>
        <div class="dash-hero-copy">
            <h2>Welcome, <?= e($adminName) ?></h2>
            <p>Monitor your organisation's activities and performance.</p>
            <div class="dash-hero-time">
                <?= $svg('clock2') ?>
                <span id="dash-date"><?= e($now->format('l, j F Y')) ?></span>
                <i aria-hidden="true"></i>
                <span><span id="dash-time"><?= e($now->format('H:i')) ?></span> EAT</span>
            </div>
        </div>
    </section>

    <?php if ($kpis): ?>
    <section class="dash-kpis" style="--n:<?= count($kpis) ?>" aria-label="Key statistics">
        <?php foreach ($kpis as $n => [$tone, $icon, $label, $value, $note, $href]): ?>
        <article class="dash-kpi dash-kpi--<?= e($tone) ?> dash-anim" style="--i:<?= $n + 1 ?>">
            <span class="dash-kpi-icon"><?= $svg($icon) ?></span>
            <div class="dash-kpi-body">
                <span class="dash-kpi-label"><?= e($label) ?></span>
                <strong class="dash-kpi-value<?= strlen($value) >= 10 ? ' dash-kpi-value--long' : '' ?>"><?= e($value) ?></strong>
                <?php if ($note !== ''): ?><span class="dash-kpi-note"><?= e($note) ?></span><?php endif; ?>
            </div>
            <a class="dash-kpi-link" href="<?= e($href) ?>">View Details <?= $arrow ?></a>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if ($row2): ?>
    <div class="dash-row<?= $row2 === 1 ? ' dash-row--single' : '' ?>">

        <?php if ($canRegistrations): ?>
        <section class="dash-card dash-anim" style="--i:5" aria-labelledby="ov-title">
            <header class="dash-card-head">
                <span class="dash-card-icon"><?= $svg('bars') ?></span>
                <div>
                    <h2 id="ov-title">Registration Overview</h2>
                    <p>Last 7 days registration trend</p>
                </div>
                <span class="dash-pill">Last 7 Days</span>
            </header>
            <?php if (!empty($errors['registrations'])): ?>
                <p class="dash-empty">Registration data could not be loaded. Please try again.</p>
            <?php elseif ($weekTotal === 0): ?>
                <p class="dash-empty">No registrations in the last 7 days. New registrations will appear on this chart.</p>
            <?php else: ?>
                <div class="dash-chart" id="dash-chart" data-points="<?= e(json_encode($chart, JSON_UNESCAPED_UNICODE) ?: '[]') ?>"></div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($canTrainings): ?>
        <section class="dash-card dash-card--fill dash-anim" style="--i:6" aria-labelledby="up-title">
            <header class="dash-card-head">
                <span class="dash-card-icon"><?= $svg('cal') ?></span>
                <h2 id="up-title">Upcoming Training</h2>
                <a class="dash-link" href="trainings/index.php">View All <?= $arrow ?></a>
            </header>
            <?php if (!empty($errors['trainings'])): ?>
                <p class="dash-empty">Trainings could not be loaded. Please try again.</p>
            <?php elseif (!$training): ?>
                <p class="dash-empty">No upcoming published trainings.<br><a class="dash-link" href="trainings/index.php">Go to Trainings</a></p>
            <?php else: ?>
                <article class="dash-training">
                    <div class="dash-training-visual<?= $trainImg ? ' has-img' : '' ?>"<?= $trainImg ? ' style="background-image:url(&quot;' . e($trainImg) . '&quot;)"' : '' ?>>
                        <?php if ($startTs): ?>
                        <span class="dash-date-chip"><b><?= e(date('M', $startTs)) ?></b><strong><?= e(date('j', $startTs)) ?></strong></span>
                        <?php endif; ?>
                        <?php if (!$trainImg): ?><span class="dash-training-cap"><?= $svg('cap') ?></span><?php endif; ?>
                    </div>
                    <div class="dash-training-body">
                        <?php if ($daysToStart !== null): ?>
                        <span class="dash-chip"><?= $daysToStart === 0 ? 'Starts today' : ($daysToStart === 1 ? 'Starts tomorrow' : 'Starts in ' . $daysToStart . ' days') ?></span>
                        <?php endif; ?>
                        <h3><?= e((string) $training['title']) ?></h3>
                        <ul>
                            <li><?= $svg('cal') ?><span><?= e($dateRange($training['start_date'], $training['end_date'])) ?></span></li>
                            <li><?= $svg('pin') ?><span><?= e(trim((string) $training['venue']) ?: 'Venue to be confirmed') ?></span></li>
                            <li><?= $svg('tag') ?><span><?= e(((string) $training['currency'] ?: 'TZS') . ' ' . number_format((float) $training['fee'])) ?></span></li>
                        </ul>
                        <a class="dash-btn" href="trainings/index.php">View Details <?= $arrow ?></a>
                    </div>
                </article>
            <?php endif; ?>
        </section>
        <?php endif; ?>

    </div>
    <?php endif; ?>

    <?php if ($row3): ?>
    <div class="dash-row">

        <section class="dash-card dash-card--fill dash-anim" style="--i:7" aria-labelledby="rc-title">
            <header class="dash-card-head">
                <span class="dash-card-icon"><?= $svg('users') ?></span>
                <h2 id="rc-title">Recent Registrations</h2>
                <a class="dash-link" href="registrations/index.php">View All <?= $arrow ?></a>
            </header>
            <?php if (!empty($errors['registrations'])): ?>
                <p class="dash-empty">Registrations could not be loaded. Please try again.</p>
            <?php elseif (!$latest): ?>
                <p class="dash-empty">No registrations yet. New registrations will appear here.</p>
            <?php else: ?>
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr>
                        <th scope="col">Registration #</th><th scope="col">Participant / Group</th><th scope="col" class="dash-col-type">Type</th>
                        <th scope="col" class="dash-col-size">Group Size</th><th scope="col">Date</th><th scope="col">Status</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($latest as $r):
                        $isGroup = $r['registration_type'] === 'group';
                        $name = trim((string) ($isGroup ? $r['group_name'] : $r['primary_name']));
                        if ($name === '') {
                            $name = trim((string) $r['primary_name']) ?: '—';
                        }
                        [$sLabel, $sTone] = $statusMap[$r['status']] ?? [ucwords(str_replace('_', ' ', (string) $r['status'])), 'blue'];
                    ?>
                        <tr>
                            <td><a class="dash-code" href="registrations/view.php?id=<?= (int) $r['id'] ?>"><?= e((string) $r['registration_code']) ?></a></td>
                            <td class="dash-strong"><?= e($name) ?></td>
                            <td class="dash-col-type"><?= $isGroup ? 'Group' : 'Individual' ?></td>
                            <td class="dash-col-size"><?= (int) $r['group_size'] ?></td>
                            <td class="dash-nowrap"><?= e($fmtDate($r['registered_at'])) ?></td>
                            <td><span class="dash-badge dash-badge--<?= e($sTone) ?>"><?= e($sLabel) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="dash-card-foot">Showing the latest <?= count($latest) ?> of <?= e(number_format((int) $totalRegs)) ?> registrations</p>
            <?php endif; ?>
        </section>

        <section class="dash-card dash-card--fill dash-anim" style="--i:8" aria-labelledby="st-title">
            <header class="dash-card-head">
                <span class="dash-card-icon"><?= $svg('pie') ?></span>
                <h2 id="st-title">Registration Status</h2>
            </header>
            <?php if (!empty($errors['registrations'])): ?>
                <p class="dash-empty">Registration data could not be loaded. Please try again.</p>
            <?php elseif (!$totalRegs): ?>
                <p class="dash-empty">No registrations yet, so there is no status breakdown to show.</p>
            <?php else:
                $R = 74; $C = 2 * M_PI * $R; $offset = 0.0;
                $gap = count(array_filter($donut, fn ($d) => $d['count'] > 0)) > 1 ? 2.0 : 0.0;
            ?>
            <div class="dash-status">
                <svg class="dash-donut" viewBox="0 0 200 200" role="img" aria-label="Registration status breakdown">
                    <circle cx="100" cy="100" r="<?= $R ?>" fill="none" stroke="#EDF1F7" stroke-width="24"/>
                    <g transform="rotate(-90 100 100)">
                    <?php foreach ($donut as $d): if ($d['count'] < 1) continue;
                        $len = $C * $d['count'] / $totalRegs; $pct = round($d['count'] * 100 / $totalRegs);
                        $seg = max($len - $gap, 0.5); ?>
                        <circle class="dash-seg" cx="100" cy="100" r="<?= $R ?>" fill="none" stroke="<?= e($d['color']) ?>" stroke-width="24"
                                stroke-dasharray="<?= round($seg, 2) ?> <?= round($C - $seg, 2) ?>"
                                stroke-dashoffset="<?= round(-$offset, 2) ?>"><title><?= e($d['label'] . ': ' . $d['count'] . ' (' . $pct . '%)') ?></title></circle>
                    <?php $offset += $len; endforeach; ?>
                    </g>
                    <text x="100" y="101" text-anchor="middle" class="dash-donut-total"><?= e(number_format($totalRegs)) ?></text>
                    <text x="100" y="124" text-anchor="middle" class="dash-donut-label">Total</text>
                </svg>
                <ul class="dash-legend">
                    <?php foreach ($donut as $d): ?>
                    <li><i style="background:<?= e($d['color']) ?>"></i><span><?= e($d['label']) ?></span>
                        <em><?= e(number_format($d['count'])) ?></em><b><?= round($d['count'] * 100 / $totalRegs) ?>%</b></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </section>

    </div>
    <?php endif; ?>

    <?php if (!$kpis && !$row2): ?>
        <p class="dash-empty">There is nothing to show for your role yet.</p>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
