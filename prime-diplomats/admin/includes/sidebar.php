<?php
// Works from any admin subfolder: /prime-diplomats/admin/payments/x.php -> /prime-diplomats/admin
$navScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$navPos    = strrpos($navScript, '/admin/');
$navBase   = $navPos === false ? '/admin' : substr($navScript, 0, $navPos) . '/admin';
$navPath   = $navPos === false ? '' : substr($navScript, $navPos + strlen('/admin/'));

// Reports has no single permission: show it when either report is allowed.
$navCanReports = Permission::check('reports.financial') || Permission::check('reports.registrations');

/* [label, route, allowed, active folder, icon] */
$navItems = [
    ['Dashboard', 'index.php', Permission::check('dashboard.view'), '',
        '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>'],
    ['Registrations', 'registrations/index.php', Permission::check('registrations.view'), 'registrations/',
        '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.4c2.1.8 3.5 2.8 3.5 5.6"/>'],
    ['Payments', 'payments/index.php', Permission::check('payments.view'), 'payments/',
        '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>'],
    ['Trainings', 'trainings/index.php', Permission::check('trainings.view'), 'trainings/',
        '<path d="M3 4h18v12H3zM12 16v4M8 20h8M8 12l3-3 2 2 3-3"/>'],
    ['Reports', 'reports/index.php', $navCanReports, 'reports/',
        '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9.5 17v-3M12.5 17v-6M15.5 17v-4"/>'],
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
?>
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
        <?php foreach ($navItems as [$navLabel, $navRoute, $navAllowed, $navFolder, $navIcon]):
            if (!$navAllowed) {
                continue;
            }
            $navActive = $navFolder === '' ? $navPath === 'index.php' : strpos($navPath, $navFolder) === 0;
        ?>
            <li>
                <a class="nav-link<?= $navActive ? ' is-active' : '' ?>" href="<?= e($navBase . '/' . $navRoute) ?>" data-tooltip="<?= e($navLabel) ?>"<?= $navActive ? ' aria-current="page"' : '' ?>>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><?= $navIcon ?></svg>
                    <span class="nav-label"><?= e($navLabel) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
        </ul>
    </nav>

    <div class="sidebar-foot">
        <div class="help-box" tabindex="0" data-tooltip="Help: ask your system administrator">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v5H5a1 1 0 0 1-1-1zM20 14h-3v5h2a1 1 0 0 0 1-1zM17 19c0 1.5-2 2-4 2"/></svg>
            <p class="help-text"><strong>Need Help?</strong>Ask your system administrator</p>
        </div>
        <a class="nav-link" href="<?= e($navBase . '/auth/logout.php') ?>" data-tooltip="Logout">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/></svg>
            <span class="nav-label">Logout</span>
        </a>
    </div>
</aside>
<div class="sidebar-backdrop" data-sidebar-close></div>
