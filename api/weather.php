<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';

requireApiUser();

$lat = (float) ($_GET['lat'] ?? 0);
$lng = (float) ($_GET['lng'] ?? 0);
$force = (string) ($_GET['force'] ?? '') === '1';

if ($lat == 0.0 && $lng == 0.0) {
    jsonResponse(['error' => 'Invalid location'], 422);
}

$key = number_format($lat, 3, '.', '') . ':' . number_format($lng, 3, '.', '');
if (!$force) {
    $cached = cacheRead('weather', $key, 300);
    if ($cached) {
        $cached['cached'] = true;
        $cached['data_fresh'] = true;
        jsonResponse($cached);
    }
}

function httpGetJson(string $url, int $timeoutSec = 10): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'MarineGuard/3.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($errno !== 0 || $status < 200 || $status >= 300 || !is_string($raw)) {
            return ['ok' => false, 'error' => $errno !== 0 ? $err : ('HTTP ' . $status)];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Invalid JSON'];
        }
        return ['ok' => true, 'data' => $data];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeoutSec,
            'header' => "User-Agent: MarineGuard/3.0\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['ok' => false, 'error' => 'Request failed'];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Invalid JSON'];
    }
    return ['ok' => true, 'data' => $data];
}

function parseTimeUtc(?string $raw): ?int
{
    if (!$raw) {
        return null;
    }
    $ts = strtotime($raw);
    return $ts === false ? null : $ts;
}

function isFresh(?int $ts, int $maxAgeSeconds): bool
{
    if (!$ts) {
        return false;
    }
    return abs(time() - $ts) <= $maxAgeSeconds;
}

function seaStateFromWave(float $waveHeightM): int
{
    if ($waveHeightM < 0.1) return 0;
    if ($waveHeightM < 0.5) return 1;
    if ($waveHeightM < 1.25) return 2;
    if ($waveHeightM < 2.5) return 3;
    if ($waveHeightM < 4.0) return 4;
    if ($waveHeightM < 6.0) return 5;
    if ($waveHeightM < 9.0) return 6;
    if ($waveHeightM < 14.0) return 7;
    if ($waveHeightM < 20.0) return 8;
    return 9;
}

$forecastUrl = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
    'latitude' => $lat,
    'longitude' => $lng,
    'current' => 'wind_speed_10m,wind_direction_10m,wind_gusts_10m,visibility',
    'wind_speed_unit' => 'kn',
    'timezone' => 'UTC',
]);

$marineUrl = 'https://marine-api.open-meteo.com/v1/marine?' . http_build_query([
    'latitude' => $lat,
    'longitude' => $lng,
    'current' => 'ocean_current_velocity,ocean_current_direction,wave_height,wave_direction,wave_period',
    'timezone' => 'UTC',
]);

$sunUrl = 'https://api.sunrise-sunset.org/json?' . http_build_query([
    'lat' => $lat,
    'lng' => $lng,
    'formatted' => 0,
]);

$forecastRes = httpGetJson($forecastUrl);
$marineRes = httpGetJson($marineUrl);
$sunRes = httpGetJson($sunUrl);

$errors = [];
$sourceMeta = [];

$wind = [
    'speed_kts' => null,
    'dir_deg' => null,
    'gust_kts' => null,
    'confidence' => 0.0,
];
$current = [
    'speed_kts' => null,
    'dir_deg' => null,
    'confidence' => 0.0,
];
$wave = [
    'height_m' => null,
    'period_s' => null,
    'dir_deg' => null,
    'confidence' => 0.0,
];
$visibilityNm = null;
$seaState = null;
$daylight = [
    'sunrise_utc' => null,
    'sunset_utc' => null,
    'is_day' => null,
];

if ($forecastRes['ok'] === true) {
    $d = $forecastRes['data'];
    $cur = $d['current'] ?? null;
    if (is_array($cur)) {
        $obsTs = parseTimeUtc((string) ($cur['time'] ?? ''));
        $fresh = isFresh($obsTs, 3 * 3600);

        $wind['speed_kts'] = isset($cur['wind_speed_10m']) ? (float) $cur['wind_speed_10m'] : null;
        $wind['dir_deg'] = isset($cur['wind_direction_10m']) ? (float) $cur['wind_direction_10m'] : null;
        $wind['gust_kts'] = isset($cur['wind_gusts_10m']) ? (float) $cur['wind_gusts_10m'] : null;
        $wind['confidence'] = $fresh ? 0.9 : 0.55;

        $visibilityM = isset($cur['visibility']) ? (float) $cur['visibility'] : null;
        if ($visibilityM !== null) {
            $visibilityNm = $visibilityM / 1852.0;
        }

        $sourceMeta['openmeteo_forecast'] = [
            'ok' => true,
            'observed_at_utc' => $obsTs ? gmdate('c', $obsTs) : null,
            'fresh' => $fresh,
        ];
    } else {
        $errors[] = 'Open-Meteo forecast missing current block';
        $sourceMeta['openmeteo_forecast'] = ['ok' => false, 'error' => 'Missing current block'];
    }
} else {
    $errors[] = 'Open-Meteo forecast failed: ' . $forecastRes['error'];
    $sourceMeta['openmeteo_forecast'] = ['ok' => false, 'error' => $forecastRes['error']];
}

