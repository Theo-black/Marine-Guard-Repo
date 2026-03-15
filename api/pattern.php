<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';

requireApiUser();
$body = readJsonBody();

$mission = $body['mission'] ?? [];
$asset = $body['asset'] ?? [];

$datumLat = (float) ($mission['datum_lat'] ?? 0);
$datumLng = (float) ($mission['datum_lng'] ?? 0);
$lat = (float) ($mission['pattern_center_lat'] ?? $datumLat);
$lng = (float) ($mission['pattern_center_lng'] ?? $datumLng);
$pattern = strtoupper((string) ($asset['search_pattern'] ?? 'SS'));
$speed = max(1.0, (float) ($asset['speed_kts'] ?? 8));
$endurance = max(1.0, (float) ($asset['endurance_hrs'] ?? 4));
$uncertainty = max(0.1, (float) ($mission['uncertainty_radius_nm'] ?? 0.5));

if ((!$datumLat || !$datumLng) && (!$lat || !$lng)) {
    jsonResponse(['error' => 'Missing datum'], 422);
}
if (!$lat || !$lng) {
    $lat = $datumLat;
    $lng = $datumLng;
}

function destPoint(float $lat, float $lng, float $bearingDeg, float $distanceNm): array
{
    $R = 6371000.0;
    $d = $distanceNm * 1852;
    $br = deg2rad($bearingDeg);
    $lat1 = deg2rad($lat);
    $lng1 = deg2rad($lng);
    $lat2 = asin(sin($lat1) * cos($d / $R) + cos($lat1) * sin($d / $R) * cos($br));
    $lng2 = $lng1 + atan2(sin($br) * sin($d / $R) * cos($lat1), cos($d / $R) - sin($lat1) * sin($lat2));
    return ['lat' => rad2deg($lat2), 'lng' => rad2deg($lng2)];
}

function pointFromOffset(float $lat, float $lng, float $eastNm, float $northNm): array
{
    $dist = sqrt(($eastNm * $eastNm) + ($northNm * $northNm));
    if ($dist <= 0.0001) {
        return ['lat' => $lat, 'lng' => $lng];
    }
    $bearing = rad2deg(atan2($eastNm, $northNm));
    if ($bearing < 0) {
        $bearing += 360;
    }
    return destPoint($lat, $lng, $bearing, $dist);
}

function distanceNm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $R = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return ($R * $c) / 1852;
}

function bearingBetween(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $phi1 = deg2rad($lat1);
    $phi2 = deg2rad($lat2);
    $dLng = deg2rad($lng2 - $lng1);

    $y = sin($dLng) * cos($phi2);
    $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLng);
    $brng = rad2deg(atan2($y, $x));
    return $brng < 0 ? $brng + 360 : $brng;
}

function buildOffsetsForPattern(string $pattern, float $u): array
{
    $u = max(0.2, $u);

    return match ($pattern) {
        'SS' => [
            [0.0, 1.20 * $u], [0.95 * $u, 0.55 * $u], [1.20 * $u, 0.0], [0.55 * $u, -0.95 * $u],
            [0.0, -1.20 * $u], [-0.95 * $u, -0.55 * $u], [-1.20 * $u, 0.0], [-0.55 * $u, 0.95 * $u],
        ],
        'VS' => [
            [-1.30 * $u, 0.70 * $u], [-1.05 * $u, 1.05 * $u], [-0.55 * $u, 1.35 * $u], [0.0, 1.45 * $u],
            [0.55 * $u, 1.35 * $u], [1.05 * $u, 1.05 * $u], [1.30 * $u, 0.70 * $u],
        ],
        'TS' => [
            [-1.60 * $u, -0.60 * $u], [1.60 * $u, -0.60 * $u], [1.60 * $u, -0.15 * $u], [-1.60 * $u, -0.15 * $u],
            [-1.60 * $u, 0.30 * $u], [1.60 * $u, 0.30 * $u], [1.60 * $u, 0.75 * $u], [-1.60 * $u, 0.75 * $u],
        ],
        'PS' => [
            [-1.80 * $u, -1.00 * $u], [1.80 * $u, -1.00 * $u], [1.80 * $u, -0.50 * $u], [-1.80 * $u, -0.50 * $u],
            [-1.80 * $u, 0.00], [1.80 * $u, 0.00], [1.80 * $u, 0.50 * $u], [-1.80 * $u, 0.50 * $u],
            [-1.80 * $u, 1.00 * $u], [1.80 * $u, 1.00 * $u],
        ],
        'OS' => [
            [0.60 * $u, 0.00], [0.60 * $u, 0.60 * $u], [-0.60 * $u, 0.60 * $u], [-0.60 * $u, -0.60 * $u],
            [1.20 * $u, -0.60 * $u], [1.20 * $u, 1.20 * $u], [-1.20 * $u, 1.20 * $u], [-1.20 * $u, -1.20 * $u],
        ],
        'AS' => [
            [-1.20 * $u, -1.40 * $u], [-1.20 * $u, 1.40 * $u], [-0.55 * $u, 1.40 * $u], [-0.55 * $u, -1.40 * $u],
            [0.10 * $u, -1.40 * $u], [0.10 * $u, 1.40 * $u], [0.75 * $u, 1.40 * $u], [0.75 * $u, -1.40 * $u],
            [1.40 * $u, -1.40 * $u], [1.40 * $u, 1.40 * $u],
        ],
        'CSC' => [
            [0.0, 1.30 * $u], [0.92 * $u, 0.92 * $u], [1.30 * $u, 0.0], [0.92 * $u, -0.92 * $u],
            [0.0, -1.30 * $u], [-0.92 * $u, -0.92 * $u], [-1.30 * $u, 0.0], [-0.92 * $u, 0.92 * $u],
        ],
        default => [[0.0, 1.0 * $u], [1.0 * $u, 0.0], [0.0, -1.0 * $u], [-1.0 * $u, 0.0]],
    };
}

