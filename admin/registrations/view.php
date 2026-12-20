<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../app/models/Registration.php';

require_permission('registrations.view');

$pageTitle = 'Registration Details';

/*
|--------------------------------------------------------------------------
| Validate registration ID
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid registration ID.');
}

/*
|--------------------------------------------------------------------------
| Load registration data
|--------------------------------------------------------------------------
*/

$model = new Registration();

try {
    $registration = $model->findById($id);

    if (!$registration) {
        http_response_code(404);
        exit('Registration not found.');
    }

    $training = $model->getTraining($registration);
    $participants = $model->getParticipants($id);
    $invoice = $model->getInvoice($id);

} catch (Throwable $e) {

    error_log('Registration details error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to load registration details.');
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

$formatLabel = static function ($value): string {
    return ucwords(str_replace('_', ' ', (string) $value));
};

$formatDate = static function ($value, bool $withTime = false): string {
    if (empty($value)) {
        return '—';
    }

    try {
        $date = new DateTime($value);

        return $date->format(
            $withTime ? 'd M Y, H:i' : 'd M Y'
        );

    } catch (Throwable $e) {
        return (string) $value;
    }
};

$money = static function ($amount, $currency = 'TZS'): string {
    if ($amount === null || $amount === '') {
        return '—';
    }

    return strtoupper((string) $currency) . ' ' .
        number_format((float) $amount, 2);
};

$statusClass = static function ($status): string {

    $status = strtolower((string) $status);

    $classes = [
        'paid' => 'success',
        'confirmed' => 'success',
        'sent' => 'success',
        'generated' => 'info',
        'published' => 'success',
        'pending_payment' => 'warning',
        'payment_submitted' => 'info',
        'pending' => 'warning',
        'overdue' => 'danger',
        'failed' => 'danger',
        'rejected' => 'danger',
        'cancelled' => 'danger',
        'refunded' => 'info',
        'completed' => 'success',
        'draft' => 'neutral',
        'not_generated' => 'neutral',
    ];

    return $classes[$status] ?? 'neutral';
};

$showStatus = static function ($status) use ($formatLabel, $statusClass): void {
    $status = (string) ($status ?: 'unknown');

    echo '<span class="registration-status status-' .
        e($statusClass($status)) . '">' .
        e($formatLabel($status)) .
        '</span>';
};

$showValue = static function ($value): string {
    if ($value === null || $value === '') {
        return '<span class="empty-value">—</span>';
    }

    return e((string) $value);
};

$registrationStatus = $registration['status'] ?? 'unknown';
$registrationType = $registration['registration_type'] ?? 'individual';

$participantCount = count($participants);

$invoiceStatus = $invoice['status'] ?? 'not_generated';

require __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — REGISTRATION DETAILS
   Premium corporate interface — scoped to .registration-detail-page
   ========================================================================== */

.registration-detail-page {
    --rd-surface:         #FFFFFF;
    --rd-surface-tint:    #F5F9FF;
    --rd-border:          #E3EAF4;
    --rd-border-strong:   #C9DBF3;
    --rd-border-hairline: #EEF2F8;

    --rd-heading:         #142B52;
    --rd-text:            #44546B;
    --rd-muted:           #7C8CA4;
    --rd-faint:           #A0AEC0;

    --rd-blue:            #1769C2;
    --rd-blue-deep:       #123B73;
    --rd-blue-soft:       #EAF2FF;
    --rd-blue-glow:       rgba(23, 105, 194, 0.07);

    --rd-green:           #159B72;
    --rd-green-soft:      #E6F7F0;
    --rd-green-deep:      #0F7A59;

    --rd-orange:          #EF941D;
    --rd-orange-soft:     #FFF3DF;
    --rd-orange-deep:     #B4690A;

    --rd-red:             #E94B61;
    --rd-red-soft:        #FFF0F2;
    --rd-red-deep:        #C62F46;

    --rd-purple:          #6B47C2;
    --rd-purple-soft:     #F0EAFF;

    --rd-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --rd-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --rd-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --rd-radius:          14px;
    --rd-radius-sm:       10px;

    --rd-ease:            cubic-bezier(.2, .7, .2, 1);
    --rd-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1380px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--rd-text);
    animation: rdPageEnter 520ms var(--rd-ease) both;
}

.registration-detail-page *,
.registration-detail-page *::before,
.registration-detail-page *::after {
    box-sizing: border-box;
}

.registration-detail-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes rdPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes rdFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes rdPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(239, 148, 29, .4); }
    50%      { box-shadow: 0 0 0 6px rgba(239, 148, 29, 0); }
}


/* ---------- Page heading ---------- */

