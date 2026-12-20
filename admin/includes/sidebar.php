<?php
// Works from any admin subfolder: /prime-diplomats/admin/payments/x.php -> /prime-diplomats/admin
$navScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$navPos    = strrpos($navScript, '/admin/');
$navBase   = $navPos === false ? '/admin' : substr($navScript, 0, $navPos) . '/admin';
$navPath   = $navPos === false ? '' : substr($navScript, $navPos + strlen('/admin/'));

// Reports has no single permission: show it when either report is allowed.
$navCanReports = Permission::check('reports.financial') || Permission::check('reports.registrations');

/* Section: Account */
$navAccountItems = [
    ['Dashboard', 'index.php', Permission::check('dashboard.view'), '',
        '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>'],
];

/* Section: Operations */
$navOperationsItems = [
    ['Registrations', 'registrations/index.php', Permission::check('registrations.view'), 'registrations/',
        '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.4c2.1.8 3.5 2.8 3.5 5.6"/>'],
    ['Payments', 'payments/index.php', Permission::check('payments.view'), 'payments/',
        '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>'],
    ['Trainings', 'trainings/index.php', Permission::check('trainings.view'), 'trainings/',
        '<path d="M3 4h18v12H3zM12 16v4M8 20h8M8 12l3-3 2 2 3-3"/>'],
    ['Reports', 'reports/index.php', $navCanReports, 'reports/',
        '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9.5 17v-3M12.5 17v-6M15.5 17v-4"/>'],
];

/* Section: System */
$navSystemItems = [
    ['Settings', 'settings/index.php', Permission::check('dashboard.view'), 'settings/',
        '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'],
];

// Official logo: the first suitable file in assets/images whose name contains "logo".
$navLogo = null;
$navLogoDir = dirname(__DIR__, 2) . '/assets/images';
$navLogoFiles = glob($navLogoDir . '/*logo*.{svg,png,webp,jpg,jpeg}', GLOB_BRACE) ?: [];
foreach ($navLogoFiles as $navFile) {
    if (!preg_match('/white|light|footer|favicon/i', basename($navFile))) {
        $navLogo = $navFile;
        break;
    }
}
if ($navLogo === null && $navLogoFiles) {
    $navLogo = $navLogoFiles[0];
}
$navLogoUrl = $navLogo ? BASE_URL . '/assets/images/' . rawurlencode(basename($navLogo)) : null;

/* Count how many sections have visible items (to hide empty labels) */
$hasAccountItems = false;
foreach ($navAccountItems as [$l, $r, $allowed]) {
    if ($allowed) { $hasAccountItems = true; break; }
}

$hasOperationsItems = false;
foreach ($navOperationsItems as [$l, $r, $allowed]) {
    if ($allowed) { $hasOperationsItems = true; break; }
}

$hasSystemItems = false;
foreach ($navSystemItems as [$l, $r, $allowed]) {
    if ($allowed) { $hasSystemItems = true; break; }
}
?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — ADMIN SIDEBAR
   Top-level premium light interface — 3D layered depth, floating panel
   ========================================================================== */

.admin-sidebar {
    --sb-surface:         #FFFFFF;
    --sb-surface-tint:    #F5F9FF;
    --sb-bg:              #F4F7FC;
    --sb-bg-deep:         #EDF3FB;
    --sb-border:          #E3EAF4;
    --sb-border-strong:   #C9DBF3;
    --sb-border-hairline: #EEF2F8;

    --sb-heading:         #142B52;
    --sb-text:            #44546B;
    --sb-muted:           #7C8CA4;
    --sb-faint:           #A0AEC0;

    --sb-blue:            #1769C2;
    --sb-blue-light:      #4A9BF0;
    --sb-blue-deep:       #123B73;
    --sb-blue-deeper:     #0F5AA8;
    --sb-blue-soft:       #EAF2FF;
    --sb-blue-glow:       rgba(23, 105, 194, 0.08);
    --sb-blue-glow-strong:rgba(23, 105, 194, 0.18);

    --sb-red:             #E94B61;
    --sb-red-soft:        #FFF0F2;
    --sb-red-deep:        #C62F46;

    --sb-ease:            cubic-bezier(.2, .7, .2, 1);
    --sb-ease-out:        cubic-bezier(.22, 1, .36, 1);

    position: fixed;
    inset: 0 auto 0 0;
    z-index: 30;
    width: var(--sidebar-width, 236px);
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 0 12px 18px;

    /* 3D layered background: top-white → bottom-blue-soft */
    background:
        radial-gradient(120% 80% at 100% 0%, rgba(255, 255, 255, 0.9) 0%, transparent 50%),
        radial-gradient(100% 60% at 0% 100%, rgba(23, 105, 194, 0.06) 0%, transparent 55%),
        linear-gradient(180deg, #FFFFFF 0%, #F1F5FB 60%, #E6EEF9 100%);

    /* 3D floating panel: 4-layer shadow upande wa kulia */
    border-right: 1px solid rgba(20, 43, 82, 0.06);
    box-shadow:
        1px 0 0 rgba(255, 255, 255, 0.8),
        4px 0 12px rgba(20, 43, 82, 0.04),
        10px 0 28px rgba(20, 43, 82, 0.06),
        18px 0 48px rgba(20, 43, 82, 0.04);

    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
    transition:
        transform .25s var(--sb-ease-out),
        visibility .25s,
        width .24s cubic-bezier(.22, 1, .36, 1),
        padding .24s cubic-bezier(.22, 1, .36, 1);
    will-change: transform;
}

/* Subtle top highlight — "glass" feel */
.admin-sidebar::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 1px;
    background: linear-gradient(
        90deg,
        transparent 0%,
        rgba(255, 255, 255, 0.9) 50%,
        transparent 100%
    );
    pointer-events: none;
    z-index: 2;
}

