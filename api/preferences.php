<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/preferences_schema.php';

$user = requireApiUser();
ensurePreferencesSchema();

$pdo = db();
$uid = (int) ($user['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $stmt = $pdo->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :uid LIMIT 1');
    $stmt->execute([':uid' => $uid]);
    $row = $stmt->fetch();
    jsonResponse(['preferences' => $row ? json_decode((string) $row['preferences_json'], true) : new stdClass()]);
}

$body = readJsonBody();
$prefs = $body['preferences'] ?? [];
if (!is_array($prefs)) {
    jsonResponse(['error' => 'Invalid preferences payload'], 422);
}

$stmt = $pdo->prepare('INSERT INTO user_preferences (user_id, preference_key, preferences_json) VALUES (:uid, :key, :json) ON DUPLICATE KEY UPDATE preference_key = VALUES(preference_key), preferences_json = VALUES(preferences_json), updated_at = CURRENT_TIMESTAMP');
$stmt->execute([
    ':uid' => $uid,
    ':key' => (string) ($body['preference_key'] ?? 'planner'),
    ':json' => json_encode($prefs, JSON_UNESCAPED_SLASHES),
]);

jsonResponse(['ok' => true]);