.registration-detail-page .registration-detail-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--rd-border);
    animation: rdFadeUp 560ms 40ms var(--rd-ease) both;
}

.registration-detail-page .registration-breadcrumb {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: var(--rd-muted);
    font: 600 11.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
}

.registration-detail-page .registration-breadcrumb a {
    color: var(--rd-blue);
    text-decoration: none;
    transition: color 200ms var(--rd-ease);
}

.registration-detail-page .registration-breadcrumb a:hover {
    color: var(--rd-blue-deep);
    text-decoration: underline;
}

.registration-detail-page .registration-breadcrumb span {
    color: var(--rd-faint);
}

.registration-detail-page .registration-detail-heading h1 {
    margin: 0;
    color: var(--rd-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.registration-detail-page .registration-detail-heading p {
    margin: 8px 0 0;
    max-width: 620px;
    color: var(--rd-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.registration-detail-page .registration-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid var(--rd-border);
    border-radius: var(--rd-radius-sm);
    background: var(--rd-surface);
    color: var(--rd-blue-deep);
    font: 700 12px/1 'Inter', system-ui, sans-serif;
    text-decoration: none;
    flex-shrink: 0;
    transition:
        background-color 420ms var(--rd-ease-out),
        border-color 420ms var(--rd-ease-out),
        transform 420ms var(--rd-ease-out),
        box-shadow 420ms var(--rd-ease-out);
}

.registration-detail-page .registration-back-btn:hover {
    background: var(--rd-blue-soft);
    border-color: var(--rd-border-strong);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(20, 43, 82, .08);
    text-decoration: none;
}

.registration-detail-page .registration-back-btn i {
    font-size: 16px;
    line-height: 1;
}


/* ---------- Overview card ---------- */

.registration-detail-page .registration-overview-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 24px 26px;
    margin-bottom: 22px;
    border: 1px solid var(--rd-border);
    border-radius: var(--rd-radius);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--rd-blue-glow) 0%, transparent 55%),
        var(--rd-surface);
    box-shadow: var(--rd-shadow-1);
    animation: rdFadeUp 600ms 80ms var(--rd-ease) both;
    transition:
        box-shadow 360ms var(--rd-ease-out),
        border-color 360ms var(--rd-ease-out);
}

.registration-detail-page .registration-overview-card:hover {
    border-color: var(--rd-border-strong);
    box-shadow: var(--rd-shadow-2);
}

.registration-detail-page .registration-overview-main {
    display: flex;
    align-items: center;
    gap: 18px;
    min-width: 0;
}

.registration-detail-page .registration-icon {
    width: 64px;
    height: 64px;
    flex: 0 0 64px;
    display: grid;
    place-items: center;
    border-radius: 16px;
    background: var(--rd-blue-soft);
    color: var(--rd-blue);
    font-size: 28px;
    line-height: 1;
}

