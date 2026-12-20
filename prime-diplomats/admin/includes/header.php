<?php

if (!isset($pageTitle)) {
    $pageTitle = 'Dashboard';
}

if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../../app/config/app.php';
}

$documentTitle = $pageTitle . ' | ' . APP_NAME;
$cssVersion    = (string) @filemtime(__DIR__ . '/../assets/dashboard.css');
$csrfMeta      = function_exists('csrf_token') ? csrf_token() : '';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfMeta, ENT_QUOTES, 'UTF-8') ?>">

    <title><?= htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/admin.css">
    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL) ?>/admin/assets/dashboard.css?v=<?= htmlspecialchars($cssVersion) ?>">
</head>

<body>

<div class="admin-shell">
    <script>
    /* Restore the sidebar preference before first paint, so it never flashes open. */
    (function () {
        try {
            if (window.matchMedia('(min-width: 901px)').matches && localStorage.getItem('pd.sidebar') === 'collapsed') {
                document.querySelector('.admin-shell').classList.add('sidebar-collapsed');
            }
        } catch (e) { /* storage unavailable: keep default */ }
    })();
    </script>

    <?php require __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">

        <?php require __DIR__ . '/topbar.php'; ?>

        <div class="admin-content">