/* Right edge — double-layer hairline + soft shadow */
.admin-sidebar::after {
    content: "";
    position: absolute;
    top: 0;
    right: 0;
    width: 1px;
    height: 100%;
    background: linear-gradient(
        180deg,
        rgba(255, 255, 255, 0) 0%,
        rgba(23, 105, 194, .25) 25%,
        rgba(23, 105, 194, .12) 75%,
        rgba(255, 255, 255, 0) 100%
    );
    pointer-events: none;
    z-index: 3;
    box-shadow:
        0 0 0 1px rgba(255, 255, 255, 0.5),
        0 0 8px rgba(20, 43, 82, 0.04);
}

.admin-sidebar *,
.admin-sidebar *::before,
.admin-sidebar *::after {
    box-sizing: border-box;
}

.admin-sidebar i {
    font-size: inherit;
    line-height: 1;
}

.admin-sidebar::-webkit-scrollbar {
    width: 6px;
}

.admin-sidebar::-webkit-scrollbar-track {
    background: transparent;
}

.admin-sidebar::-webkit-scrollbar-thumb {
    background: rgba(20, 43, 82, .08);
    border-radius: 4px;
}

.admin-sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(20, 43, 82, .16);
}


/* ---------- Brand ---------- */

.admin-sidebar .brand {
    position: relative;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 16px 6px 20px;
    margin-bottom: 4px;
    text-decoration: none;
    color: inherit;
    flex-shrink: 0;
}

.admin-sidebar .brand::after {
    content: "";
    position: absolute;
    left: 4px;
    right: 4px;
    bottom: 0;
    height: 1px;
    background: linear-gradient(
        90deg,
        transparent 0%,
        var(--sb-border-strong) 15%,
        var(--sb-border-strong) 85%,
        transparent 100%
    );
}

.admin-sidebar .brand:hover {
    text-decoration: none;
}

.admin-sidebar .brand-logo {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    object-fit: contain;
    border-radius: 11px;
    box-shadow:
        0 1px 2px rgba(20, 43, 82, .08),
        0 4px 10px rgba(20, 43, 82, .06);
    transition:
        transform 320ms var(--sb-ease-out),
        box-shadow 320ms var(--sb-ease-out);
}

.admin-sidebar .brand:hover .brand-logo {
    transform: scale(1.06) rotate(-2deg);
    box-shadow:
        0 2px 6px rgba(23, 105, 194, .18),
        0 8px 22px rgba(23, 105, 194, .22);
}

.admin-sidebar .brand-mark {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: linear-gradient(135deg, #2A74E0 0%, #1769C2 60%, #123B73 100%);
    color: #FFFFFF;
    font: 800 15px/1 'Inter', system-ui, sans-serif;
    letter-spacing: 0.2px;
    box-shadow:
        0 4px 12px rgba(23, 105, 194, .24),
        inset 0 1px 0 rgba(255, 255, 255, .2);
    transition:
        transform 320ms var(--sb-ease-out),
        box-shadow 320ms var(--sb-ease-out);
}

.admin-sidebar .brand:hover .brand-mark {
    transform: scale(1.06) rotate(-2deg);
    box-shadow:
        0 8px 22px rgba(23, 105, 194, .32),
        inset 0 1px 0 rgba(255, 255, 255, .2);
}

.admin-sidebar .brand-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.admin-sidebar .brand-name {
    color: var(--sb-heading);
    font: 800 13px/1.15 'Inter', system-ui, sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.admin-sidebar .brand-tagline {
    margin-top: 4px;
    max-width: 128px;
    color: var(--sb-muted);
    font: 600 7.5px/1.35 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}


/* ---------- Nav ---------- */

.admin-sidebar nav {
    flex: 1;
    min-height: 0;
}

.admin-sidebar .nav-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 3px;
}

/* Section label — small uppercase divider */
.admin-sidebar .nav-section-label {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 14px 14px 6px;
    margin: 0;
    color: var(--sb-faint);
    font: 700 9px/1.2 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.9px;
    text-transform: uppercase;
    white-space: nowrap;
}

.admin-sidebar .nav-section-label::after {
    content: "";
    flex: 1;
    height: 1px;
    background: linear-gradient(
        90deg,
        var(--sb-border) 0%,
        transparent 100%
    );
}

.admin-sidebar .nav-section-label:first-child {
    padding-top: 4px;
}

.admin-sidebar .nav-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 40px;
    padding: 0 12px 0 12px;
    border-radius: 10px;
    color: var(--sb-heading);
    font: 600 12.5px/1.4 'Inter', system-ui, sans-serif;
    text-decoration: none;
    isolation: isolate;
    overflow: hidden;
    transition:
        background-color 240ms var(--sb-ease-out),
        color 240ms var(--sb-ease-out),
        transform 240ms var(--sb-ease-out),
        box-shadow 240ms var(--sb-ease-out);
}

