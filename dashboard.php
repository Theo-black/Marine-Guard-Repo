<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mission_schema.php';

requireAuth();
ensureMissionPlanningSchema();

$user = currentUser();
$overview = loadOperationsOverview((int) ($user['id'] ?? 0), currentUserRole() === 'admin');

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="dashboard-wrap">
    <section class="grid cards-4 dashboard-metrics">
        <article class="card"><h3>Signed In As</h3><p><?= htmlspecialchars((string) ($user['username'] ?? '')) ?></p></article>
        <article class="card"><h3>Access Scope</h3><p><?= htmlspecialchars(roleLabel(currentUserRole())) ?></p></article>
        <article class="card"><h3>Visible SAR Cases</h3><p><?= (int) $overview['visible'] ?></p></article>
        <article class="card"><h3>Active / Planning</h3><p><?= (int) $overview['active'] ?> / <?= (int) $overview['planning'] ?></p></article>
    </section>
    <section class="grid cards-3 dashboard-actions">
        <a class="card nav-card dashboard-link" href="<?= htmlspecialchars(appUrl('/pattern_lab.php')) ?>">Open Planner</a>
        <a class="card nav-card dashboard-link" href="<?= htmlspecialchars(appUrl('/sar_cases.php')) ?>">Mission Registry</a>
        <a class="card nav-card dashboard-link" href="<?= htmlspecialchars(appUrl('/settings.php')) ?>">Settings</a>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php';
