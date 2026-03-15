<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mission_schema.php';

requireAuth(true);
ensureMissionPlanningSchema();

$search = trim((string) ($_GET['mission_search'] ?? ''));
$status = trim((string) ($_GET['mission_status'] ?? ''));
$allowedStatus = ['planning', 'active', 'complete', 'suspended'];
if (!in_array($status, $allowedStatus, true)) {
    $status = '';
}

$pdo = db();
$params = [];
$where = [];

if (currentUserRole() !== 'admin') {
    $where[] = 'm.user_id = :uid';
    $params[':uid'] = (int) (currentUser()['id'] ?? 0);
}

if ($search !== '') {
    $where[] = '(m.sar_case_number LIKE :q OR m.mission_name LIKE :q OR m.incident_type LIKE :q OR m.object_type LIKE :q OR a.asset_type LIKE :q OR a.asset_classification LIKE :q OR a.search_pattern LIKE :q)';
    $params[':q'] = '%' . $search . '%';
}

if ($status !== '') {
    $where[] = 'm.status = :status';
    $params[':status'] = $status;
}

$sql = "SELECT m.*, a.asset_type, a.asset_classification, a.search_pattern,
        (SELECT COUNT(*) FROM pattern_waypoints w WHERE w.mission_id = m.id) AS waypoint_count
        FROM missions m
        LEFT JOIN mission_assets a ON a.mission_id = m.id
        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY m.updated_at DESC
        LIMIT 24";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'SAR Cases';
require __DIR__ . '/includes/header.php';
?>
<section class="card">
    <form method="get" class="grid cards-3">
        <label>Search <input name="mission_search" value="<?= htmlspecialchars($search) ?>"></label>
        <label>Status
            <select name="mission_status">
                <option value="">All</option>
<?php foreach ($allowedStatus as $s): ?>
                <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
<?php endforeach; ?>
            </select>
        </label>
        <p><button type="submit">Filter</button></p>
    </form>
</section>
<section class="grid cards-3">
<?php foreach ($rows as $r): ?>
    <article class="card">
        <h3><?= htmlspecialchars((string) ($r['mission_name'] ?: 'Untitled mission')) ?></h3>
        <p>Case: <?= htmlspecialchars((string) ($r['sar_case_number'] ?: '-')) ?></p>
        <p>Status: <?= htmlspecialchars((string) ($r['status'] ?: '-')) ?></p>
        <p>Pattern: <?= htmlspecialchars((string) ($r['search_pattern'] ?: '-')) ?></p>
        <p>Datum: <?= htmlspecialchars((string) $r['datum_lat']) ?>, <?= htmlspecialchars((string) $r['datum_lng']) ?></p>
        <p>Updated: <?= htmlspecialchars((string) ($r['updated_at'] ?: '-')) ?></p>
        <p>Asset: <?= htmlspecialchars((string) ($r['asset_type'] ?: '-')) ?></p>
        <p>Waypoints: <?= (int) ($r['waypoint_count'] ?? 0) ?></p>
        <p>Object: <?= htmlspecialchars((string) ($r['object_type'] ?: '-')) ?></p>
    </article>
<?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php';