.admin-sidebar .nav-link:hover {
    background: var(--sb-blue-soft);
    color: var(--sb-blue-deep);
    text-decoration: none;
    transform: translateX(2px);
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.8) inset,
        0 2px 6px rgba(23, 105, 194, .06);
}

/* ---------- ACTIVE LINK — 3D raised + layered glow + accent bar ---------- */

.admin-sidebar .nav-link.is-active {
    background: linear-gradient(
        90deg,
        #E4EFFF 0%,
        #EDF4FF 40%,
        rgba(237, 244, 255, 0.4) 100%
    );
    color: var(--sb-blue-deep);
    font-weight: 700;
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.9) inset,
        0 1px 2px rgba(23, 105, 194, .08),
        0 4px 12px rgba(23, 105, 194, .12),
        0 8px 24px rgba(23, 105, 194, .08),
        0 12px 32px rgba(23, 105, 194, .05);
    transform: translateY(-1px);
}

/* Left accent bar — flush with sidebar edge, layered glow, animated */
.admin-sidebar .nav-link.is-active::before {
    content: "";
    position: absolute;
    left: -12px;
    top: 50%;
    width: 4px;
    height: 62%;
    border-radius: 0 4px 4px 0;
    background: linear-gradient(
        180deg,
        #5BA9F5 0%,
        #2579D0 50%,
        #0F5AA8 100%
    );
    box-shadow:
        0 0 8px rgba(23, 105, 194, .65),
        0 0 16px rgba(23, 105, 194, .4),
        0 0 28px rgba(23, 105, 194, .25),
        0 0 44px rgba(23, 105, 194, .15);
    transform: translateY(-50%) scaleY(0);
    transform-origin: center;
    animation: navIndicatorIn 380ms var(--sb-ease-out) both;
}

@keyframes navIndicatorIn {
    from {
        transform: translateY(-50%) scaleY(0);
        opacity: 0;
    }
    to {
        transform: translateY(-50%) scaleY(1);
        opacity: 1;
    }
}

/* Radial halo — soft blue glow from the left edge */
.admin-sidebar .nav-link.is-active::after {
    content: "";
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: radial-gradient(
        140% 100% at 0% 50%,
        rgba(23, 105, 194, .16) 0%,
        rgba(23, 105, 194, .05) 40%,
        transparent 70%
    );
    pointer-events: none;
    z-index: -1;
}

/* Icon container — 3D raised icon on active */
.admin-sidebar .nav-link.is-active .nav-icon-container {
    background: linear-gradient(180deg, #FFFFFF 0%, #F0F6FF 100%);
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.95) inset,
        0 2px 4px rgba(23, 105, 194, .12),
        0 6px 16px rgba(23, 105, 194, .18),
        0 10px 24px rgba(23, 105, 194, .1);
    transform: scale(1.06);
    border: 1px solid rgba(23, 105, 194, 0.12);
}

.admin-sidebar .nav-link.is-active .nav-icon {
    color: var(--sb-blue);
    transform: scale(1.08);
    filter: drop-shadow(0 1px 3px rgba(23, 105, 194, .35));
}

/* Label — compact letter-spacing */
.admin-sidebar .nav-link.is-active .nav-label {
    letter-spacing: -0.1px;
}


/* ---------- Nav icons (container + icon) ---------- */

.admin-sidebar .nav-icon-container {
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    display: grid;
    place-items: center;
    border-radius: 8px;
    background: rgba(23, 105, 194, 0.06);
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.9) inset,
        0 0 0 1px rgba(23, 105, 194, 0.04) inset;
    transition:
        background-color 240ms var(--sb-ease-out),
        box-shadow 240ms var(--sb-ease-out),
        transform 240ms var(--sb-ease-out);
}

.admin-sidebar .nav-link:hover .nav-icon-container {
    background: rgba(23, 105, 194, 0.12);
    transform: scale(1.04);
}

