<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/mission_schema.php';

$user = requireApiUser();
ensureMissionPlanningSchema();
$body = readJsonBody();

$missionName = (string) ($body['mission_name'] ?? 'Untitled mission');
$mission = $body['mission'] ?? [];
$asset = $body['asset'] ?? [];
$pattern = $body['pattern'] ?? [];
$missionId = isset($body['mission_id']) ? (int) $body['mission_id'] : 0;

$pdo = db();
$pdo->beginTransaction();
try {
    if ($missionId > 0) {
        $stmt = $pdo->prepare('UPDATE missions SET mission_name = :mission_name, incident_type = :incident_type, object_type = :object_type, datum_lat = :datum_lat, datum_lng = :datum_lng, datum_time = :datum_time, wind_speed_kts = :wind_speed_kts, wind_dir_deg = :wind_dir_deg, current_speed_kts = :current_speed_kts, current_dir_deg = :current_dir_deg, drift_speed_kts = :drift_speed_kts, drift_dir_deg = :drift_dir_deg, visibility_nm = :visibility_nm, sea_state = :sea_state, day_night = :day_night, status = :status, sar_case_number = :sar_case_number, updated_at = NOW() WHERE id = :id AND user_id = :user_id');
        $stmt->execute([
            ':mission_name' => $missionName,
            ':incident_type' => (string) ($mission['incident_type'] ?? 'SAR planning'),
            ':object_type' => (string) ($mission['object_type'] ?? ''),
            ':datum_lat' => (float) ($mission['datum_lat'] ?? 0),
            ':datum_lng' => (float) ($mission['datum_lng'] ?? 0),
            ':datum_time' => (string) ($mission['datum_time'] ?? gmdate('c')),
            ':wind_speed_kts' => (float) ($mission['wind_speed_kts'] ?? 0),
            ':wind_dir_deg' => (float) ($mission['wind_dir_deg'] ?? 0),
            ':current_speed_kts' => (float) ($mission['current_speed_kts'] ?? 0),
            ':current_dir_deg' => (float) ($mission['current_dir_deg'] ?? 0),
            ':drift_speed_kts' => (float) ($mission['drift_speed_kts'] ?? 0),
            ':drift_dir_deg' => (float) ($mission['drift_dir_deg'] ?? 0),
            ':visibility_nm' => (float) ($mission['visibility_nm'] ?? 0),
            ':sea_state' => (int) ($mission['sea_state'] ?? 0),
            ':day_night' => (string) ($mission['day_night'] ?? 'auto'),
            ':status' => 'planning',
            ':sar_case_number' => (string) ($mission['sar_case_number'] ?? ''),
            ':id' => $missionId,
            ':user_id' => (int) ($user['id'] ?? 0),
        ]);

        $pdo->prepare('DELETE FROM mission_assets WHERE mission_id = :mid')->execute([':mid' => $missionId]);
        $pdo->prepare('DELETE FROM pattern_waypoints WHERE mission_id = :mid')->execute([':mid' => $missionId]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO missions (user_id, mission_name, sar_case_number, incident_type, object_type, datum_lat, datum_lng, datum_time, wind_speed_kts, wind_dir_deg, current_speed_kts, current_dir_deg, drift_speed_kts, drift_dir_deg, visibility_nm, sea_state, day_night, status) VALUES (:user_id, :mission_name, :sar_case_number, :incident_type, :object_type, :datum_lat, :datum_lng, :datum_time, :wind_speed_kts, :wind_dir_deg, :current_speed_kts, :current_dir_deg, :drift_speed_kts, :drift_dir_deg, :visibility_nm, :sea_state, :day_night, :status)');
        $stmt->execute([
            ':user_id' => (int) ($user['id'] ?? 0),
            ':mission_name' => $missionName,
            ':sar_case_number' => (string) ($mission['sar_case_number'] ?? ''),
            ':incident_type' => (string) ($mission['incident_type'] ?? 'SAR planning'),
            ':object_type' => (string) ($mission['object_type'] ?? ''),
            ':datum_lat' => (float) ($mission['datum_lat'] ?? 0),
            ':datum_lng' => (float) ($mission['datum_lng'] ?? 0),
            ':datum_time' => (string) ($mission['datum_time'] ?? gmdate('c')),
            ':wind_speed_kts' => (float) ($mission['wind_speed_kts'] ?? 0),
            ':wind_dir_deg' => (float) ($mission['wind_dir_deg'] ?? 0),
            ':current_speed_kts' => (float) ($mission['current_speed_kts'] ?? 0),
            ':current_dir_deg' => (float) ($mission['current_dir_deg'] ?? 0),
            ':drift_speed_kts' => (float) ($mission['drift_speed_kts'] ?? 0),
            ':drift_dir_deg' => (float) ($mission['drift_dir_deg'] ?? 0),
            ':visibility_nm' => (float) ($mission['visibility_nm'] ?? 0),
            ':sea_state' => (int) ($mission['sea_state'] ?? 0),
            ':day_night' => (string) ($mission['day_night'] ?? 'auto'),
            ':status' => 'planning',
        ]);
        $missionId = (int) $pdo->lastInsertId();
    }

    $a = $pdo->prepare('INSERT INTO mission_assets (mission_id, asset_name, asset_type, asset_classification, search_pattern, sweep_width_nm, track_spacing_nm, speed_kts, endurance_hrs, on_station_time, pod_percent) VALUES (:mission_id, :asset_name, :asset_type, :asset_classification, :search_pattern, :sweep_width_nm, :track_spacing_nm, :speed_kts, :endurance_hrs, :on_station_time, :pod_percent)');
    $a->execute([
        ':mission_id' => $missionId,
        ':asset_name' => (string) ($asset['asset_name'] ?? 'Primary asset'),
        ':asset_type' => (string) ($asset['asset_type'] ?? 'coast_guard_vessel'),
        ':asset_classification' => (string) ($asset['asset_classification'] ?? ''),
        ':search_pattern' => (string) ($asset['search_pattern'] ?? 'SS'),
        ':sweep_width_nm' => (float) ($asset['sweep_width_nm'] ?? 0),
        ':track_spacing_nm' => (float) ($asset['track_spacing_nm'] ?? 0),
        ':speed_kts' => (float) ($asset['speed_kts'] ?? 0),
        ':endurance_hrs' => (float) ($asset['endurance_hrs'] ?? 0),
        ':on_station_time' => gmdate('c'),
        ':pod_percent' => (float) ($pattern['pod_percent'] ?? 0),
    ]);
    $assetId = (int) $pdo->lastInsertId();

    $w = $pdo->prepare('INSERT INTO pattern_waypoints (mission_id, asset_id, leg_number, waypoint_order, lat, lng, leg_label, elapsed_min) VALUES (:mission_id, :asset_id, :leg_number, :waypoint_order, :lat, :lng, :leg_label, :elapsed_min)');
    foreach (($pattern['waypoints'] ?? []) as $i => $wp) {
        $w->execute([
            ':mission_id' => $missionId,
            ':asset_id' => $assetId,
            ':leg_number' => (int) ($wp['leg_number'] ?? ($i + 1)),
            ':waypoint_order' => (int) ($wp['waypoint_order'] ?? ($i + 1)),
            ':lat' => (float) ($wp['lat'] ?? 0),
            ':lng' => (float) ($wp['lng'] ?? 0),
            ':leg_label' => (string) ($wp['label'] ?? ('wp-' . ($i + 1))),
            ':elapsed_min' => (float) ($wp['elapsed_min'] ?? 0),
        ]);
    }

    $pdo->commit();
    jsonResponse(['ok' => true, 'mission_id' => $missionId]);
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonResponse(['error' => 'Save mission failed'], 500);
}