$waypoints = [];
$totalDistance = 0.0;
$elapsed = 0.0;

if ((string) ($asset['asset_type'] ?? '') === 'mixed') {
    $vSpd = max(1.0, (float) ($asset['vessel_speed_kts'] ?? $speed));
    $aSpd = max(1.0, (float) ($asset['aircraft_speed_kts'] ?? 80));

    for ($i = 0; $i < 6; $i++) {
        $b = ($i * 60) % 360;
        $d = $uncertainty + ($i * 0.2);
        $p = destPoint($lat, $lng, $b, $d);
        $dist = $i === 0 ? $d : 0.5;
        $totalDistance += $dist;
        $elapsed += ($dist / $vSpd) * 60;
        $waypoints[] = [
            'leg_number' => $i + 1,
            'waypoint_order' => $i + 1,
            'label' => 'vessel-' . ($i + 1),
            'lat' => round($p['lat'], 6),
            'lng' => round($p['lng'], 6),
            'bearing' => round($b, 1),
            'distance_nm' => round($dist, 2),
            'elapsed_min' => round($elapsed, 1),
        ];
    }

    for ($i = 0; $i < 6; $i++) {
        $b = ($i * 60 + 30) % 360;
        $d = $uncertainty + ($i * 0.35) + 0.8;
        $p = destPoint($lat, $lng, $b, $d);
        $dist = 0.9;
        $totalDistance += $dist;
        $elapsed += ($dist / $aSpd) * 60;
        $waypoints[] = [
            'leg_number' => $i + 7,
            'waypoint_order' => $i + 7,
            'label' => 'aircraft-' . ($i + 1),
            'lat' => round($p['lat'], 6),
            'lng' => round($p['lng'], 6),
            'bearing' => round($b, 1),
            'distance_nm' => round($dist, 2),
            'elapsed_min' => round($elapsed, 1),
        ];
    }
} else {
    $patternOffsets = buildOffsetsForPattern($pattern, $uncertainty);
    $prevLat = $lat;
    $prevLng = $lng;

    foreach ($patternOffsets as $i => $offset) {
        $eastNm = (float) $offset[0];
        $northNm = (float) $offset[1];
        $p = pointFromOffset($lat, $lng, $eastNm, $northNm);

        $legDistance = distanceNm($prevLat, $prevLng, (float) $p['lat'], (float) $p['lng']);
        $legBearing = bearingBetween($prevLat, $prevLng, (float) $p['lat'], (float) $p['lng']);

        $totalDistance += $legDistance;
        $elapsed += ($legDistance / $speed) * 60;

        $waypoints[] = [
            'leg_number' => $i + 1,
            'waypoint_order' => $i + 1,
            'label' => strtolower($pattern) . '-' . ($i + 1),
            'lat' => round($p['lat'], 6),
            'lng' => round($p['lng'], 6),
            'bearing' => round($legBearing, 1),
            'distance_nm' => round($legDistance, 2),
            'elapsed_min' => round($elapsed, 1),
        ];

        $prevLat = (float) $p['lat'];
        $prevLng = (float) $p['lng'];
    }
}

$minWaypointOffsetNm = max(0.15, $uncertainty * 0.35);
foreach ($waypoints as &$wp) {
    $wpLat = (float) ($wp['lat'] ?? 0.0);
    $wpLng = (float) ($wp['lng'] ?? 0.0);
    $d = distanceNm($lat, $lng, $wpLat, $wpLng);
    if ($d < $minWaypointOffsetNm) {
        $bearing = (float) ($wp['bearing'] ?? 45.0);
        if ($d > 0.00001) {
            $bearing = bearingBetween($lat, $lng, $wpLat, $wpLng);
        }
        $adj = destPoint($lat, $lng, $bearing, $minWaypointOffsetNm);
        $wp['lat'] = round((float) $adj['lat'], 6);
        $wp['lng'] = round((float) $adj['lng'], 6);
    }
}
unset($wp);

$totalTime = min($endurance, max(0.3, $totalDistance / $speed));

jsonResponse([
    'ok' => true,
    'pattern' => [
        'type' => $pattern,
        'total_distance_nm' => round($totalDistance, 2),
        'total_time_hrs' => round($totalTime, 2),
        'pod_percent' => round(min(99, 40 + $uncertainty * 20), 1),
        'notes' => 'Generated by Marine Guard pattern service with pattern-specific geometry.',
        'waypoints' => $waypoints,
    ],
]);

