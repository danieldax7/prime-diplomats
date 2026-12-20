<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../app/core/Permission.php';

require_permission('trainings.view');

$pdo = db();

$error = '';
$old = [
    'title' => '',
    'description' => '',
    'venue' => '',
    'start_date' => '',
    'end_date' => '',
    'fee' => '',
    'status' => 'draft',
];

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

$validStatuses = ['draft', 'published', 'completed', 'cancelled'];

$formatDate = static function ($date): string {
    if (empty($date)) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('d M Y');
    } catch (Throwable $e) {
        return (string) $date;
    }
};

$statusClass = static function ($status): string {
    $classes = [
        'draft' => 'neutral',
        'published' => 'success',
        'completed' => 'info',
        'cancelled' => 'danger',
    ];

    return $classes[$status] ?? 'neutral';
};

/*
|--------------------------------------------------------------------------
| Create training
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Permission::requirePermission('trainings.manage');

    foreach ($old as $key => $default) {
        $old[$key] = trim((string) ($_POST[$key] ?? $default));
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {

        $error = 'Your session token is invalid. Please refresh the page and try again.';

    } else {

        $title = $old['title'];
        $description = $old['description'];
        $venue = $old['venue'];
        $startDate = $old['start_date'];
        $endDate = $old['end_date'];
        $fee = $old['fee'];
        $status = $old['status'];

        $startObject = DateTime::createFromFormat('!Y-m-d', $startDate);
        $endObject = DateTime::createFromFormat('!Y-m-d', $endDate);

        $validStartDate = $startObject &&
            $startObject->format('Y-m-d') === $startDate;

        $validEndDate = $endObject &&
            $endObject->format('Y-m-d') === $endDate;

        if (
            $title === '' ||
            mb_strlen($title) > 255 ||
            $venue === '' ||
            mb_strlen($venue) > 200 ||
            !is_numeric($fee) ||
            !is_finite((float) $fee) ||
            (float) $fee <= 0 ||
            (float) $fee > 9999999999.99 ||
            !in_array($status, $validStatuses, true) ||
            !$validStartDate ||
            !$validEndDate
        ) {

            $error = 'Please provide valid training information. Check the title, venue, dates, fee and status.';

        } elseif ($endDate < $startDate) {

            $error = 'End date cannot be earlier than start date.';

        } else {

            try {

                $stmt = $pdo->prepare("
                    INSERT INTO trainings (
                        title,
                        description,
                        venue,
                        start_date,
                        end_date,
                        fee,
                        currency,
                        status
                    ) VALUES (
                        :title,
                        :description,
                        :venue,
                        :start_date,
                        :end_date,
                        :fee,
                        'TZS',
                        :status
                    )
                ");

                $stmt->execute([
                    'title' => $title,
                    'description' => $description !== '' ? $description : null,
                    'venue' => $venue,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'fee' => number_format((float) $fee, 2, '.', ''),
                    'status' => $status,
                ]);

                redirect('admin/trainings/?created=1');
                exit;

            } catch (Throwable $e) {

                error_log('Training creation error: ' . $e->getMessage());

                $error = 'The training could not be saved. Please try again.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Retrieve trainings
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT
            id,
            title,
            venue,
            start_date,
            end_date,
            fee,
            currency,
            status
        FROM trainings
        ORDER BY id DESC
    ");

    $trainings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('Training listing error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to load training programmes.');
}

/*
|--------------------------------------------------------------------------
| Dashboard statistics
|--------------------------------------------------------------------------
*/

$stats = [
    'total' => count($trainings),
    'draft' => 0,
    'published' => 0,
    'completed' => 0,
    'cancelled' => 0,
];

foreach ($trainings as $training) {
    $status = $training['status'] ?? 'draft';

    if (isset($stats[$status])) {
        $stats[$status]++;
    }
}

$canManage = Permission::check('trainings.manage');

$pageTitle = 'Training Management';

require __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — TRAINING MANAGEMENT
   Premium corporate interface — self-contained
   ========================================================================== */