.admin-sidebar .nav-icon {
    width: 17px;
    height: 17px;
    flex: 0 0 17px;
    color: var(--sb-muted);
    stroke-width: 1.9;
    stroke-linecap: round;
    stroke-linejoin: round;
    fill: none;
    stroke: currentColor;
    transition:
        color 240ms var(--sb-ease-out),
        transform 240ms var(--sb-ease-out),
        filter 240ms var(--sb-ease-out);
}

.admin-sidebar .nav-link:hover .nav-icon {
    color: var(--sb-blue);
}

.admin-sidebar .nav-label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}


/* ---------- Sidebar footer ---------- */

.admin-sidebar .sidebar-foot {
    margin-top: 18px;
    padding-top: 14px;
    display: grid;
    gap: 8px;
    flex-shrink: 0;
    position: relative;
}

.admin-sidebar .sidebar-foot::before {
    content: "";
    position: absolute;
    left: 50%;
    top: 0;
    width: 60%;
    height: 1px;
    transform: translateX(-50%);
    background: linear-gradient(
        90deg,
        transparent 0%,
        var(--sb-border-strong) 30%,
        var(--sb-border-strong) 70%,
        transparent 100%
    );
}

.admin-sidebar .sidebar-foot::after {
    content: "";
    position: absolute;
    left: 50%;
    top: -2px;
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: var(--sb-border-strong);
    transform: translateX(-50%);
    box-shadow: 0 0 0 3px var(--sb-bg);
}

