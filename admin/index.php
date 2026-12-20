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
$statusCount = [];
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


/* ---------- Payments ---------- */
if ($pdo && $canPayments) {
    try {
        $payStats = $pdo->query(
            "SELECT
                COALESCE(
                    SUM(
                        CASE
                            WHEN status = 'confirmed' AND currency = 'TZS'
                            THEN amount
                            ELSE 0
                        END
                    ), 0
                ) AS total,

                COALESCE(
                    SUM(
                        CASE
                            WHEN status = 'confirmed'
                            THEN 1
                            ELSE 0
                        END
                    ), 0
                ) AS confirmed,

                (
                    SELECT COUNT(*)
                    FROM invoices
                    WHERE status IN ('pending', 'overdue')
                ) AS pending

            FROM payments"
        )->fetch(PDO::FETCH_ASSOC);

    } catch (Throwable $ex) {
        error_log('Dashboard payments: ' . $ex->getMessage());
        $errors['payments'] = true;
    }
}


/* ---------- Trainings ---------- */
if ($pdo && $canTrainings) {
    try {
        $trainStats = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(status = 'published'), 0) AS published
             FROM trainings"
        )->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare(
            "SELECT title, venue, start_date, end_date, fee, currency
             FROM trainings
             WHERE status = 'published'
               AND COALESCE(end_date, start_date) >= :today
             ORDER BY
                CASE
                    WHEN start_date <= :today_order
                     AND COALESCE(end_date, start_date) >= :today_active
                    THEN 0
                    ELSE 1
                END,
                start_date ASC,
                id ASC
             LIMIT 1"
        );

        $stmt->execute([
            ':today' => $today,
            ':today_order' => $today,
            ':today_active' => $today
        ]);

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