.training-page {
    --tp-surface:         #FFFFFF;
    --tp-surface-tint:    #F5F9FF;
    --tp-border:          #E3EAF4;
    --tp-border-strong:   #C9DBF3;
    --tp-border-hairline: #EEF2F8;

    --tp-heading:         #142B52;
    --tp-text:            #44546B;
    --tp-muted:           #7C8CA4;
    --tp-faint:           #A0AEC0;

    --tp-blue:            #1769C2;
    --tp-blue-deep:       #123B73;
    --tp-blue-soft:       #EAF2FF;
    --tp-blue-glow:       rgba(23, 105, 194, 0.07);

    --tp-green:           #159B72;
    --tp-green-soft:      #E6F7F0;
    --tp-green-deep:      #0F7A59;

    --tp-orange:          #EF941D;
    --tp-orange-soft:     #FFF3DF;
    --tp-orange-deep:     #B4690A;

    --tp-red:             #E94B61;
    --tp-red-soft:        #FFF0F2;
    --tp-red-deep:        #C62F46;

    --tp-purple:          #6B47C2;
    --tp-purple-soft:     #F0EAFF;

    --tp-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --tp-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --tp-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --tp-radius:          14px;
    --tp-radius-sm:       10px;

    --tp-ease:            cubic-bezier(.2, .7, .2, 1);
    --tp-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--tp-text);
    animation: tpPageEnter 520ms var(--tp-ease) both;
}

.training-page *,
.training-page *::before,
.training-page *::after {
    box-sizing: border-box;
}

.training-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes tpPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes tpFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes tpFadeIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}


/* ---------- Page heading ---------- */

.training-page .training-page-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--tp-border);
    animation: tpFadeUp 560ms 40ms var(--tp-ease) both;
}