.registration-detail-page .registration-overline {
    display: block;
    margin-bottom: 6px;
    color: var(--rd-muted);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.registration-detail-page .registration-overview-main h2 {
    margin: 0;
    color: var(--rd-heading);
    font: 800 22px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.5px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.registration-detail-page .registration-overview-main p {
    margin: 4px 0 0;
    color: var(--rd-muted);
    font: 500 12.5px/1.45 'Inter', system-ui, sans-serif;
}

.registration-detail-page .registration-overview-status {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 6px;
    flex-shrink: 0;
}


/* ---------- Status badges ---------- */

.registration-detail-page .registration-status {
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

.registration-detail-page .registration-status::before {
    content: "";
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: currentColor;
}

.registration-detail-page .status-success {
    background: var(--rd-green-soft);
    color: var(--rd-green-deep);
}

.registration-detail-page .status-warning {
    background: var(--rd-orange-soft);
    color: var(--rd-orange-deep);
    animation: rdPulse 2.4s var(--rd-ease) infinite;
}

.registration-detail-page .status-danger {
    background: var(--rd-red-soft);
    color: var(--rd-red-deep);
}

.registration-detail-page .status-info {
    background: var(--rd-blue-soft);
    color: var(--rd-blue-deep);
}

.registration-detail-page .status-neutral {
    background: var(--rd-border-hairline);
    color: var(--rd-text);
}


/* ---------- Summary grid ---------- */

.registration-detail-page .registration-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.registration-detail-page .registration-summary-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
    padding: 18px 20px;
    border: 1px solid var(--rd-border);
    border-radius: var(--rd-radius);
    background: var(--rd-surface);
    box-shadow: var(--rd-shadow-1);
    transition:
        transform 460ms var(--rd-ease-out),
        box-shadow 460ms var(--rd-ease-out),
        border-color 460ms var(--rd-ease-out);
    animation: rdFadeUp 600ms var(--rd-ease) both;
    will-change: transform, box-shadow;
}

.registration-detail-page .registration-summary-card:nth-child(1) { animation-delay: 120ms; }
.registration-detail-page .registration-summary-card:nth-child(2) { animation-delay: 160ms; }
.registration-detail-page .registration-summary-card:nth-child(3) { animation-delay: 200ms; }

.registration-detail-page .registration-summary-card:hover {
    transform: translateY(-4px) scale(1.01);
    border-color: var(--rd-border-strong);
    box-shadow: var(--rd-shadow-lift);
}

.registration-detail-page .summary-icon {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    font-size: 20px;
    line-height: 1;
    transition:
        transform 460ms var(--rd-ease-out),
        box-shadow 460ms var(--rd-ease-out);
}

.registration-detail-page .registration-summary-card:hover .summary-icon {
    transform: translateY(-2px) scale(1.08);
    box-shadow: 0 6px 16px rgba(20, 43, 82, .12);
}

.registration-detail-page .summary-icon.blue {
    background: var(--rd-blue-soft);
    color: var(--rd-blue);
}

.registration-detail-page .summary-icon.purple {
    background: var(--rd-purple-soft);
    color: var(--rd-purple);
}

.registration-detail-page .summary-icon.green {
    background: var(--rd-green-soft);
    color: var(--rd-green-deep);
}

.registration-detail-page .registration-summary-card > div {
    min-width: 0;
}

.registration-detail-page .registration-summary-card > div > span {
    display: block;
    margin-bottom: 4px;
    color: var(--rd-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.registration-detail-page .registration-summary-card strong {
    display: block;
    color: var(--rd-heading);
    font: 700 14px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
    overflow-wrap: anywhere;
}


/* ---------- Detail grid ---------- */

.registration-detail-page .registration-detail-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr);
    gap: 20px;
    align-items: start;
}

.registration-detail-page .registration-detail-main {
    display: grid;
    gap: 20px;
    min-width: 0;
}

.registration-detail-page .registration-detail-sidebar {
    display: grid;
    gap: 20px;
    min-width: 0;
}


/* ---------- Panels ---------- */

.registration-detail-page .registration-panel {
    border: 1px solid var(--rd-border);
    border-radius: var(--rd-radius);
    background: var(--rd-surface);
    box-shadow: var(--rd-shadow-1);
    overflow: hidden;
    animation: rdFadeUp 600ms var(--rd-ease) both;
    transition:
        box-shadow 360ms var(--rd-ease-out),
        border-color 360ms var(--rd-ease-out);
}

.registration-detail-page .registration-panel:hover {
    border-color: var(--rd-border-strong);
    box-shadow: var(--rd-shadow-2);
}

.registration-detail-page .registration-panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
    background: linear-gradient(180deg, #FCFDFF, #FFFFFF);
}

.registration-detail-page .registration-panel-heading h2 {
    margin: 0;
    color: var(--rd-heading);
    font: 700 14.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.registration-detail-page .registration-panel-heading p {
    margin: 3px 0 0;
    color: var(--rd-muted);
    font: 400 11.5px/1.5 'Inter', system-ui, sans-serif;
}

.registration-detail-page .panel-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 34px;
    height: 26px;
    padding: 0 8px;
    border: 1px solid var(--rd-border-strong);
    border-radius: 7px;
    background: var(--rd-blue-soft);
    color: var(--rd-blue-deep);
    font: 800 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
}

.registration-detail-page .participant-count {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    border: 1px solid var(--rd-border-strong);
    border-radius: 20px;
    background: var(--rd-blue-soft);
    color: var(--rd-blue-deep);
    font: 700 11px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
}


/* ---------- Info grid ---------- */

.registration-detail-page .registration-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0;
    border-top: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .registration-info-item {
    padding: 14px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
    border-right: 1px solid var(--rd-border-hairline);
    min-width: 0;
}

.registration-detail-page .registration-info-item:nth-child(2n) {
    border-right: 0;
}

.registration-detail-page .registration-info-item:nth-last-child(-n+2) {
    border-bottom: 0;
}

.registration-detail-page .registration-info-item span {
    display: block;
    margin-bottom: 5px;
    color: var(--rd-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.registration-detail-page .registration-info-item strong {
    display: block;
    color: var(--rd-heading);
    font: 600 12.5px/1.45 'Inter', system-ui, sans-serif;
    overflow-wrap: anywhere;
}

.registration-detail-page .registration-money {
    color: var(--rd-blue-deep) !important;
    font: 800 13px/1.3 'Inter', system-ui, sans-serif !important;
    font-variant-numeric: tabular-nums;
}

.registration-detail-page .empty-value {
    color: var(--rd-faint);
    font-style: italic;
    font-weight: 500;
}


/* ---------- Training detail banner ---------- */

.registration-detail-page .training-detail-banner {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--rd-blue-glow) 0%, transparent 55%),
        var(--rd-surface-tint);
}

.registration-detail-page .training-detail-banner > div {
    min-width: 0;
}

.registration-detail-page .training-detail-banner h3 {
    margin: 0;
    color: var(--rd-heading);
    font: 700 15px/1.35 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.registration-detail-page .training-detail-banner p {
    margin: 4px 0 0;
    color: var(--rd-muted);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
}

.registration-detail-page .training-description {
    padding: 18px 22px;
    border-top: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .training-description span {
    display: block;
    margin-bottom: 6px;
    color: var(--rd-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.registration-detail-page .training-description p {
    margin: 0;
    color: var(--rd-text);
    font: 400 12.5px/1.65 'Inter', system-ui, sans-serif;
}


/* ---------- Participants ---------- */

.registration-detail-page .participant-list {
    display: grid;
    gap: 0;
}

.registration-detail-page .participant-card {
    padding: 22px 22px 18px;
    border-bottom: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .participant-card:last-child {
    border-bottom: 0;
}

.registration-detail-page .participant-card-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 16px;
}

.registration-detail-page .participant-identity {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.registration-detail-page .participant-avatar {
    width: 46px;
    height: 46px;
    flex: 0 0 46px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: var(--rd-blue-soft);
    color: var(--rd-blue);
    font: 800 18px/1 'Inter', system-ui, sans-serif;
}

.registration-detail-page .participant-number {
    display: block;
    margin-bottom: 3px;
    color: var(--rd-muted);
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.registration-detail-page .participant-identity h3 {
    margin: 0;
    color: var(--rd-heading);
    font: 700 14.5px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.2px;
}

.registration-detail-page .primary-participant {
    display: inline-flex;
    align-items: center;
    margin-top: 4px;
    padding: 3px 9px;
    border-radius: 20px;
    background: var(--rd-green-soft);
    color: var(--rd-green-deep);
    font: 700 9.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.registration-detail-page .participant-section-label {
    display: block;
    padding: 0 0 8px;
    margin: 12px 0 0;
    color: var(--rd-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    border-bottom: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .participant-info-grid {
    border-top: 0;
    margin-bottom: 4px;
}

.registration-detail-page .participant-info-grid .registration-info-item {
    padding: 12px 16px;
}

.registration-detail-page .participant-info-grid .registration-info-item:first-child,
.registration-detail-page .participant-info-grid .registration-info-item:nth-child(2n+1) {
    padding-left: 18px;
}

.registration-detail-page .participant-info-grid .registration-info-item:nth-child(2n) {
    padding-right: 18px;
}

.registration-detail-page .participant-info-grid .registration-info-item:nth-last-child(-n+2) {
    border-bottom: 0;
}


/* ---------- Invoice panel ---------- */

.registration-detail-page .invoice-panel .invoice-amount-box {
    position: relative;
    padding: 20px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
    background:
        radial-gradient(120% 90% at 100% 0%, var(--rd-blue-glow) 0%, transparent 55%),
        var(--rd-surface-tint);
    text-align: left;
}

.registration-detail-page .invoice-panel .invoice-amount-box > span {
    display: block;
    margin-bottom: 8px;
    color: var(--rd-muted);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.6px;
    text-transform: uppercase;
}

.registration-detail-page .invoice-panel .invoice-amount-box > strong {
    display: block;
    margin-bottom: 10px;
    color: var(--rd-heading);
    font: 800 24px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.registration-detail-page .invoice-panel .invoice-amount-box .registration-status {
    position: absolute;
    top: 16px;
    right: 16px;
    margin: 0;
}

.registration-detail-page .invoice-information {
    display: grid;
    gap: 0;
}

.registration-detail-page .invoice-information > div {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .invoice-information > div:last-child {
    border-bottom: 0;
}

.registration-detail-page .invoice-information span {
    color: var(--rd-muted);
    font: 700 10px/1.4 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    flex-shrink: 0;
}

.registration-detail-page .invoice-information strong {
    color: var(--rd-heading);
    font: 600 12px/1.4 'Inter', system-ui, sans-serif;
    text-align: right;
    overflow-wrap: anywhere;
}


/* ---------- Status summary ---------- */

.registration-detail-page .registration-status-summary {
    display: grid;
}

.registration-detail-page .status-summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 14px 22px;
    border-bottom: 1px solid var(--rd-border-hairline);
}

.registration-detail-page .status-summary-row:last-child {
    border-bottom: 0;
}

.registration-detail-page .status-summary-row > span:first-child {
    color: var(--rd-muted);
    font: 700 10px/1.4 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.registration-detail-page .status-summary-row strong {
    color: var(--rd-heading);
    font: 700 13px/1.3 'Inter', system-ui, sans-serif;
    font-variant-numeric: tabular-nums;
}

.registration-detail-page .registration-status-note {
    margin: 0;
    padding: 14px 22px;
    border-top: 1px solid var(--rd-border-hairline);
    color: var(--rd-muted);
    font: 400 11px/1.55 'Inter', system-ui, sans-serif;
    background: var(--rd-surface-tint);
}


/* ---------- Quick actions panel ---------- */

.registration-detail-page .quick-actions-list {
    display: grid;
}

.registration-detail-page .quick-action-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 20px;
    border: 0;
    border-bottom: 1px solid var(--rd-border-hairline);
    border-radius: 0;
    box-shadow: none;
    color: var(--rd-text);
    text-decoration: none;
    background: transparent;
    cursor: pointer;
    font-family: inherit;
    font-size: inherit;
    text-align: left;
    width: 100%;
    appearance: none;
    -webkit-appearance: none;
    transition: background-color 220ms var(--rd-ease-out);
}

.registration-detail-page .quick-action-link:last-child {
    border-bottom: 0;
}

.registration-detail-page .quick-action-link:last-child {
    border-bottom: 0;
}

.registration-detail-page .quick-action-link:hover {
    background: var(--rd-surface-tint);
    border-bottom-color: var(--rd-border-hairline);
    text-decoration: none;
}

.registration-detail-page .quick-action-link:focus-visible {
    outline: 2px solid var(--rd-blue);
    outline-offset: -2px;
}

.registration-detail-page .quick-action-icon {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 9px;
    background: var(--rd-blue-soft);
    color: var(--rd-blue);
    font-size: 16px;
    transition: transform 220ms var(--rd-ease-out);
}

.registration-detail-page .quick-action-link:hover .quick-action-icon {
    transform: scale(1.08);
}

.registration-detail-page .quick-action-text {
    flex: 1;
    min-width: 0;
}

.registration-detail-page .quick-action-text strong {
    display: block;
    color: var(--rd-heading);
    font: 600 12px/1.35 'Inter', system-ui, sans-serif;
}

.registration-detail-page .quick-action-text small {
    display: block;
    margin-top: 2px;
    color: var(--rd-muted);
    font: 500 10.5px/1.35 'Manrope', 'Inter', sans-serif;
}

.registration-detail-page .quick-action-link > i:last-child {
    color: var(--rd-faint);
    font-size: 16px;
    transition: transform 220ms var(--rd-ease-out), color 220ms var(--rd-ease-out);
}

.registration-detail-page .quick-action-link:hover > i:last-child {
    color: var(--rd-blue);
    transform: translateX(3px);
}


/* ---------- Empty ---------- */

.registration-detail-page .registration-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 36px 22px;
    color: var(--rd-muted);
    font: 500 12.5px/1.6 'Inter', system-ui, sans-serif;
    text-align: center;
}


/* ---------- Responsive ---------- */

@media (max-width: 1150px) {
    .registration-detail-page .registration-summary-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .registration-detail-page .registration-detail-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 900px) {
    .registration-detail-page .registration-detail-heading {
        flex-direction: column;
        gap: 14px;
    }

    .registration-detail-page .registration-detail-heading h1 {
        font-size: 22px;
    }

    .registration-detail-page .registration-overview-card {
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }

    .registration-detail-page .registration-overview-status {
        align-items: flex-start;
    }

    .registration-detail-page .registration-summary-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .registration-detail-page .registration-panel-heading {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 800px) {
    .registration-detail-page {
        padding: 18px 0 40px;
    }

    .registration-detail-page .registration-overview-card {
        padding: 18px;
    }

    .registration-detail-page .registration-overview-main {
        flex-direction: column;
        align-items: flex-start;
    }

    .registration-detail-page .registration-info-grid {
        grid-template-columns: 1fr;
    }

    .registration-detail-page .registration-info-item {
        border-right: 0;
        padding: 12px 18px;
    }

    .registration-detail-page .registration-info-item:nth-last-child(-n+2) {
        border-bottom: 1px solid var(--rd-border-hairline);
    }

    .registration-detail-page .registration-info-item:last-child {
        border-bottom: 0;
    }

    .registration-detail-page .participant-info-grid .registration-info-item:first-child,
    .registration-detail-page .participant-info-grid .registration-info-item:nth-child(2n+1) {
        padding-left: 18px;
    }

    .registration-detail-page .participant-info-grid .registration-info-item:nth-child(2n) {
        padding-right: 18px;
    }

    .registration-detail-page .training-detail-banner {
        flex-direction: column;
        gap: 12px;
        padding: 16px 18px;
    }

    .registration-detail-page .participant-card {
        padding: 18px 18px 16px;
    }

    .registration-detail-page .participant-card-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .registration-detail-page .invoice-information > div {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }

    .registration-detail-page .invoice-information strong {
        text-align: left;
    }
}

@media (prefers-reduced-motion: reduce) {
    .registration-detail-page *,
    .registration-detail-page *::before,
    .registration-detail-page *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="registration-detail-page">

    <!-- Page heading -->
    <div class="registration-detail-heading">

        <div>
            <div class="registration-breadcrumb">
                <a href="<?= e(BASE_URL) ?>/admin/registrations/">
                    Registrations
                </a>
                <span>/</span>
                <span>Details</span>
            </div>

            <h1>Registration Details</h1>

            <p>
                View registration, training, participant and invoice information.
            </p>
        </div>

        <a
            href="<?= e(BASE_URL) ?>/admin/registrations/"
            class="registration-back-btn"
        >
            <i class="bx bx-left-arrow-alt" aria-hidden="true"></i>
            Back to Registrations
        </a>

    </div>


    <!-- Registration overview -->
    <section class="registration-overview-card">

        <div class="registration-overview-main">

            <div class="registration-icon" aria-hidden="true">
                <i class="bx bx-badge-check"></i>
            </div>

            <div>
                <span class="registration-overline">
                    Registration Code
                </span>

                <h2>
                    <?= $showValue($registration['registration_code'] ?? null) ?>
                </h2>

                <p>
                    <?= e($formatLabel($registrationType)) ?> Registration
                </p>
            </div>

        </div>

        <div class="registration-overview-status">
            <span class="registration-overline">Registration Status</span>
            <?php $showStatus($registrationStatus); ?>
        </div>

    </section>


    <!-- Summary cards -->
    <div class="registration-summary-grid">

        <div class="registration-summary-card">
            <span class="summary-icon blue" aria-hidden="true">
                <i class="bx bx-category"></i>
            </span>

            <div>
                <span>Registration Type</span>
                <strong><?= e($formatLabel($registrationType)) ?></strong>
            </div>
        </div>

        <div class="registration-summary-card">
            <span class="summary-icon purple" aria-hidden="true">
                <i class="bx bx-group"></i>
            </span>

            <div>
                <span>Participants</span>
                <strong><?= number_format($participantCount) ?></strong>
            </div>
        </div>

        <div class="registration-summary-card">
            <span class="summary-icon green" aria-hidden="true">
                <i class="bx bx-receipt"></i>
            </span>

            <div>
                <span>Invoice Status</span>
                <strong><?= e($formatLabel($invoiceStatus)) ?></strong>
            </div>
        </div>

    </div>


    <!-- Main content -->
    <div class="registration-detail-grid">

        <div class="registration-detail-main">

            <!-- Registration information -->
            <section class="registration-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Registration Information</h2>
                        <p>Basic registration details</p>
                    </div>

                    <span class="panel-icon">01</span>
                </div>

                <div class="registration-info-grid">

                    <div class="registration-info-item">
                        <span>Registration Code</span>
                        <strong>
                            <?= $showValue($registration['registration_code'] ?? null) ?>
                        </strong>
                    </div>

                    <div class="registration-info-item">
                        <span>Registration Type</span>
                        <strong><?= e($formatLabel($registrationType)) ?></strong>
                    </div>

                    <div class="registration-info-item">
                        <span>Group Name</span>
                        <strong>
                            <?= $showValue($registration['group_name'] ?? null) ?>
                        </strong>
                    </div>

                    <div class="registration-info-item">
                        <span>Group Size</span>
                        <strong>
                            <?= number_format((int) ($registration['group_size'] ?? 1)) ?>
                        </strong>
                    </div>

                    <div class="registration-info-item">
                        <span>Registered At</span>
                        <strong>
                            <?= e($formatDate($registration['registered_at'] ?? null, true)) ?>
                        </strong>
                    </div>

                    <div class="registration-info-item">
                        <span>Last Updated</span>
                        <strong>
                            <?= e($formatDate($registration['updated_at'] ?? null, true)) ?>
                        </strong>
                    </div>

                </div>

            </section>


            <!-- Training information -->
            <section class="registration-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Training Programme</h2>
                        <p>Programme associated with this registration</p>
                    </div>

                    <span class="panel-icon">02</span>
                </div>

                <?php if ($training): ?>

                    <div class="training-detail-banner">

                        <div>
                            <span class="registration-overline">
                                Training Programme
                            </span>

                            <h3>
                                <?= $showValue($training['title'] ?? null) ?>
                            </h3>

                            <p>
                                <?= $showValue($training['venue'] ?? null) ?>
                            </p>
                        </div>

                        <?php if (!empty($training['status'])): ?>
                            <?php $showStatus($training['status']); ?>
                        <?php endif; ?>

                    </div>

                    <div class="registration-info-grid">

                        <div class="registration-info-item">
                            <span>Start Date</span>
                            <strong>
                                <?= e($formatDate($training['start_date'] ?? null)) ?>
                            </strong>
                        </div>

                        <div class="registration-info-item">
                            <span>End Date</span>
                            <strong>
                                <?= e($formatDate($training['end_date'] ?? null)) ?>
                            </strong>
                        </div>

                        <div class="registration-info-item">
                            <span>Venue</span>
                            <strong>
                                <?= $showValue($training['venue'] ?? null) ?>
                            </strong>
                        </div>

                        <div class="registration-info-item">
                            <span>Training Fee</span>
                            <strong class="registration-money">
                                <?= e($money(
                                    $training['fee'] ?? null,
                                    $training['currency'] ?? 'TZS'
                                )) ?>
                            </strong>
                        </div>

                    </div>

                    <?php if (!empty($training['description'])): ?>
                        <div class="training-description">
                            <span>Programme Description</span>
                            <p><?= nl2br($showValue($training['description'])) ?></p>
                        </div>
                    <?php endif; ?>

                <?php else: ?>

                    <div class="registration-empty">
                        Training information is not available.
                    </div>

                <?php endif; ?>

            </section>


            <!-- Participants -->
            <section class="registration-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Registered Participants</h2>
                        <p>Participant profiles and invitation details</p>
                    </div>

                    <span class="participant-count">
                        <?= number_format($participantCount) ?>
                        <?= $participantCount === 1 ? 'Participant' : 'Participants' ?>
                    </span>
                </div>

                <?php if (empty($participants)): ?>

                    <div class="registration-empty">
                        No participants found for this registration.
                    </div>

                <?php else: ?>

                    <div class="participant-list">

                        <?php foreach ($participants as $index => $item): ?>

                            <?php
                            $participant = $item['participant'] ?? [];
                            $registrationData = $item['registration_data'] ?? [];

                            $participantName = $participant['full_name'] ?? 'Participant';
                            $initial = strtoupper(substr(trim($participantName), 0, 1));
                            ?>

                            <article class="participant-card">

                                <div class="participant-card-heading">

                                    <div class="participant-identity">

                                        <div class="participant-avatar" aria-hidden="true">
                                            <?= e($initial ?: 'P') ?>
                                        </div>

                                        <div>
                                            <span class="participant-number">
                                                PARTICIPANT <?= number_format($index + 1) ?>
                                            </span>

                                            <h3><?= $showValue($participantName) ?></h3>

                                            <?php if (!empty($registrationData['is_primary'])): ?>
                                                <span class="primary-participant">
                                                    Primary Participant
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                    </div>

                                    <?php if (!empty($registrationData['invitation_status'])): ?>
                                        <?php $showStatus($registrationData['invitation_status']); ?>
                                    <?php endif; ?>

                                </div>


                                <div class="participant-section-label">
                                    Personal Information
                                </div>

                                <div class="registration-info-grid participant-info-grid">

                                    <div class="registration-info-item">
                                        <span>Full Name</span>
                                        <strong>
                                            <?= $showValue($participant['full_name'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Email Address</span>
                                        <strong>
                                            <?= $showValue($participant['email'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Phone Number</span>
                                        <strong>
                                            <?= $showValue($participant['phone'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Region</span>
                                        <strong>
                                            <?= $showValue($participant['region'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Organization</span>
                                        <strong>
                                            <?= $showValue($participant['organization'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Job Title</span>
                                        <strong>
                                            <?= $showValue($participant['job_title'] ?? null) ?>
                                        </strong>
                                    </div>

                                </div>


                                <div class="participant-section-label">
                                    Invitation Letter Details
                                </div>

                                <div class="registration-info-grid participant-info-grid">

                                    <div class="registration-info-item">
                                        <span>Letter Type</span>
                                        <strong>
                                            <?= $showValue($registrationData['letter_type'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Recipient Name</span>
                                        <strong>
                                            <?= $showValue($registrationData['recipient_name'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Recipient Institution</span>
                                        <strong>
                                            <?= $showValue($registrationData['recipient_institution'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Recipient P.O. Box</span>
                                        <strong>
                                            <?= $showValue($registrationData['recipient_po_box'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Recipient Region</span>
                                        <strong>
                                            <?= $showValue($registrationData['recipient_region'] ?? null) ?>
                                        </strong>
                                    </div>

                                    <div class="registration-info-item">
                                        <span>Heard About Us</span>
                                        <strong>
                                            <?= $showValue($registrationData['heard_from'] ?? null) ?>
                                        </strong>
                                    </div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

        </div>


        <!-- Right sidebar -->
        <aside class="registration-detail-sidebar">

            <!-- Invoice -->
            <section class="registration-panel invoice-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Invoice Information</h2>
                        <p>Payment summary</p>
                    </div>
                </div>

                <?php if ($invoice): ?>

                    <div class="invoice-amount-box">

                        <span>Amount Due</span>

                        <strong>
                            <?= e($money(
                                $invoice['amount'] ?? null,
                                $invoice['currency'] ?? 'TZS'
                            )) ?>
                        </strong>

                        <?php $showStatus($invoiceStatus); ?>

                    </div>

                    <div class="invoice-information">

                        <div>
                            <span>Invoice Number</span>
                            <strong>
                                <?= $showValue($invoice['invoice_number'] ?? null) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Payment Reference</span>
                            <strong>
                                <?= $showValue($invoice['payment_reference'] ?? null) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Currency</span>
                            <strong>
                                <?= $showValue($invoice['currency'] ?? 'TZS') ?>
                            </strong>
                        </div>

                        <div>
                            <span>Issued At</span>
                            <strong>
                                <?= e($formatDate($invoice['issued_at'] ?? null, true)) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Due Date</span>
                            <strong>
                                <?= e($formatDate($invoice['due_date'] ?? null, true)) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Paid At</span>
                            <strong>
                                <?= e($formatDate($invoice['paid_at'] ?? null, true)) ?>
                            </strong>
                        </div>

                    </div>

                <?php else: ?>

                    <div class="registration-empty">
                        No invoice has been generated for this registration.
                    </div>

                <?php endif; ?>

            </section>


            <!-- Registration status -->
            <section class="registration-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Registration Status</h2>
                        <p>Current workflow stage</p>
                    </div>
                </div>

                <div class="registration-status-summary">

                    <div class="status-summary-row">
                        <span>Registration</span>
                        <?php $showStatus($registrationStatus); ?>
                    </div>

                    <div class="status-summary-row">
                        <span>Invoice</span>
                        <?php $showStatus($invoiceStatus); ?>
                    </div>

                    <div class="status-summary-row">
                        <span>Participants</span>
                        <strong><?= number_format($participantCount) ?></strong>
                    </div>

                </div>

                <p class="registration-status-note">
                    Payment verification and invitation processing are managed
                    through their respective administrative modules.
                </p>

            </section>


            <!-- Quick actions -->
            <section class="registration-panel">

                <div class="registration-panel-heading">
                    <div>
                        <h2>Quick Actions</h2>
                        <p>Navigate and manage</p>
                    </div>
                </div>

                <div class="quick-actions-list">

                    <a
                        href="<?= e(BASE_URL) ?>/admin/registrations/"
                        class="quick-action-link"
                    >
                        <span class="quick-action-icon" aria-hidden="true">
                            <i class="bx bx-list-ul"></i>
                        </span>
                        <span class="quick-action-text">
                            <strong>All Registrations</strong>
                            <small>Back to list view</small>
                        </span>
                        <i class="bx bx-chevron-right" aria-hidden="true"></i>
                    </a>

                    <?php if ($invoice): ?>
                    <a
                        href="<?= e(BASE_URL) ?>/admin/payments/index.php"
                        class="quick-action-link"
                    >
                        <span class="quick-action-icon" aria-hidden="true">
                            <i class="bx bx-receipt"></i>
                        </span>
                        <span class="quick-action-text">
                            <strong>Payment Management</strong>
                            <small>View invoices &amp; payments</small>
                        </span>
                        <i class="bx bx-chevron-right" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>

                    <button
                        type="button"
                        class="quick-action-link"
                        onclick="window.print()"
                    >
                        <span class="quick-action-icon" aria-hidden="true">
                            <i class="bx bx-printer"></i>
                        </span>
                        <span class="quick-action-text">
                            <strong>Print Details</strong>
                            <small>Print registration summary</small>
                        </span>
                        <i class="bx bx-chevron-right" aria-hidden="true"></i>
                    </button>

                </div>

            </section>

        </aside>

    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>