/* ---------- KPI cards ---------- */
$kpis = [];
if ($canRegistrations) {
    $kpis[] = ['blue', 'users', 'Total Registrations',
        $totalRegs === null ? '—' : number_format($totalRegs),
        $totalRegs === null ? '' : number_format($weekTotal) . ' in the last 7 days',
        'registrations/index.php'];
}
if ($canPayments) {
    $kpis[] = ['green', 'wallet', 'Confirmed Revenue',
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

$row2 = (int) $canRegistrations + (int) $canTrainings;
$row3 = $canRegistrations ? 2 : 0;

$pageTitle = 'Dashboard';

$trainImg = null;
$trainFiles = glob(dirname(__DIR__) . '/assets/images/{training,seminar,conference,course}*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
if ($trainFiles) {
    $trainImg = BASE_URL . '/assets/images/' . rawurlencode(basename($trainFiles[0]));
}

$daysToStart = null;
$trainingStateLabel = null;

if ($training) {
    $startDate = new DateTimeImmutable((string) $training['start_date'], $tz);
    $endDate = new DateTimeImmutable((string) ($training['end_date'] ?: $training['start_date']), $tz);
    $todayDate = new DateTimeImmutable($today, $tz);

    if ($startDate == $todayDate) {
        $trainingStateLabel = 'Starts Today';
    } elseif ($startDate < $todayDate && $endDate >= $todayDate) {
        $trainingStateLabel = 'In Progress';
    } else {
        $daysToStart = (int) $todayDate->diff($startDate)->days;
        $trainingStateLabel = $daysToStart === 1
            ? 'Starts Tomorrow'
            : 'Starts in ' . $daysToStart . ' days';
    }

    $startTs = strtotime((string) $training['start_date']) ?: null;
}


require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — DASHBOARD
   Premium corporate interface — scoped to .dash
   ========================================================================== */

.dash {
    --ds-surface:         #FFFFFF;
    --ds-surface-tint:    #F5F9FF;
    --ds-border:          #E3EAF4;
    --ds-border-strong:   #C9DBF3;
    --ds-border-hairline: #EEF2F8;

    --ds-heading:         #142B52;
    --ds-text:            #44546B;
    --ds-muted:           #7C8CA4;
    --ds-faint:           #A0AEC0;

    --ds-blue:            #1769C2;
    --ds-blue-deep:       #123B73;
    --ds-blue-soft:       #EAF2FF;
    --ds-blue-glow:       rgba(23, 105, 194, 0.07);

    --ds-green:           #159B72;
    --ds-green-soft:      #E6F7F0;
    --ds-green-deep:      #0F7A59;

    --ds-orange:          #EF941D;
    --ds-orange-soft:     #FFF3DF;
    --ds-orange-deep:     #B4690A;

    --ds-red:             #E94B61;
    --ds-red-soft:        #FFF0F2;
    --ds-red-deep:        #C62F46;

    --ds-purple:          #6B47C2;
    --ds-purple-soft:     #F0EAFF;
    --ds-purple-deep:     #4F37A0;

    --ds-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --ds-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --ds-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --ds-radius:          14px;
    --ds-radius-sm:       10px;

    --ds-ease:            cubic-bezier(.2, .7, .2, 1);
    --ds-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 24px 0 56px;
    color: var(--ds-text);
    animation: dsPageEnter 520ms var(--ds-ease) both;
}

.dash *,
.dash *::before,
.dash *::after {
    box-sizing: border-box;
}

.dash i {
    font-size: inherit;
    line-height: 1;
}

@keyframes dsPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes dsFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes dsPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(239, 148, 29, .4); }
    50%      { box-shadow: 0 0 0 6px rgba(239, 148, 29, 0); }
}

.dash-anim {
    animation: dsFadeUp 600ms var(--ds-ease) both;
    animation-delay: calc(var(--i, 0) * 60ms);
}


/* ---------- HERO ---------- */

.dash-hero {
    position: relative;
    display: flex;
    align-items: center;
    min-height: 188px;
    padding: 28px 32px;
    margin-bottom: 22px;
    overflow: hidden;
    border-radius: var(--ds-radius);
    background: linear-gradient(120deg, #0B2A5E 0%, #1452B8 100%);
    box-shadow:
        0 4px 12px rgba(10, 38, 94, .14),
        0 24px 56px rgba(10, 38, 94, .18);
    color: #FFFFFF;
}

.dash-hero.has-photo {
    background-image:
        linear-gradient(115deg, rgba(8, 30, 74, .92) 0%, rgba(20, 82, 184, .85) 100%),
        var(--hero-img, none);
    background-size: cover;
    background-position: center;
}

.dash-hero-art {
    position: absolute;
    inset: 0;
    background:
        radial-gradient(60% 80% at 90% 10%, rgba(124, 178, 255, .25) 0%, transparent 60%),
        radial-gradient(50% 70% at 10% 90%, rgba(124, 178, 255, .18) 0%, transparent 60%);
    pointer-events: none;
}

.dash-hero-curve {
    position: absolute;
    right: -30px;
    top: -10px;
    width: 70%;
    height: calc(100% + 20px);
    pointer-events: none;
    opacity: .85;
}

.dash-hero-copy {
    position: relative;
    z-index: 2;
    max-width: 560px;
}

.dash-hero-copy h2 {
    margin: 0 0 8px;
    color: #FFFFFF;
    font: 700 24px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.dash-hero-copy p {
    margin: 0 0 14px;
    color: rgba(255, 255, 255, .85);
    font: 400 13px/1.65 'Inter', system-ui, sans-serif;
}

.dash-hero-time {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 20px;
    background: rgba(255, 255, 255, .14);
    color: rgba(255, 255, 255, .95);
    font: 600 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
}

.dash-hero-time svg {
    width: 14px;
    height: 14px;
    stroke-width: 2;
    opacity: .8;
}

.dash-hero-time i {
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: currentColor;
    opacity: .5;
}


/* ---------- KPI GRID ---------- */

.dash-kpis {
    display: grid;
    grid-template-columns: repeat(var(--n, 4), minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.dash-kpi {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 20px 20px 18px;
    border: 1px solid var(--ds-border);
    border-radius: var(--ds-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--ds-blue-glow) 0%, transparent 55%),
        var(--ds-surface);
    box-shadow: var(--ds-shadow-1);
    transition:
        transform 460ms var(--ds-ease-out),
        box-shadow 460ms var(--ds-ease-out),
        border-color 460ms var(--ds-ease-out);
    will-change: transform, box-shadow;
}

.dash-kpi:hover {
    transform: translateY(-5px) scale(1.01);
    border-color: var(--ds-border-strong);
    box-shadow: var(--ds-shadow-lift);
}

.dash-kpi-icon {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    display: grid;
    place-items: center;
    margin-bottom: 14px;
    border-radius: 11px;
    font-size: 20px;
    line-height: 1;
    transition:
        transform 460ms var(--ds-ease-out),
        box-shadow 460ms var(--ds-ease-out);
}

.dash-kpi:hover .dash-kpi-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.dash-kpi-icon svg {
    width: 20px;
    height: 20px;
    stroke-width: 2;
}

.dash-kpi--blue .dash-kpi-icon {
    background: var(--ds-blue-soft);
    color: var(--ds-blue);
}

.dash-kpi--green .dash-kpi-icon {
    background: var(--ds-green-soft);
    color: var(--ds-green-deep);
}

.dash-kpi--orange .dash-kpi-icon {
    background: var(--ds-orange-soft);
    color: var(--ds-orange-deep);
}

.dash-kpi--purple .dash-kpi-icon {
    background: var(--ds-purple-soft);
    color: var(--ds-purple);
}

.dash-kpi-body {
    min-width: 0;
    margin-bottom: 12px;
}

.dash-kpi-label {
    display: block;
    margin-bottom: 5px;
    color: var(--ds-muted);
    font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.dash-kpi-value {
    display: block;
    color: var(--ds-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
    transition:
        color 460ms var(--ds-ease-out),
        transform 460ms var(--ds-ease-out);
}

.dash-kpi-value--long {
    font-size: 20px;
}

.dash-kpi:hover .dash-kpi-value {
    color: var(--ds-blue);
    transform: translateX(2px);
}

.dash-kpi-note {
    display: block;
    margin-top: 4px;
    color: var(--ds-muted);
    font: 400 11.5px/1.45 'Inter', system-ui, sans-serif;
}

.dash-kpi-link {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 6px;
    margin-top: auto;
    color: var(--ds-blue);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    transition:
        color 220ms var(--ds-ease-out),
        transform 220ms var(--ds-ease-out);
}

.dash-kpi-link svg {
    width: 14px;
    height: 14px;
    stroke-width: 2.2;
    transition: transform 220ms var(--ds-ease-out);
}

.dash-kpi-link:hover {
    color: var(--ds-blue-deep);
    text-decoration: none;
}

.dash-kpi-link:hover svg {
    transform: translateX(3px);
}


/* ---------- ROWS / CARDS ---------- */

.dash-row {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
    gap: 18px;
    margin-bottom: 22px;
    align-items: stretch;
}

.dash-row--single {
    grid-template-columns: minmax(0, 1fr);
}

.dash-card {
    display: flex;
    flex-direction: column;
    min-width: 0;
    border: 1px solid var(--ds-border);
    border-radius: var(--ds-radius);
    background: var(--ds-surface);
    box-shadow: var(--ds-shadow-1);
    overflow: hidden;
    transition:
        box-shadow 360ms var(--ds-ease-out),
        border-color 360ms var(--ds-ease-out);
}

.dash-card:hover {
    border-color: var(--ds-border-strong);
    box-shadow: var(--ds-shadow-2);
}

.dash-card--fill {
    display: flex;
    flex-direction: column;
}

.dash-card-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--ds-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
    flex-shrink: 0;
}

.dash-card-icon {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 9px;
    background: var(--ds-blue-soft);
    color: var(--ds-blue);
    font-size: 16px;
}

.dash-card-icon svg {
    width: 17px;
    height: 17px;
    stroke-width: 2;
}

.dash-card-head h2 {
    margin: 0;
    color: var(--ds-heading);
    font: 700 14.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.dash-card-head > div > p {
    margin: 2px 0 0;
    color: var(--ds-muted);
    font: 400 11.5px/1.4 'Inter', system-ui, sans-serif;
}

.dash-pill {
    margin-left: auto;
    padding: 5px 11px;
    border: 1px solid var(--ds-border-strong);
    border-radius: 20px;
    background: var(--ds-blue-soft);
    color: var(--ds-blue-deep);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.dash-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
    color: var(--ds-blue);
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    white-space: nowrap;
    transition: color 220ms var(--ds-ease-out);
}

.dash-link svg {
    width: 13px;
    height: 13px;
    stroke-width: 2.2;
    transition: transform 220ms var(--ds-ease-out);
}

.dash-link:hover {
    color: var(--ds-blue-deep);
    text-decoration: none;
}

.dash-link:hover svg {
    transform: translateX(3px);
}

.dash-empty {
    padding: 36px 24px;
    margin: 0;
    color: var(--ds-muted);
    font: 500 12.5px/1.7 'Inter', system-ui, sans-serif;
    text-align: center;
}

.dash-card-foot {
    margin: 0;
    padding: 12px 20px;
    border-top: 1px solid var(--ds-border-hairline);
    background: var(--ds-surface-tint);
    color: var(--ds-muted);
    font: 500 11px/1.5 'Inter', system-ui, sans-serif;
}


/* ---------- CHART ---------- */

.dash-chart {
    position: relative;
    padding: 20px 20px 16px;
    min-height: 220px;
    flex: 1;
}

.dash-chart svg {
    display: block;
    width: 100%;
    height: auto;
    overflow: visible;
}

.dash-chart .grid-line {
    stroke: var(--ds-border-hairline);
    stroke-width: 1;
    stroke-dasharray: 3 3;
}

.dash-chart .axis-label {
    fill: var(--ds-muted);
    font: 600 10px 'Manrope', 'Inter', sans-serif;
    text-anchor: middle;
}

.dash-chart .axis-value {
    fill: var(--ds-faint);
    font: 600 9.5px 'Manrope', 'Inter', sans-serif;
    text-anchor: end;
}

.dash-chart .bar {
    fill: url(#ds-bar-grad);
    transition: opacity 220ms var(--ds-ease-out);
}

.dash-chart .bar-wrap:hover .bar {
    opacity: .85;
}

.dash-chart .bar-value {
    fill: var(--ds-blue-deep);
    font: 700 10.5px 'Manrope', 'Inter', sans-serif;
    text-anchor: middle;
    opacity: 0;
    transition: opacity 220ms var(--ds-ease-out);
}

.dash-chart .bar-wrap:hover .bar-value {
    opacity: 1;
}


/* ---------- TRAINING ---------- */

.dash-training {
    display: flex;
    flex-direction: column;
    flex: 1;
    padding: 18px 20px 20px;
    gap: 16px;
}

.dash-training-visual {
    position: relative;
    display: grid;
    place-items: center;
    min-height: 110px;
    border-radius: var(--ds-radius-sm);
    background: linear-gradient(135deg, #D9E8FF 0%, #A9C8F2 100%);
    overflow: hidden;
}

.dash-training-visual.has-img {
    background-size: cover;
    background-position: center;
}

.dash-training-visual.has-img::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, transparent 40%, rgba(10, 38, 94, .55) 100%);
}

.dash-training-cap {
    display: grid;
    place-items: center;
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(255, 255, 255, .85);
    color: var(--ds-blue-deep);
    font-size: 22px;
    position: relative;
    z-index: 1;
}

.dash-training-cap svg {
    width: 24px;
    height: 24px;
    stroke-width: 2;
}

.dash-date-chip {
    position: absolute;
    top: 10px;
    left: 10px;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 6px 10px;
    border-radius: 8px;
    background: #FFFFFF;
    box-shadow: 0 4px 12px rgba(10, 38, 94, .16);
    z-index: 2;
}

.dash-date-chip b {
    color: var(--ds-blue);
    font: 700 9px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.dash-date-chip strong {
    color: var(--ds-heading);
    font: 800 16px/1 'Inter', system-ui, sans-serif;
}

.dash-training-body {
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-width: 0;
}

.dash-chip {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    padding: 4px 9px;
    border-radius: 20px;
    background: var(--ds-green-soft);
    color: var(--ds-green-deep);
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.dash-training-body h3 {
    margin: 0;
    color: var(--ds-heading);
    font: 700 15px/1.35 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
    overflow-wrap: anywhere;
}

.dash-training-body ul {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 6px;
}

.dash-training-body li {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    color: var(--ds-text);
    font: 500 12px/1.45 'Inter', system-ui, sans-serif;
}

.dash-training-body li svg {
    width: 14px;
    height: 14px;
    margin-top: 2px;
    flex-shrink: 0;
    color: var(--ds-blue);
    stroke-width: 2;
}

.dash-training-body .dash-btn {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 6px;
    min-height: 36px;
    padding: 0 14px;
    border: 1px solid var(--ds-blue);
    border-radius: var(--ds-radius-sm);
    background: var(--ds-blue);
    color: #FFFFFF;
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    transition:
        background-color 420ms var(--ds-ease-out),
        border-color 420ms var(--ds-ease-out),
        transform 420ms var(--ds-ease-out),
        box-shadow 420ms var(--ds-ease-out);
}

.dash-training-body .dash-btn svg {
    width: 14px;
    height: 14px;
    stroke-width: 2.2;
    transition: transform 220ms var(--ds-ease-out);
    margin: 0;
    color: #FFFFFF;
}

.dash-training-body .dash-btn:hover {
    background: var(--ds-blue-deep);
    border-color: var(--ds-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
    text-decoration: none;
}

.dash-training-body .dash-btn:hover svg {
    transform: translateX(3px);
}


/* ---------- RECENT REGISTRATIONS TABLE ---------- */

.dash-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.dash-table-wrap::-webkit-scrollbar {
    height: 8px;
}

.dash-table-wrap::-webkit-scrollbar-track {
    background: #F0F3F8;
    border-radius: 6px;
}

.dash-table-wrap::-webkit-scrollbar-thumb {
    background: #C9D5E5;
    border-radius: 6px;
}

.dash-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.dash-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 10px 16px;
    border-bottom: 1px solid var(--ds-border);
    background: #F6F9FE;
    color: var(--ds-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}

.dash-table th:first-child,
.dash-table td:first-child {
    padding-left: 20px;
}

.dash-table th:last-child,
.dash-table td:last-child {
    padding-right: 20px;
}

.dash-table td {
    padding: 12px 16px;
    border-bottom: 1px solid var(--ds-border-hairline);
    color: var(--ds-text);
    font: 500 12px/1.45 'Inter', system-ui, sans-serif;
    vertical-align: middle;
    overflow-wrap: break-word;
}

.dash-table tbody tr {
    transition: background-color 400ms var(--ds-ease-out);
}

.dash-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.dash-table tbody tr:hover {
    background: #F7FAFE;
}

.dash-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--ds-border-strong);
}

.dash-table tbody tr:last-child td {
    border-bottom: 0;
}

.dash-code {
    color: var(--ds-blue);
    font: 700 11.5px/1.4 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
    text-decoration: none;
    transition: color 220ms var(--ds-ease-out);
}

.dash-code:hover {
    color: var(--ds-blue-deep);
    text-decoration: underline;
}

.dash-participant-cell {
    min-width: 0;
}

.dash-strong {
    display: block;
    color: var(--ds-heading);
    font: 600 12.5px/1.35 'Inter', system-ui, sans-serif;
    overflow-wrap: anywhere;
}

.dash-registration-meta {
    display: block;
    margin-top: 2px;
    color: var(--ds-muted);
    font: 500 10.5px/1.35 'Manrope', 'Inter', sans-serif;
}

.dash-nowrap {
    white-space: nowrap;
}

.dash-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border-radius: 20px;
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.dash-badge::before {
    content: "";
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.dash-badge--green {
    background: var(--ds-green-soft);
    color: var(--ds-green-deep);
}

.dash-badge--orange {
    background: var(--ds-orange-soft);
    color: var(--ds-orange-deep);
    animation: dsPulse 2.4s var(--ds-ease) infinite;
}

.dash-badge--red {
    background: var(--ds-red-soft);
    color: var(--ds-red-deep);
}

.dash-badge--blue {
    background: var(--ds-blue-soft);
    color: var(--ds-blue-deep);
}

.dash-badge--purple {
    background: var(--ds-purple-soft);
    color: var(--ds-purple-deep);
}


/* ---------- DONUT ---------- */

.dash-status {
    display: grid;
    grid-template-columns: minmax(0, 180px) minmax(0, 1fr);
    gap: 20px;
    align-items: center;
    padding: 22px 20px 20px;
    flex: 1;
}

.dash-donut {
    width: 100%;
    max-width: 180px;
    height: auto;
    justify-self: center;
}

.dash-donut-total {
    fill: var(--ds-heading);
    font: 800 26px 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.dash-donut-label {
    fill: var(--ds-muted);
    font: 700 10px 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.8px;
    text-transform: uppercase;
}

.dash-seg {
    transition: stroke-dasharray 600ms var(--ds-ease-out);
}

.dash-legend {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
}

.dash-legend li {
    display: grid;
    grid-template-columns: 12px minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 10px;
    color: var(--ds-text);
    font: 500 12px/1.35 'Inter', system-ui, sans-serif;
}

.dash-legend i {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: block;
}

.dash-legend em {
    color: var(--ds-heading);
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    font-style: normal;
    font-variant-numeric: tabular-nums;
}

.dash-legend b {
    color: var(--ds-muted);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    font-variant-numeric: tabular-nums;
    margin-left: 6px;
}


/* ---------- RESPONSIVE ---------- */

@media (max-width: 1150px) {
    .dash-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dash-row {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 900px) {
    .dash-hero {
        padding: 24px 22px;
    }

    .dash-hero-copy h2 {
        font-size: 21px;
    }

    .dash-status {
        grid-template-columns: 1fr;
    }

    .dash-donut {
        max-width: 200px;
    }
}

@media (max-width: 700px) {
    .dash {
        padding: 16px 0 40px;
    }

    .dash-kpis {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .dash-row {
        gap: 14px;
    }

    .dash-card-head {
        padding: 14px 16px;
    }

    .dash-card-head h2 {
        font-size: 13.5px;
    }

    .dash-kpi {
        padding: 16px;
    }

    .dash-kpi-value {
        font-size: 21px;
    }

    .dash-table th,
    .dash-table td {
        padding: 10px 12px;
    }

    .dash-table th:first-child,
    .dash-table td:first-child {
        padding-left: 16px;
    }

    .dash-table th:last-child,
    .dash-table td:last-child {
        padding-right: 16px;
    }

    .dash-training {
        padding: 16px;
    }

    .dash-status {
        padding: 18px 16px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .dash *,
    .dash *::before,
    .dash *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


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
                        <?php if ($trainingStateLabel !== null): ?>
                        <span class="dash-chip"><?= e($trainingStateLabel) ?></span>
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
                <table class="dash-table dash-recent-table">
                    <thead>
                        <tr>
                            <th scope="col">Registration #</th>
                            <th scope="col">Participant / Group</th>
                            <th scope="col">Date</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($latest as $r):
                        $isGroup = $r['registration_type'] === 'group';

                        $name = trim((string) ($isGroup ? $r['group_name'] : $r['primary_name']));
                        if ($name === '') {
                            $name = trim((string) $r['primary_name']) ?: '—';
                        }

                        [$sLabel, $sTone] = $statusMap[$r['status']]
                            ?? [ucwords(str_replace('_', ' ', (string) $r['status'])), 'blue'];

                        $participantMeta = $isGroup
                            ? 'Group · ' . (int) $r['group_size'] . ' members'
                            : 'Individual';
                    ?>
                        <tr>
                            <td>
                                <a class="dash-code" href="registrations/view.php?id=<?= (int) $r['id'] ?>">
                                    <?= e((string) $r['registration_code']) ?>
                                </a>
                            </td>

                            <td class="dash-participant-cell">
                                <span class="dash-strong"><?= e($name) ?></span>
                                <small class="dash-registration-meta"><?= e($participantMeta) ?></small>
                            </td>

                            <td class="dash-nowrap">
                                <?= e($fmtDate($r['registered_at'])) ?>
                            </td>

                            <td>
                                <span class="dash-badge dash-badge--<?= e($sTone) ?>">
                                    <?= e($sLabel) ?>
                                </span>
                            </td>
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