.training-page .training-page-heading h1 {
    margin: 0;
    color: var(--tp-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.training-page .training-page-heading p {
    margin: 10px 0 0;
    max-width: 620px;
    color: var(--tp-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.training-page .training-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 18px;
    border: 1px solid var(--tp-blue);
    border-radius: var(--tp-radius-sm);
    background: var(--tp-blue);
    color: #FFFFFF;
    font: 700 12.5px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color 420ms var(--tp-ease-out),
        border-color 420ms var(--tp-ease-out),
        transform 420ms var(--tp-ease-out),
        box-shadow 420ms var(--tp-ease-out);
}

.training-page .training-primary-btn:hover {
    background: var(--tp-blue-deep);
    border-color: var(--tp-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
    text-decoration: none;
}

.training-page .training-primary-btn:active {
    transform: translateY(0);
    box-shadow: none;
}

.training-page .training-primary-btn span,
.training-page .training-primary-btn i {
    font-size: 15px;
    line-height: 1;
}


/* ---------- Alerts ---------- */

.training-page .training-alert {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: var(--tp-radius-sm);
    font: 600 12.5px/1.5 'Inter', system-ui, sans-serif;
    animation: tpFadeUp 520ms var(--tp-ease) both;
}

.training-page .training-alert-icon {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    flex: 0 0 24px;
    border-radius: 50%;
    font-size: 13px;
    font-weight: 800;
}

.training-page .training-alert-success {
    border: 1px solid #CDECDD;
    background: var(--tp-green-soft);
    color: var(--tp-green-deep);
}

.training-page .training-alert-success .training-alert-icon {
    background: #D3F0E0;
    color: var(--tp-green-deep);
}

.training-page .training-alert-error {
    border: 1px solid #F5D5D5;
    background: var(--tp-red-soft);
    color: #A52A2A;
}

.training-page .training-alert-error .training-alert-icon {
    background: #F9DCDC;
    color: #A52A2A;
}


/* ---------- Stats grid ---------- */

.training-page .training-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.training-page .training-stat-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
    padding: 18px 20px;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--tp-blue-glow) 0%, transparent 55%),
        var(--tp-surface);
    box-shadow: var(--tp-shadow-1);
    transition:
        transform 460ms var(--tp-ease-out),
        box-shadow 460ms var(--tp-ease-out),
        border-color 460ms var(--tp-ease-out);
    animation: tpFadeUp 600ms var(--tp-ease) both;
    will-change: transform, box-shadow;
}

.training-page .training-stat-card:nth-child(1) { animation-delay: 100ms; }
.training-page .training-stat-card:nth-child(2) { animation-delay: 140ms; }
.training-page .training-stat-card:nth-child(3) { animation-delay: 180ms; }
.training-page .training-stat-card:nth-child(4) { animation-delay: 220ms; }

.training-page .training-stat-card:hover {
    transform: translateY(-5px) scale(1.01);
    border-color: var(--tp-border-strong);
    box-shadow: var(--tp-shadow-lift);
}

.training-page .training-stat-icon {
    width: 46px;
    height: 46px;
    flex: 0 0 46px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 22px;
    transition:
        transform 460ms var(--tp-ease-out),
        box-shadow 460ms var(--tp-ease-out);
}

.training-page .training-stat-card:hover .training-stat-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.training-page .training-stat-icon.stat-blue {
    background: var(--tp-blue-soft);
    color: var(--tp-blue);
}

.training-page .training-stat-icon.stat-green {
    background: var(--tp-green-soft);
    color: var(--tp-green-deep);
}

.training-page .training-stat-icon.stat-orange {
    background: var(--tp-orange-soft);
    color: var(--tp-orange-deep);
}

.training-page .training-stat-icon.stat-purple {
    background: var(--tp-purple-soft);
    color: var(--tp-purple);
}

.training-page .training-stat-card > div:last-child {
    min-width: 0;
}

.training-page .training-stat-card span {
    display: block;
    margin-bottom: 6px;
    color: var(--tp-muted);
    font: 700 10.5px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    transition: color 460ms var(--tp-ease-out);
}

.training-page .training-stat-card strong {
    display: block;
    color: var(--tp-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    transition:
        color 460ms var(--tp-ease-out),
        transform 460ms var(--tp-ease-out);
}

.training-page .training-stat-card:hover strong {
    color: var(--tp-blue);
    transform: translateX(2px);
}

.training-page .training-stat-card:hover span {
    color: var(--tp-heading);
}


/* ---------- Panels ---------- */

.training-page .training-panel {
    padding: 16px 20px;
    margin-bottom: 20px;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius);
    background: var(--tp-surface);
    box-shadow: var(--tp-shadow-1);
    animation: tpFadeUp 600ms var(--tp-ease) both;
    transition:
        box-shadow 360ms var(--tp-ease-out),
        border-color 360ms var(--tp-ease-out);
}

.training-page .training-panel:hover {
    border-color: var(--tp-border-strong);
    box-shadow: var(--tp-shadow-2);
}

.training-page #addTrainingForm {
    padding: 14px 18px 16px;
}

.training-page .training-panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding-bottom: 12px;
    margin-bottom: 14px;
    border-bottom: 1px solid var(--tp-border-hairline);
}

.training-page .training-panel-heading h2 {
    margin: 0;
    color: var(--tp-heading);
    font: 700 14.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.training-page .training-panel-heading p {
    margin: 3px 0 0;
    color: var(--tp-muted);
    font: 400 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.training-page .training-section-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 26px;
    padding: 0 8px;
    border: 1px solid var(--tp-border-strong);
    border-radius: 7px;
    background: var(--tp-blue-soft);
    color: var(--tp-blue-deep);
    font: 800 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
}

.training-page .training-total-count {
    display: inline-flex;
    align-items: center;
    padding: 7px 13px;
    border: 1px solid var(--tp-border-strong);
    border-radius: 20px;
    background: var(--tp-blue-soft);
    color: var(--tp-blue-deep);
    font: 700 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
}


/* ---------- Create form (2-column balanced layout) ---------- */

.training-page .training-create-form {
    display: block;
}

.training-page .training-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 18px;
    align-items: start;
}

.training-page .training-form-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 0;
}

/* Right-half wrapper: holds Start Date + End Date side by side */
.training-page .training-form-dates {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    min-width: 0;
}

.training-page .training-form-group label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--tp-heading);
    font: 600 11px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
}

.training-page .training-form-group label i {
    font-size: 13px;
    color: var(--tp-blue);
}

.training-page .training-form-group label .req {
    color: var(--tp-red);
    font-weight: 700;
    margin-left: 2px;
}

