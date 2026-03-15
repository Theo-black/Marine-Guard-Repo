<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/theme.php';

$pageTitle = $pageTitle ?? 'Marine Guard';
$extraStyles = $extraStyles ?? [];
$minimalHeader = $minimalHeader ?? false;
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = appBasePath();
$path = $basePath !== '' && str_starts_with($requestPath, $basePath)
    ? substr($requestPath, strlen($basePath))
    : $requestPath;
$path = $path === '' ? '/' : $path;

$isPlannerActive = in_array($path, ['/', '/index.php', '/pattern_lab.php'], true);
$themeConfig = themeDefaults();
if (currentUser()) {
    $themeConfig = loadUserThemePreference((int) (currentUser()['id'] ?? 0));
}
$themePalette = resolveThemePalette($themeConfig);

?><!doctype html>
<html lang="en" data-app-base="<?= htmlspecialchars(appBasePath()) ?>" data-theme="<?= htmlspecialchars($themeConfig['name']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" href="<?= htmlspecialchars(appUrl('/images/icon/MCC.png')) ?>">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="<?= htmlspecialchars(appUrl('/lib/leaflet/leaflet.css')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(appUrl('/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../css/style.css') ?>">
<?php foreach ($extraStyles as $sheet): ?>
<?php $href = (str_starts_with($sheet, 'http://') || str_starts_with($sheet, 'https://') || str_starts_with($sheet, '//')) ? $sheet : appUrl($sheet); ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($href) ?>">
<?php endforeach; ?>
    <style>
      :root {
        --bg-overlay-top: <?= htmlspecialchars($themePalette['bg_overlay_top']) ?>;
        --bg-overlay-bottom: <?= htmlspecialchars($themePalette['bg_overlay_bottom']) ?>;
        --header-bg: <?= htmlspecialchars($themePalette['header_bg']) ?>;
        --card: <?= htmlspecialchars($themePalette['card_bg']) ?>;
        --line: <?= htmlspecialchars($themePalette['line']) ?>;
        --ink: <?= htmlspecialchars($themePalette['text']) ?>;
        --accent: <?= htmlspecialchars($themePalette['accent']) ?>;
      }
    </style>
</head>
<body>
<header class="site-header">
    <div class="brand">
        
        <h1>Marine Guard</h1>
    </div>
<?php if (!$minimalHeader): ?>
    <nav class="main-nav">
        <a class="<?= $isPlannerActive ? 'active' : '' ?>" href="<?= htmlspecialchars(appUrl('/pattern_lab.php')) ?>">Planner</a>
        <a class="<?= $path === '/dashboard.php' ? 'active' : '' ?>" href="<?= htmlspecialchars(appUrl('/dashboard.php')) ?>">Dashboard</a>
        <a class="<?= $path === '/sar_cases.php' ? 'active' : '' ?>" href="<?= htmlspecialchars(appUrl('/sar_cases.php')) ?>">SAR Cases</a>
        <a class="<?= $path === '/settings.php' ? 'active' : '' ?>" href="<?= htmlspecialchars(appUrl('/settings.php')) ?>">Settings</a>
        <a href="<?= htmlspecialchars(appUrl('/logout.php')) ?>">Logout</a>
    </nav>
    <div class="meta-grid">
        <div class="meta-card">User: <?= htmlspecialchars((string) (currentUser()['username'] ?? '')) ?></div>
        <div class="meta-card">Access: <?= htmlspecialchars(roleLabel(currentUserRole())) ?></div>
        <div class="meta-card">UTC: <span id="utc-clock">--:--:--</span></div>      <div class="meta-card">Jamaica: <span id="jm-clock">--:--:--</span></div>
    </div>
<?php endif; ?>
</header>
<main>

