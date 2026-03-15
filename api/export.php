<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';

requireApiUser();
$body = readJsonBody();
$format = strtolower((string) ($_GET['format'] ?? $body['format'] ?? 'json'));
$payload = [
    'mission_name' => (string) ($body['mission_name'] ?? 'Mission'),
    'mission' => $body['mission'] ?? new stdClass(),
    'asset' => $body['asset'] ?? new stdClass(),
    'pattern' => $body['pattern'] ?? new stdClass(),
    'exported_at' => gmdate('c'),
];

$filename = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $payload['mission_name']);

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.json"');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['label', 'lat', 'lng', 'bearing', 'distance_nm', 'elapsed_min']);
    foreach (($payload['pattern']['waypoints'] ?? []) as $wp) {
        fputcsv($out, [
            $wp['label'] ?? '',
            $wp['lat'] ?? '',
            $wp['lng'] ?? '',
            $wp['bearing'] ?? '',
            $wp['distance_nm'] ?? '',
            $wp['elapsed_min'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

if ($format === 'geojson') {
    header('Content-Type: application/geo+json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.geojson"');
    $features = [];
    foreach (($payload['pattern']['waypoints'] ?? []) as $wp) {
        $features[] = [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [(float) ($wp['lng'] ?? 0), (float) ($wp['lat'] ?? 0)]],
            'properties' => ['label' => $wp['label'] ?? '', 'elapsed_min' => $wp['elapsed_min'] ?? 0],
        ];
    }
    echo json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($format === 'kml') {
    header('Content-Type: application/vnd.google-earth.kml+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.kml"');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?><kml><Document>";
    foreach (($payload['pattern']['waypoints'] ?? []) as $wp) {
        $label = htmlspecialchars((string) ($wp['label'] ?? 'wp'));
        $lng = (float) ($wp['lng'] ?? 0);
        $lat = (float) ($wp['lat'] ?? 0);
        echo "<Placemark><name>{$label}</name><Point><coordinates>{$lng},{$lat},0</coordinates></Point></Placemark>";
    }
    echo "</Document></kml>";
    exit;
}

if ($format === 'gpx') {
    header('Content-Type: application/gpx+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.gpx"');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?><gpx version=\"1.1\" creator=\"Marine Guard\">";
    foreach (($payload['pattern']['waypoints'] ?? []) as $wp) {
        $lat = (float) ($wp['lat'] ?? 0);
        $lng = (float) ($wp['lng'] ?? 0);
        $name = htmlspecialchars((string) ($wp['label'] ?? 'wp'));
        echo "<wpt lat=\"{$lat}\" lon=\"{$lng}\"><name>{$name}</name></wpt>";
    }
    echo "</gpx>";
    exit;
}

if ($format === 'pdf') {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
    echo "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R>>endobj\n4 0 obj<</Length 44>>stream\nBT /F1 12 Tf 72 720 Td (Marine Guard Export) Tj ET\nendstream endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    exit;
}

jsonResponse(['error' => 'Unsupported format'], 422);