.training-page .training-form-group input[type="text"],
.training-page .training-form-group input[type="number"],
.training-page .training-form-group input[type="date"],
.training-page .training-form-group textarea,
.training-page .training-form-group select {
    width: 100%;
    min-height: 36px;
    padding: 7px 11px;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius-sm);
    background: #FFFFFF;
    color: var(--tp-heading);
    font: 500 12px/1.45 'Inter', system-ui, sans-serif;
    color-scheme: light;
    transition:
        border-color 200ms var(--tp-ease),
        box-shadow 200ms var(--tp-ease);
}

.training-page .training-form-group input[type="date"] {
    padding-right: 8px;
}

.training-page .training-form-group textarea {
    min-height: 62px;
    max-height: 120px;
    resize: vertical;
    line-height: 1.55;
}

.training-page .training-form-group input:focus,
.training-page .training-form-group textarea:focus,
.training-page .training-form-group select:focus {
    outline: 0;
    border-color: var(--tp-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

/* Custom chevron for the form select */
.training-page .training-form-group select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 34px;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
}

/* Fee input with TZS prefix — compact */
.training-page .training-form-fee .training-fee-input {
    max-width: 220px;
}

.training-page .training-fee-input {
    display: flex;
    align-items: stretch;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius-sm);
    background: #FFFFFF;
    overflow: hidden;
    transition:
        border-color 200ms var(--tp-ease),
        box-shadow 200ms var(--tp-ease);
}

.training-page .training-fee-input:focus-within {
    border-color: var(--tp-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.training-page .training-fee-input span {
    display: inline-flex;
    align-items: center;
    padding: 0 10px;
    background: var(--tp-surface-tint);
    color: var(--tp-muted);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    border-right: 1px solid var(--tp-border-hairline);
}

.training-page .training-fee-input input {
    flex: 1;
    min-width: 0;
    border: 0;
    background: transparent;
    box-shadow: none !important;
}

/* Form footer — note + Save button */
.training-page .training-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 14px;
    margin-top: 16px;
    border: 1px solid var(--tp-border-hairline);
    border-radius: var(--tp-radius-sm);
    background: var(--tp-surface-tint);
}

.training-page .training-form-footer p {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    color: var(--tp-muted);
    font: 500 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.training-page .training-form-footer p i {
    font-size: 14px;
    color: var(--tp-blue);
}

.training-page .training-form-footer .training-primary-btn {
    min-height: 36px;
    padding: 0 16px;
    font-size: 12px;
}


/* ---------- Toolbar (search + status filter) ---------- */

.training-page .training-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 0 16px;
    margin-bottom: 16px;
    border-bottom: 1px solid var(--tp-border-hairline);
}

.training-page .training-search {
    position: relative;
    flex: 1;
    max-width: 420px;
    min-width: 0;
}

.training-page .training-search > span {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    color: var(--tp-muted);
    font-size: 16px;
    pointer-events: none;
}

.training-page .training-search input {
    width: 100%;
    min-height: 38px;
    padding: 7px 12px 7px 38px;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius-sm);
    background: #FFFFFF;
    color: var(--tp-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    transition:
        border-color 200ms var(--tp-ease),
        box-shadow 200ms var(--tp-ease);
}

.training-page .training-search input:focus {
    outline: 0;
    border-color: var(--tp-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.training-page .training-toolbar select {
    min-height: 38px;
    padding: 7px 34px 7px 12px;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius-sm);
    background: #FFFFFF;
    color: var(--tp-heading);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'><path d='M1 1.5L6 6.5L11 1.5' stroke='%237C8CA4' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/></svg>");
    background-repeat: no-repeat;
    background-position: right 12px center;
    cursor: pointer;
    transition:
        border-color 200ms var(--tp-ease),
        box-shadow 200ms var(--tp-ease);
}

.training-page .training-toolbar select:focus {
    outline: 0;
    border-color: var(--tp-blue);
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}


/* ---------- Training table ---------- */

.training-page .training-table-wrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--tp-border);
    border-radius: var(--tp-radius-sm);
    -webkit-overflow-scrolling: touch;
}