if ($marineRes['ok'] === true) {
    $d = $marineRes['data'];
    $cur = $d['current'] ?? null;
    if (is_array($cur)) {
        $obsTs = parseTimeUtc((string) ($cur['time'] ?? ''));
        $fresh = isFresh($obsTs, 4 * 3600);

        $current['speed_kts'] = isset($cur['ocean_current_velocity']) ? (float) $cur['ocean_current_velocity'] * 1.943844 : null;
        $current['dir_deg'] = isset($cur['ocean_current_direction']) ? (float) $cur['ocean_current_direction'] : null;
        $current['confidence'] = $fresh ? 0.85 : 0.5;

        $wave['height_m'] = isset($cur['wave_height']) ? (float) $cur['wave_height'] : null;
        $wave['dir_deg'] = isset($cur['wave_direction']) ? (float) $cur['wave_direction'] : null;
        $wave['period_s'] = isset($cur['wave_period']) ? (float) $cur['wave_period'] : null;
        $wave['confidence'] = $fresh ? 0.82 : 0.5;

        if ($wave['height_m'] !== null) {
            $seaState = seaStateFromWave((float) $wave['height_m']);
        }

        $sourceMeta['openmeteo_marine'] = [
            'ok' => true,
            'observed_at_utc' => $obsTs ? gmdate('c', $obsTs) : null,
            'fresh' => $fresh,
        ];
    } else {
        $errors[] = 'Open-Meteo marine missing current block';
        $sourceMeta['openmeteo_marine'] = ['ok' => false, 'error' => 'Missing current block'];
    }
} else {
    $errors[] = 'Open-Meteo marine failed: ' . $marineRes['error'];
    $sourceMeta['openmeteo_marine'] = ['ok' => false, 'error' => $marineRes['error']];
}

if ($sunRes['ok'] === true) {
    $d = $sunRes['data'];
    $results = $d['results'] ?? null;
    if (is_array($results)) {
        $sunrise = (string) ($results['sunrise'] ?? '');
        $sunset = (string) ($results['sunset'] ?? '');
        $sunriseTs = parseTimeUtc($sunrise);
        $sunsetTs = parseTimeUtc($sunset);

        $daylight['sunrise_utc'] = $sunriseTs ? gmdate('c', $sunriseTs) : null;
        $daylight['sunset_utc'] = $sunsetTs ? gmdate('c', $sunsetTs) : null;
        if ($sunriseTs && $sunsetTs) {
            $now = time();
            $daylight['is_day'] = ($now >= $sunriseTs && $now <= $sunsetTs);
        }

        $sourceMeta['sunrise_sunset'] = [
            'ok' => true,
            'fresh' => true,
        ];
    } else {
        $errors[] = 'Sunrise-Sunset missing results block';
        $sourceMeta['sunrise_sunset'] = ['ok' => false, 'error' => 'Missing results block'];
    }
} else {
    $errors[] = 'Sunrise-Sunset failed: ' . $sunRes['error'];
    $sourceMeta['sunrise_sunset'] = ['ok' => false, 'error' => $sunRes['error']];
}

$hasCritical =
    $wind['speed_kts'] !== null &&
    $wind['dir_deg'] !== null &&
    $current['speed_kts'] !== null &&
    $current['dir_deg'] !== null &&
    $wave['height_m'] !== null &&
    $daylight['is_day'] !== null;

if (!$hasCritical) {
    $stalePath = cachePath('weather', $key);
    if (is_file($stalePath)) {
        $raw = file_get_contents($stalePath);
        $stale = json_decode((string) $raw, true);
        if (is_array($stale)) {
            $stale['cached'] = true;
            $stale['cached_stale'] = true;
            $stale['data_fresh'] = false;
            $stale['warning'] = 'Live sources unavailable/insufficient; returning stale cached weather.';
            $stale['source_errors'] = $errors;
            jsonResponse($stale, 200);
        }
    }

    jsonResponse([
        'error' => 'Live weather sources unavailable or insufficient for drift projection.',
        'source_errors' => $errors,
        'source_meta' => $sourceMeta,
    ], 503);
}

if ($visibilityNm === null) {
    $visibilityNm = 8.0;
}
if ($seaState === null) {
    $seaState = 3;
}

$payload = [
    'lat' => $lat,
    'lng' => $lng,
    'timestamp_utc' => gmdate('c'),
    'cached' => false,
    'data_fresh' => true,
    'source_meta' => $sourceMeta,
    'wind' => [
        'speed_kts' => round((float) $wind['speed_kts'], 2),
        'dir_deg' => round((float) $wind['dir_deg'], 1),
        'gust_kts' => $wind['gust_kts'] !== null ? round((float) $wind['gust_kts'], 2) : null,
        'confidence' => round((float) $wind['confidence'], 2),
    ],
    'current' => [
        'speed_kts' => round((float) $current['speed_kts'], 2),
        'dir_deg' => round((float) $current['dir_deg'], 1),
        'confidence' => round((float) $current['confidence'], 2),
    ],
    'wave' => [
        'height_m' => round((float) $wave['height_m'], 2),
        'period_s' => $wave['period_s'] !== null ? round((float) $wave['period_s'], 1) : null,
        'dir_deg' => $wave['dir_deg'] !== null ? round((float) $wave['dir_deg'], 1) : null,
        'confidence' => round((float) $wave['confidence'], 2),
    ],
    'visibility_nm' => round((float) $visibilityNm, 2),
    'sea_state' => (int) $seaState,
    'daylight' => $daylight,
];

cacheWrite('weather', $key, $payload);
jsonResponse($payload);
