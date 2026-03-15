<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function ensureMissionPlanningSchema(): void
{
    $pdo = db();

    $pdo->exec("ALTER TABLE missions ADD COLUMN IF NOT EXISTS object_type VARCHAR(120) NULL");
    $pdo->exec("ALTER TABLE missions ADD COLUMN IF NOT EXISTS sar_case_number VARCHAR(80) NULL");
    $pdo->exec("ALTER TABLE mission_assets ADD COLUMN IF NOT EXISTS asset_classification VARCHAR(120) NULL");

    $col = $pdo->query("SHOW COLUMNS FROM mission_assets LIKE 'asset_type'")->fetch();
    if ($col && isset($col['Type']) && !str_contains(strtolower((string) $col['Type']), 'mixed')) {
        $pdo->exec("ALTER TABLE mission_assets MODIFY asset_type ENUM('coast_guard_vessel','helicopter','fixed_wing','rib','mixed') NOT NULL DEFAULT 'coast_guard_vessel'");
    }
}

function loadOperationsOverview(int $userId, bool $isAdmin): array
{
    $pdo = db();
    $where = $isAdmin ? '1=1' : 'user_id = :uid';

    $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM missions WHERE {$where}");
    if (!$isAdmin) {
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    }
    $stmt->execute();
    $visible = (int) ($stmt->fetch()['c'] ?? 0);

    $counts = ['active' => 0, 'planning' => 0];
    foreach (['active', 'planning'] as $status) {
        $sql = "SELECT COUNT(*) AS c FROM missions WHERE status = :status AND {$where}";
        $st = $pdo->prepare($sql);
        $st->bindValue(':status', $status);
        if (!$isAdmin) {
            $st->bindValue(':uid', $userId, PDO::PARAM_INT);
        }
        $st->execute();
        $counts[$status] = (int) ($st->fetch()['c'] ?? 0);
    }

    return [
        'visible' => $visible,
        'active' => $counts['active'],
        'planning' => $counts['planning'],
    ];
}