.training-page .training-table-wrapper::-webkit-scrollbar {
    height: 10px;
}

.training-page .training-table-wrapper::-webkit-scrollbar-track {
    background: #F0F3F8;
    border-radius: 6px;
}

.training-page .training-table-wrapper::-webkit-scrollbar-thumb {
    background: #C9D5E5;
    border-radius: 6px;
}

.training-page .training-table-wrapper::-webkit-scrollbar-thumb:hover {
    background: var(--tp-blue);
}

.training-page .training-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.training-page .training-table th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 13px 15px;
    border-bottom: 1px solid var(--tp-border);
    background: #F6F9FE;
    color: var(--tp-muted);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}

.training-page .training-table td {
    padding: 13px 15px;
    border-bottom: 1px solid var(--tp-border-hairline);
    color: var(--tp-text);
    font: 400 12.5px/1.5 'Inter', system-ui, sans-serif;
    vertical-align: middle;
}

.training-page .training-table tbody tr {
    transition: background-color 400ms var(--tp-ease-out);
}

.training-page .training-table tbody tr:nth-child(even) {
    background: #FBFCFE;
}

.training-page .training-table tbody tr:hover {
    background: #F7FAFE;
}

.training-page .training-table tbody tr:hover td:first-child {
    box-shadow: inset 2px 0 0 var(--tp-border-strong);
}

.training-page .training-table tbody tr:last-child td {
    border-bottom: 0;
}

.training-page .training-programme-cell {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.training-page .training-row-icon {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: var(--tp-blue-soft);
    color: var(--tp-blue);
    font-size: 16px;
}

.training-page .training-programme-cell strong {
    display: block;
    color: var(--tp-heading);
    font: 600 12.5px/1.4 'Inter', system-ui, sans-serif;
}

.training-page .training-programme-cell small {
    display: block;
    margin-top: 2px;
    color: var(--tp-muted);
    font: 500 11px/1.35 'Manrope', 'Inter', sans-serif;
}

.training-page .training-venue {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--tp-text);
    font: 500 12px/1.4 'Inter', system-ui, sans-serif;
}

.training-page .training-date-range {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--tp-text);
    font: 500 11.5px/1.4 'Inter', system-ui, sans-serif;
    white-space: nowrap;
}

.training-page .training-date-range strong {
    color: var(--tp-heading);
    font-weight: 600;
}

.training-page .training-date-range span {
    color: var(--tp-muted);
    font-size: 10.5px;
    font-weight: 500;
}

.training-page .training-fee-value {
    color: var(--tp-heading);
    font: 700 12.5px/1.3 'Inter', system-ui, sans-serif;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.training-page .training-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 20px;
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.training-page .training-status-badge.badge-success {
    background: var(--tp-green-soft);
    color: var(--tp-green-deep);
}

.training-page .training-status-badge.badge-warning {
    background: var(--tp-orange-soft);
    color: var(--tp-orange-deep);
}

.training-page .training-status-badge.badge-danger {
    background: var(--tp-red-soft);
    color: var(--tp-red-deep);
}

.training-page .training-status-badge.badge-info {
    background: var(--tp-blue-soft);
    color: var(--tp-blue-deep);
}

.training-page .training-status-badge.badge-neutral {
    background: var(--tp-border-hairline);
    color: var(--tp-text);
}

.training-page .training-no-results {
    padding: 30px 16px;
    text-align: center;
    color: var(--tp-muted);
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
}

.training-page .training-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 56px 24px;
    border: 1px dashed var(--tp-border-strong);
    border-radius: var(--tp-radius-sm);
    background: var(--tp-surface-tint);
    text-align: center;
}

.training-page .training-empty-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--tp-orange-soft);
    color: var(--tp-orange-deep);
    font-size: 24px;
}

.training-page .training-empty-state h3 {
    margin: 0;
    color: var(--tp-heading);
    font: 700 15.5px/1.3 'Inter', system-ui, sans-serif;
}

.training-page .training-empty-state p {
    max-width: 420px;
    margin: 0;
    color: var(--tp-muted);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}


/* ---------- Responsive ---------- */