.admin-sidebar .help-box {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border: 1px solid var(--sb-border);
    border-radius: 10px;
    background:
        radial-gradient(120% 90% at 100% 0%, var(--sb-blue-glow) 0%, transparent 55%),
        linear-gradient(135deg, #FFFFFF 0%, #F7FAFF 100%);
    box-shadow:
        0 1px 2px rgba(20, 43, 82, .04),
        inset 0 1px 0 rgba(255, 255, 255, .6);
    cursor: help;
    transition:
        border-color 240ms var(--sb-ease-out),
        box-shadow 240ms var(--sb-ease-out),
        transform 240ms var(--sb-ease-out);
}

.admin-sidebar .help-box:hover {
    border-color: var(--sb-border-strong);
    box-shadow:
        0 4px 14px rgba(20, 43, 82, .08),
        inset 0 1px 0 rgba(255, 255, 255, .6);
    transform: translateY(-1px);
}

.admin-sidebar .help-box:hover svg {
    animation: helpBounce 600ms var(--sb-ease-out);
}

@keyframes helpBounce {
    0%, 100% { transform: translateY(0); }
    30%      { transform: translateY(-3px); }
    60%      { transform: translateY(1px); }
}

.admin-sidebar .help-box svg {
    width: 20px;
    height: 20px;
    flex: 0 0 20px;
    color: var(--sb-blue);
    stroke-width: 1.9;
    stroke-linecap: round;
    stroke-linejoin: round;
    fill: none;
    stroke: currentColor;
    transition: transform 240ms var(--sb-ease-out);
}

.admin-sidebar .help-box p {
    margin: 0;
    color: var(--sb-muted);
    font: 500 10px/1.4 'Inter', system-ui, sans-serif;
    min-width: 0;
}

.admin-sidebar .help-box strong {
    display: block;
    color: var(--sb-heading);
    font: 700 11px/1.3 'Inter', system-ui, sans-serif;
    margin-bottom: 2px;
}

.admin-sidebar .sidebar-foot > .nav-link {
    min-height: 36px;
    padding-left: 6px;
    color: var(--sb-text);
    gap: 9px;
}

.admin-sidebar .sidebar-foot > .nav-link .nav-icon-container {
    width: 28px;
    height: 28px;
    flex: 0 0 28px;
    background: transparent;
    box-shadow: none;
}

.admin-sidebar .sidebar-foot > .nav-link:hover {
    background: var(--sb-red-soft);
    color: var(--sb-red-deep);
}

.admin-sidebar .sidebar-foot > .nav-link:hover .nav-icon-container {
    background: rgba(233, 75, 97, 0.14);
}

.admin-sidebar .sidebar-foot > .nav-link:hover .nav-icon {
    color: var(--sb-red);
    transform: scale(1.08);
}


/* ---------- Collapsed state (desktop) ---------- */

.sidebar-collapsed .admin-sidebar {
    transform: translateX(-100%);
    visibility: hidden;
}


/* ---------- Tooltips (collapsed mode) — arrow ya kushoto ---------- */

.admin-sidebar [data-tooltip] {
    position: relative;
}

.admin-sidebar [data-tooltip]:hover::after,
.admin-sidebar [data-tooltip]:focus-visible::after {
    content: attr(data-tooltip);
    position: absolute;
    left: calc(100% + 12px);
    top: 50%;
    transform: translateY(-50%) translateX(-4px);
    padding: 7px 11px;
    border-radius: 8px;
    background: #142B52;
    color: #FFFFFF;
    font: 600 11px/1.35 'Inter', system-ui, sans-serif;
    white-space: nowrap;
    box-shadow:
        0 4px 12px rgba(20, 43, 82, .2),
        0 8px 24px rgba(20, 43, 82, .18);
    pointer-events: none;
    z-index: 60;
    opacity: 0;
    transition: opacity 180ms var(--sb-ease-out), transform 180ms var(--sb-ease-out);
}

.admin-sidebar [data-tooltip]:hover::after,
.admin-sidebar [data-tooltip]:focus-visible::after {
    opacity: 1;
    transform: translateY(-50%) translateX(0);
}

/* Arrow ya kushoto ya tooltip */
.admin-sidebar [data-tooltip]:hover::before,
.admin-sidebar [data-tooltip]:focus-visible::before {
    content: "";
    position: absolute;
    left: calc(100% + 8px);
    top: 50%;
    transform: translateY(-50%) translateX(-4px);
    width: 8px;
    height: 8px;
    background: #142B52;
    clip-path: polygon(100% 0, 0 50%, 100% 100%);
    pointer-events: none;
    z-index: 61;
    opacity: 0;
    transition: opacity 180ms var(--sb-ease-out), transform 180ms var(--sb-ease-out);
}

.admin-sidebar [data-tooltip]:hover::before,
.admin-sidebar [data-tooltip]:focus-visible::before {
    opacity: 1;
    transform: translateY(-50%) translateX(0);
}


/* ---------- Backdrop (mobile) ---------- */

.sidebar-backdrop {
    display: none;
}


/* ---------- Dark theme ---------- */

body.pd-theme-dark .admin-sidebar {
    background:
        radial-gradient(120% 80% at 100% 0%, rgba(23, 105, 194, .14) 0%, transparent 50%),
        radial-gradient(100% 60% at 0% 100%, rgba(23, 105, 194, .14) 0%, transparent 55%),
        linear-gradient(180deg, #17263B 0%, #132133 100%);
    border-right-color: #2A3B54;
    box-shadow:
        1px 0 0 rgba(255, 255, 255, 0.04),
        4px 0 12px rgba(0, 0, 0, 0.24),
        10px 0 28px rgba(0, 0, 0, 0.32),
        18px 0 48px rgba(0, 0, 0, 0.28);
}

body.pd-theme-dark .admin-sidebar::before {
    background: linear-gradient(
        90deg,
        transparent 0%,
        rgba(143, 194, 255, 0.18) 50%,
        transparent 100%
    );
}

body.pd-theme-dark .admin-sidebar::after {
    background: linear-gradient(
        180deg,
        transparent 0%,
        rgba(23, 105, 194, .3) 25%,
        rgba(23, 105, 194, .14) 75%,
        transparent 100%
    );
    box-shadow:
        0 0 0 1px rgba(143, 194, 255, 0.08),
        0 0 8px rgba(0, 0, 0, 0.2);
}

body.pd-theme-dark .admin-sidebar .brand::after {
    background: linear-gradient(90deg, transparent 0%, #2A3B54 20%, #2A3B54 80%, transparent 100%);
}

body.pd-theme-dark .admin-sidebar .brand-name {
    color: #E5EDF8;
}

body.pd-theme-dark .admin-sidebar .brand-tagline {
    color: #A8B7CA;
}

body.pd-theme-dark .admin-sidebar .brand-logo {
    box-shadow:
        0 1px 2px rgba(0, 0, 0, .3),
        0 4px 10px rgba(0, 0, 0, .25);
}

body.pd-theme-dark .admin-sidebar .nav-section-label {
    color: #7A8CA6;
}

body.pd-theme-dark .admin-sidebar .nav-section-label::after {
    background: linear-gradient(90deg, #2A3B54 0%, transparent 100%);
}

body.pd-theme-dark .admin-sidebar .nav-link {
    color: #C0CDE0;
}

body.pd-theme-dark .admin-sidebar .nav-icon-container {
    background: rgba(143, 194, 255, 0.08);
    box-shadow:
        0 1px 0 rgba(143, 194, 255, 0.06) inset,
        0 0 0 1px rgba(143, 194, 255, 0.04) inset;
}

body.pd-theme-dark .admin-sidebar .nav-link:hover {
    background: #203C5D;
    color: #8FC2FF;
    box-shadow:
        0 1px 0 rgba(143, 194, 255, 0.06) inset,
        0 2px 6px rgba(0, 0, 0, .24);
}

body.pd-theme-dark .admin-sidebar .nav-link:hover .nav-icon-container {
    background: rgba(143, 194, 255, 0.18);
}

body.pd-theme-dark .admin-sidebar .nav-link.is-active {
    background: linear-gradient(
        90deg,
        #203C5D 0%,
        rgba(32, 60, 93, 0.55) 100%
    );
    color: #8FC2FF;
    box-shadow:
        0 1px 0 rgba(143, 194, 255, 0.1) inset,
        0 1px 2px rgba(0, 0, 0, .2),
        0 4px 12px rgba(23, 105, 194, .2),
        0 8px 24px rgba(23, 105, 194, .14),
        0 12px 32px rgba(0, 0, 0, .18);
}

body.pd-theme-dark .admin-sidebar .nav-link.is-active::before {
    background: linear-gradient(
        180deg,
        #A8D4FF 0%,
        #4A9BF0 50%,
        #1769C2 100%
    );
    box-shadow:
        0 0 8px rgba(143, 194, 255, .7),
        0 0 16px rgba(143, 194, 255, .45),
        0 0 28px rgba(143, 194, 255, .28),
        0 0 44px rgba(143, 194, 255, .16);
}

body.pd-theme-dark .admin-sidebar .nav-link.is-active::after {
    background: radial-gradient(
        140% 100% at 0% 50%,
        rgba(143, 194, 255, .18) 0%,
        rgba(143, 194, 255, .06) 40%,
        transparent 70%
    );
}

body.pd-theme-dark .admin-sidebar .nav-link.is-active .nav-icon-container {
    background: linear-gradient(180deg, #0D2035 0%, #142B45 100%);
    box-shadow:
        0 1px 0 rgba(143, 194, 255, 0.1) inset,
        0 2px 4px rgba(0, 0, 0, .24),
        0 6px 16px rgba(143, 194, 255, .22),
        0 10px 24px rgba(0, 0, 0, .24);
    border-color: rgba(143, 194, 255, 0.18);
}

body.pd-theme-dark .admin-sidebar .nav-link.is-active .nav-icon {
    color: #8FC2FF;
    filter: drop-shadow(0 1px 3px rgba(143, 194, 255, .45));
}

body.pd-theme-dark .admin-sidebar .nav-icon {
    color: #7C8CA4;
}

body.pd-theme-dark .admin-sidebar .nav-link:hover .nav-icon {
    color: #8FC2FF;
}

body.pd-theme-dark .admin-sidebar .sidebar-foot::before {
    background: linear-gradient(90deg, transparent 0%, #2A3B54 30%, #2A3B54 70%, transparent 100%);
}

body.pd-theme-dark .admin-sidebar .sidebar-foot::after {
    background: #2A3B54;
    box-shadow: 0 0 0 3px #17263B;
}

body.pd-theme-dark .admin-sidebar .help-box {
    background:
        radial-gradient(120% 90% at 100% 0%, rgba(143, 194, 255, .08) 0%, transparent 55%),
        linear-gradient(135deg, #1B3450 0%, #1F3D5C 100%);
    border-color: #2A3B54;
    box-shadow:
        0 1px 2px rgba(0, 0, 0, .2),
        inset 0 1px 0 rgba(143, 194, 255, .06);
}

body.pd-theme-dark .admin-sidebar .help-box:hover {
    border-color: #3A5070;
}

body.pd-theme-dark .admin-sidebar .help-box strong {
    color: #E5EDF8;
}

body.pd-theme-dark .admin-sidebar .help-box p {
    color: #A8B7CA;
}

body.pd-theme-dark .admin-sidebar .help-box svg {
    color: #8FC2FF;
}

body.pd-theme-dark .admin-sidebar .sidebar-foot > .nav-link:hover {
    background: rgba(233, 75, 97, .15);
    color: #FF8A9A;
}

body.pd-theme-dark .admin-sidebar .sidebar-foot > .nav-link:hover .nav-icon-container {
    background: rgba(233, 75, 97, .2);
}

body.pd-theme-dark .admin-sidebar .sidebar-foot > .nav-link:hover .nav-icon {
    color: #FF8A9A;
}


/* ---------- Responsive ---------- */

@media (max-width: 900px) {
    .admin-sidebar {
        width: 244px;
        transform: translateX(-100%);
        visibility: hidden;
        box-shadow: none;
    }

    .sidebar-open .admin-sidebar {
        transform: none;
        visibility: visible;
        box-shadow:
            4px 0 12px rgba(20, 43, 82, .12),
            12px 0 32px rgba(20, 43, 82, .18),
            24px 0 56px rgba(20, 43, 82, .2);
    }

    .sidebar-open .sidebar-backdrop {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 25;
        background: rgba(20, 43, 82, .45);
        backdrop-filter: blur(2px);
        -webkit-backdrop-filter: blur(2px);
        animation: sbBackdropIn 220ms var(--sb-ease-out) both;
    }

    @keyframes sbBackdropIn {
        from { opacity: 0; }
        to   { opacity: 1; }
    }

    .admin-sidebar .nav-link {
        min-height: 44px;
    }

    .admin-sidebar .nav-link.is-active::before {
        left: -12px;
    }

    .admin-sidebar .nav-icon {
        width: 18px;
        height: 18px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .admin-sidebar *,
    .admin-sidebar *::before,
    .admin-sidebar *::after,
    .sidebar-backdrop {
        animation: none !important;
        transition: none !important;
    }
}

/* ==========================================================================
   COLLAPSED MODE (desktop) — icon-only sidebar with tooltips
   ========================================================================== */

.sidebar-collapsed .admin-sidebar {
    width: 64px;
    padding: 0 8px 16px;
    overflow: visible;
}

.sidebar-collapsed .admin-sidebar .brand {
    justify-content: center;
    padding: 16px 0 20px;
    gap: 0;
}

.sidebar-collapsed .admin-sidebar .brand-text {
    display: none;
}

.sidebar-collapsed .admin-sidebar .brand-logo,
.sidebar-collapsed .admin-sidebar .brand-mark {
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
}

.sidebar-collapsed .admin-sidebar .brand:hover .brand-logo,
.sidebar-collapsed .admin-sidebar .brand:hover .brand-mark {
    transform: scale(1.08);
}

/* Section labels — hide the text, show only a hairline */
.sidebar-collapsed .admin-sidebar .nav-section-label {
    padding: 10px 0 8px;
    margin: 0 auto;
    width: 24px;
    height: 1px;
    font-size: 0;
    color: transparent;
    justify-content: center;
    gap: 0;
}

.sidebar-collapsed .admin-sidebar .nav-section-label::after {
    content: "";
    flex: 0 0 24px;
    height: 1px;
    background: var(--sb-border-strong);
}

.sidebar-collapsed .admin-sidebar .nav-section-label:first-child {
    display: none;
}

/* Nav links — centered icons */
.sidebar-collapsed .admin-sidebar .nav-list {
    gap: 6px;
}

.sidebar-collapsed .admin-sidebar .nav-link {
    justify-content: center;
    padding: 0;
    min-height: 48px;
    gap: 0;
    border-radius: 10px;
}

.sidebar-collapsed .admin-sidebar .nav-link .nav-label {
    display: none;
}

.sidebar-collapsed .admin-sidebar .nav-link .nav-icon-container {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
}

.sidebar-collapsed .admin-sidebar .nav-link .nav-icon {
    width: 19px;
    height: 19px;
}

/* Active state — icon container white + accent bar */
.sidebar-collapsed .admin-sidebar .nav-link.is-active {
    background: transparent;
    box-shadow: none;
    transform: none;
}

.sidebar-collapsed .admin-sidebar .nav-link.is-active::before {
    left: -8px;
    width: 3px;
    height: 50%;
}

.sidebar-collapsed .admin-sidebar .nav-link.is-active::after {
    background: radial-gradient(
        120% 100% at 0% 50%,
        rgba(23, 105, 194, .16) 0%,
        transparent 70%
    );
}

.sidebar-collapsed .admin-sidebar .nav-link.is-active .nav-icon-container {
    background: #FFFFFF;
    box-shadow:
        0 1px 2px rgba(23, 105, 194, .1),
        0 6px 16px rgba(23, 105, 194, .2),
        inset 0 1px 0 rgba(255, 255, 255, .9);
    transform: scale(1.08);
}

.sidebar-collapsed .admin-sidebar .nav-link.is-active .nav-icon {
    transform: scale(1.12);
}

/* Hover — icon container grows + background */
.sidebar-collapsed .admin-sidebar .nav-link:hover {
    transform: none;
    background: var(--sb-blue-soft);
}

.sidebar-collapsed .admin-sidebar .nav-link:hover .nav-icon-container {
    background: rgba(23, 105, 194, 0.14);
    transform: scale(1.06);
}

/* Sidebar footer — icon only */
.sidebar-collapsed .admin-sidebar .sidebar-foot {
    gap: 6px;
    padding-top: 12px;
}

.sidebar-collapsed .admin-sidebar .help-box {
    justify-content: center;
    padding: 10px;
    gap: 0;
}

.sidebar-collapsed .admin-sidebar .help-box p {
    display: none;
}

.sidebar-collapsed .admin-sidebar .help-box svg {
    width: 22px;
    height: 22px;
}

.sidebar-collapsed .admin-sidebar .sidebar-foot > .nav-link {
    justify-content: center;
    padding: 0;
    min-height: 44px;
    gap: 0;
}

.sidebar-collapsed .admin-sidebar .sidebar-foot > .nav-link .nav-label {
    display: none;
}

.sidebar-collapsed .admin-sidebar .sidebar-foot > .nav-link .nav-icon-container {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
}

/* Tooltips — always visible on hover in collapsed mode */
.sidebar-collapsed .admin-sidebar [data-tooltip]:hover::after,
.sidebar-collapsed .admin-sidebar [data-tooltip]:focus-visible::after {
    left: calc(100% + 14px);
}

.sidebar-collapsed .admin-sidebar [data-tooltip]:hover::before,
.sidebar-collapsed .admin-sidebar [data-tooltip]:focus-visible::before {
    left: calc(100% + 10px);
}

/* Collapsed — dark theme */
body.pd-theme-dark .sidebar-collapsed .admin-sidebar .nav-link.is-active .nav-icon-container {
    background: #0D2035;
}

body.pd-theme-dark .sidebar-collapsed .admin-sidebar .nav-section-label::after {
    background: #2A3B54;
}

/* Collapsed — smooth width transition */
@media (min-width: 901px) {
    .admin-main {
        transition: margin-left .24s cubic-bezier(.22, 1, .36, 1);
    }
}

/* 3D separation kati ya topbar na content — applies kwenye page yoyote yenye sidebar */
.admin-topbar {
    box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.8) inset,
        0 2px 6px rgba(20, 43, 82, 0.04),
        0 6px 16px rgba(20, 43, 82, 0.03);
}
</style>


<aside class="admin-sidebar" id="admin-sidebar" aria-label="Main navigation">

    <a class="brand" href="<?= e($navBase . '/index.php') ?>" data-tooltip="PRIME DIPLOMATS">
        <?php if ($navLogoUrl): ?>
            <img class="brand-logo" src="<?= e($navLogoUrl) ?>" alt="PRIME DIPLOMATS">
        <?php else: ?>
            <span class="brand-mark" aria-hidden="true">PD</span>
        <?php endif; ?>
        <span class="brand-text">
            <span class="brand-name">PRIME<br>DIPLOMATS</span>
            <span class="brand-tagline">Executive Protocol &amp; Leadership</span>
        </span>
    </a>

    <nav>
        <ul class="nav-list">

            <?php if ($hasAccountItems): ?>
                <li class="nav-section-label">Account</li>
                <?php foreach ($navAccountItems as [$navLabel, $navRoute, $navAllowed, $navFolder, $navIcon]):
                    if (!$navAllowed) continue;
                    $navActive = $navFolder === '' ? $navPath === 'index.php' : strpos($navPath, $navFolder) === 0;
                ?>
                    <li>
                        <a class="nav-link<?= $navActive ? ' is-active' : '' ?>" href="<?= e($navBase . '/' . $navRoute) ?>" data-tooltip="<?= e($navLabel) ?>"<?= $navActive ? ' aria-current="page"' : '' ?>>
                            <span class="nav-icon-container">
                                <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><?= $navIcon ?></svg>
                            </span>
                            <span class="nav-label"><?= e($navLabel) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($hasOperationsItems): ?>
                <li class="nav-section-label">Operations</li>
                <?php foreach ($navOperationsItems as [$navLabel, $navRoute, $navAllowed, $navFolder, $navIcon]):
                    if (!$navAllowed) continue;
                    $navActive = $navFolder === '' ? $navPath === 'index.php' : strpos($navPath, $navFolder) === 0;
                ?>
                    <li>
                        <a class="nav-link<?= $navActive ? ' is-active' : '' ?>" href="<?= e($navBase . '/' . $navRoute) ?>" data-tooltip="<?= e($navLabel) ?>"<?= $navActive ? ' aria-current="page"' : '' ?>>
                            <span class="nav-icon-container">
                                <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><?= $navIcon ?></svg>
                            </span>
                            <span class="nav-label"><?= e($navLabel) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($hasSystemItems): ?>
                <li class="nav-section-label">System</li>
                <?php foreach ($navSystemItems as [$navLabel, $navRoute, $navAllowed, $navFolder, $navIcon]):
                    if (!$navAllowed) continue;
                    $navActive = $navFolder === '' ? $navPath === 'index.php' : strpos($navPath, $navFolder) === 0;
                ?>
                    <li>
                        <a class="nav-link<?= $navActive ? ' is-active' : '' ?>" href="<?= e($navBase . '/' . $navRoute) ?>" data-tooltip="<?= e($navLabel) ?>"<?= $navActive ? ' aria-current="page"' : '' ?>>
                            <span class="nav-icon-container">
                                <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><?= $navIcon ?></svg>
                            </span>
                            <span class="nav-label"><?= e($navLabel) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>

        </ul>
    </nav>

    <div class="sidebar-foot">
        <div class="help-box" tabindex="0" data-tooltip="Help: ask your system administrator">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v5H5a1 1 0 0 1-1-1zM20 14h-3v5h2a1 1 0 0 0 1-1zM17 19c0 1.5-2 2-4 2"/></svg>
            <p class="help-text"><strong>Need Help?</strong>Ask your system administrator</p>
        </div>
        <a class="nav-link" href="<?= e($navBase . '/auth/logout.php') ?>" data-tooltip="Logout">
            <span class="nav-icon-container">
                <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/></svg>
            </span>
            <span class="nav-label">Logout</span>
        </a>
    </div>
</aside>
<div class="sidebar-backdrop" data-sidebar-close></div>