@media (max-width: 1150px) {
    .training-page .training-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 800px) {
    .training-page .training-page-heading {
        flex-direction: column;
        gap: 14px;
    }

    .training-page .training-page-heading h1 {
        font-size: 22px;
    }

    .training-page .training-panel {
        padding: 14px 16px;
    }

    .training-page .training-panel-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .training-page .training-form-grid {
        grid-template-columns: 1fr;
    }

    .training-page .training-form-dates {
        grid-template-columns: 1fr;
    }

    .training-page .training-form-fee .training-fee-input {
        max-width: none;
    }

    .training-page .training-form-footer {
        flex-direction: column;
        align-items: stretch;
    }

    .training-page .training-form-footer .training-primary-btn {
        width: 100%;
    }

    .training-page .training-toolbar {
        flex-direction: column;
        align-items: stretch;
    }

    .training-page .training-search {
        max-width: none;
    }

    .training-page .training-toolbar select {
        width: 100%;
    }
}

@media (max-width: 600px) {
    .training-page {
        padding: 18px 0 40px;
    }

    .training-page .training-stats-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .training-page .training-stat-card {
        padding: 14px;
    }

    .training-page .training-stat-card strong {
        font-size: 20px;
    }

    .training-page .training-primary-btn {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .training-page *,
    .training-page *::before,
    .training-page *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="training-page">

    <!-- Page heading -->
    <div class="training-page-heading">

        <div>
            <h1>Training Management</h1>
            <p>
                Create, organise and monitor PRIME DIPLOMATS training programmes.
            </p>
        </div>

        <?php if ($canManage): ?>
            <a href="#addTrainingForm" class="training-primary-btn">
                <i class="bx bx-plus" aria-hidden="true"></i>
                Add New Training
            </a>
        <?php endif; ?>

    </div>


    <!-- Success message -->
    <?php if (isset($_GET['created']) && $_GET['created'] === '1'): ?>

        <div class="training-alert training-alert-success">
            <span class="training-alert-icon" aria-hidden="true">
                <i class="bx bx-check"></i>
            </span>
            Training programme has been created successfully.
        </div>

    <?php endif; ?>


    <!-- Error message -->
    <?php if ($error !== ''): ?>

        <div class="training-alert training-alert-error">
            <span class="training-alert-icon" aria-hidden="true">
                <i class="bx bx-error"></i>
            </span>
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- Statistics -->
    <div class="training-stats-grid">

        <div class="training-stat-card">
            <div class="training-stat-icon stat-blue" aria-hidden="true">
                <i class="bx bx-book-open"></i>
            </div>
            <div>
                <span>Total Trainings</span>
                <strong data-tp-count="<?= (int) $stats['total'] ?>">
                    <?= number_format($stats['total']) ?>
                </strong>
            </div>
        </div>

        <div class="training-stat-card">
            <div class="training-stat-icon stat-green" aria-hidden="true">
                <i class="bx bx-check-circle"></i>
            </div>
            <div>
                <span>Published</span>
                <strong data-tp-count="<?= (int) $stats['published'] ?>">
                    <?= number_format($stats['published']) ?>
                </strong>
            </div>
        </div>

        <div class="training-stat-card">
            <div class="training-stat-icon stat-orange" aria-hidden="true">
                <i class="bx bx-edit"></i>
            </div>
            <div>
                <span>Draft</span>
                <strong data-tp-count="<?= (int) $stats['draft'] ?>">
                    <?= number_format($stats['draft']) ?>
                </strong>
            </div>
        </div>

        <div class="training-stat-card">
            <div class="training-stat-icon stat-purple" aria-hidden="true">
                <i class="bx bx-time"></i>
            </div>
            <div>
                <span>Completed</span>
                <strong data-tp-count="<?= (int) $stats['completed'] ?>">
                    <?= number_format($stats['completed']) ?>
                </strong>
            </div>
        </div>

    </div>


    <!-- Add training form -->
    <?php if ($canManage): ?>

        <section class="training-panel" id="addTrainingForm">

            <div class="training-panel-heading">
                <div>
                    <h2>Add New Training</h2>
                    <p>Enter the programme information below.</p>
                </div>

                <span class="training-section-number">01</span>
            </div>

            <form method="POST" class="training-create-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <div class="training-form-grid">

                    <!-- Row 1: Title | Venue -->
                    <div class="training-form-group">
                        <label for="trainingTitle">
                            <i class="bx bxs-book" aria-hidden="true"></i>
                            Training Title <span class="req"></span>
                        </label>
                        <input
                            type="text"
                            id="trainingTitle"
                            name="title"
                            maxlength="255"
                            placeholder="Enter training programme title..."
                            value="<?= e($old['title']) ?>"
                            required
                        >
                    </div>

                    <div class="training-form-group">
                        <label for="trainingVenue">
                            <i class="bx bxs-map-pin" aria-hidden="true"></i>
                            Venue <span class="req"></span>
                        </label>
                        <input
                            type="text"
                            id="trainingVenue"
                            name="venue"
                            maxlength="200"
                            placeholder="Enter training venue..."
                            value="<?= e($old['venue']) ?>"
                            required
                        >
                    </div>

                    <!-- Row 2: Description | Programme Status -->
                    <div class="training-form-group">
                        <label for="trainingDescription">
                            <i class="bx bxs-file-text" aria-hidden="true"></i>
                            Description
                        </label>
                        <textarea
                            id="trainingDescription"
                            name="description"
                            rows="3"
                            placeholder="Describe the training programme, objectives and key topics..."
                        ><?= e($old['description']) ?></textarea>
                    </div>

                    <div class="training-form-group">
                        <label for="trainingStatus">
                            <i class="bx bxs-bar-chart-alt-2" aria-hidden="true"></i>
                            Programme Status
                        </label>
                        <select id="trainingStatus" name="status" required>
                            <option value="draft" <?= $old['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                            <option value="published" <?= $old['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                            <option value="completed" <?= $old['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= $old['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>

                    <!-- Row 3: Training Fee (left) | Start Date + End Date (right, side by side) -->
                    <div class="training-form-group training-form-fee">
                        <label for="trainingFee">
                            <i class="bx bxs-coin-stack" aria-hidden="true"></i>
                            Training Fee
                        </label>
                        <div class="training-fee-input">
                            <span>TZS</span>
                            <input
                                type="number"
                                id="trainingFee"
                                name="fee"
                                min="0.01"
                                max="9999999999.99"
                                step="0.01"
                                placeholder="500000.00"
                                value="<?= e($old['fee']) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="training-form-dates">
                        <div class="training-form-group">
                            <label for="trainingStartDate">
                                <i class="bx bxs-calendar" aria-hidden="true"></i>
                                Start Date <span class="req"></span>
                            </label>
                            <input
                                type="date"
                                id="trainingStartDate"
                                name="start_date"
                                value="<?= e($old['start_date']) ?>"
                                required
                            >
                        </div>

                        <div class="training-form-group">
                            <label for="trainingEndDate">
                                <i class="bx bxs-calendar" aria-hidden="true"></i>
                                End Date <span class="req"></span>
                            </label>
                            <input
                                type="date"
                                id="trainingEndDate"
                                name="end_date"
                                value="<?= e($old['end_date']) ?>"
                                required
                            >
                        </div>
                    </div>

                </div>


                <div class="training-form-footer">
                    <p>
                        <i class="bx bxs-info-circle" aria-hidden="true"></i>
                        All training fees are recorded in Tanzanian Shillings (TZS).
                    </p>

                    <button type="submit" class="training-primary-btn">
                        <i class="bx bx-save" aria-hidden="true"></i>
                        Save Training
                    </button>
                </div>

            </form>

        </section>

    <?php endif; ?>


    <!-- Training listing -->
    <section class="training-panel">

        <div class="training-panel-heading training-list-heading">

            <div>
                <h2>Available Trainings</h2>
                <p>All training programmes registered in the system.</p>
            </div>

            <span class="training-total-count">
                <?= number_format($stats['total']) ?> Programmes
            </span>

        </div>


        <!-- Search and filters -->
        <div class="training-toolbar">

            <div class="training-search">
                <span aria-hidden="true">
                    <i class="bx bx-search"></i>
                </span>

                <input
                    type="search"
                    id="trainingSearch"
                    placeholder="Search title, venue or training ID..."
                    autocomplete="off"
                >
            </div>

            <select id="trainingStatusFilter" aria-label="Filter by status">
                <option value="all">All Statuses</option>
                <option value="published">Published</option>
                <option value="draft">Draft</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
            </select>

        </div>


        <?php if (empty($trainings)): ?>

            <div class="training-empty-state">
                <div class="training-empty-icon" aria-hidden="true">
                    <i class="bx bx-book-open"></i>
                </div>
                <h3>No training programmes yet</h3>
                <p>
                    Add your first training programme to start managing
                    PRIME DIPLOMATS events.
                </p>
            </div>

        <?php else: ?>

            <div class="training-table-wrapper">

                <table class="training-table">

                    <thead>
                        <tr>
                            <th>Programme</th>
                            <th>Venue</th>
                            <th>Training Dates</th>
                            <th>Training Fee</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody id="trainingTableBody">

                        <?php foreach ($trainings as $training): ?>

                            <?php
                            $status = $training['status'] ?? 'draft';
                            ?>

                            <tr
                                class="training-row"
                                data-status="<?= e($status) ?>"
                                data-search="<?= e(strtolower(
                                    ($training['title'] ?? '') . ' ' .
                                    ($training['venue'] ?? '') . ' ' .
                                    ($training['id'] ?? '')
                                )) ?>"
                            >

                                <td>
                                    <div class="training-programme-cell">
                                        <span class="training-row-icon" aria-hidden="true">
                                            <i class="bx bx-book-open"></i>
                                        </span>

                                        <div>
                                            <strong>
                                                <?= e($training['title']) ?>
                                            </strong>

                                            <small>
                                                Training #<?= (int) $training['id'] ?>
                                            </small>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <span class="training-venue">
                                        <?= e($training['venue']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="training-date-range">
                                        <strong>
                                            <?= e($formatDate($training['start_date'])) ?>
                                        </strong>

                                        <span>to</span>

                                        <strong>
                                            <?= e($formatDate($training['end_date'])) ?>
                                        </strong>
                                    </div>
                                </td>

                                <td>
                                    <strong class="training-fee-value">
                                        <?= e($training['currency'] ?? 'TZS') ?>
                                        <?= number_format((float) $training['fee'], 2) ?>
                                    </strong>
                                </td>

                                <td>
                                    <span class="training-status-badge badge-<?= e($statusClass($status)) ?>">
                                        <?= e(ucfirst($status)) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <div class="training-no-results" id="trainingNoResults" hidden>
                    No training programmes match your search.
                </div>

            </div>

        <?php endif; ?>

    </section>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    /* --------------------------------------------------------------
       1. Filter trainings (existing behavior — unchanged)
       -------------------------------------------------------------- */
    const searchInput = document.getElementById('trainingSearch');
    const statusFilter = document.getElementById('trainingStatusFilter');
    const rows = document.querySelectorAll('.training-row');
    const noResults = document.getElementById('trainingNoResults');

    function filterTrainings() {

        if (!searchInput || !statusFilter) {
            return;
        }

        const searchTerm = searchInput.value.trim().toLowerCase();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const searchableText = row.dataset.search || '';
            const rowStatus = row.dataset.status || '';

            const matchesSearch = searchableText.includes(searchTerm);

            const matchesStatus =
                selectedStatus === 'all' ||
                rowStatus === selectedStatus;

            const visible = matchesSearch && matchesStatus;

            row.hidden = !visible;

            if (visible) {
                visibleCount++;
            }
        });

        if (noResults) {
            noResults.hidden = visibleCount > 0;
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', filterTrainings);
    }

    if (statusFilter) {
        statusFilter.addEventListener('change', filterTrainings);
    }

    /* --------------------------------------------------------------
       2. Count-up animation for stat numbers
       -------------------------------------------------------------- */
    (function initCountUp() {

        var reducedMotion = window.matchMedia &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var values = document.querySelectorAll('.training-page [data-tp-count]');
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
            var target = parseFloat(el.getAttribute('data-tp-count'));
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