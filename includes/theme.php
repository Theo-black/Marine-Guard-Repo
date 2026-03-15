<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function themeDefaults(): array
{
    return [
        'name' => 'storm',
        'custom' => [],
    ];
}

function themePresets(): array
{
    return [
        'storm' => [
            'bg_overlay_top' => '#0a1a25',
            'bg_overlay_bottom' => '#0f2a35',
            'header_bg' => '#0e2433',
            'card_bg' => '#132d40',
            'line' => '#31526a',
            'text' => '#e3f2fb',
            'accent' => '#1fb6a6',
        ],
        'sea_night' => [
            'bg_overlay_top' => '#08111d',
            'bg_overlay_bottom' => '#12263f',
            'header_bg' => '#102035',
            'card_bg' => '#152c47',
            'line' => '#2e4f76',
            'text' => '#dcecff',
            'accent' => '#4ec3ff',
        ],
        'sandbar' => [
            'bg_overlay_top' => '#30261b',
            'bg_overlay_bottom' => '#4a3925',
            'header_bg' => '#3a2c1f',
            'card_bg' => '#4d3a28',
            'line' => '#8d734d',
            'text' => '#fbeedc',
            'accent' => '#f4a646',
        ],
    ];
}

function isHexColor(string $value): bool
{
    return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value);
}

function sanitizeThemeConfig(array $raw): array
{
    $defaults = themeDefaults();
    $presets = themePresets();

    $name = strtolower((string) ($raw['name'] ?? $defaults['name']));
    if (!array_key_exists($name, $presets) && $name !== 'custom') {
        $name = $defaults['name'];
    }

    $custom = [];
    $rawCustom = $raw['custom'] ?? [];
    if (is_array($rawCustom)) {
        foreach (['bg_overlay_top', 'bg_overlay_bottom', 'header_bg', 'card_bg', 'line', 'text', 'accent'] as $key) {
            $value = (string) ($rawCustom[$key] ?? '');
            if (isHexColor($value)) {
                $custom[$key] = strtoupper($value);
            }
        }
    }

    return ['name' => $name, 'custom' => $custom];
}

function loadUserThemePreference(int $userId): array
{
    if ($userId <= 0) {
        return themeDefaults();
    }

    try {
        $stmt = db()->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :uid LIMIT 1');
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return themeDefaults();
        }

        $json = json_decode((string) $row['preferences_json'], true);
        if (!is_array($json)) {
            return themeDefaults();
        }

        $theme = $json['theme'] ?? null;
        if (!is_array($theme)) {
            return themeDefaults();
        }

        return sanitizeThemeConfig($theme);
    } catch (Throwable $e) {
        return themeDefaults();
    }
}

function resolveThemePalette(array $theme): array
{
    $theme = sanitizeThemeConfig($theme);
    $presets = themePresets();
    $base = $presets[$theme['name']] ?? $presets['storm'];
    if ($theme['name'] === 'custom') {
        $base = array_merge($base, $theme['custom']);
    }
    return $base;
}

function saveUserThemePreference(int $userId, array $theme): void
{
    $theme = sanitizeThemeConfig($theme);

    $stmt = db()->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :uid LIMIT 1');
    $stmt->execute([':uid' => $userId]);
    $row = $stmt->fetch();

    $payload = [];
    if ($row && !empty($row['preferences_json'])) {
        $decoded = json_decode((string) $row['preferences_json'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    $payload['theme'] = $theme;

    $upsert = db()->prepare('INSERT INTO user_preferences (user_id, preference_key, preferences_json) VALUES (:uid, :pref_key, :json) ON DUPLICATE KEY UPDATE preferences_json = VALUES(preferences_json), updated_at = CURRENT_TIMESTAMP');
    $upsert->execute([
        ':uid' => $userId,
        ':pref_key' => 'planner',
        ':json' => json_encode($payload, JSON_UNESCAPED_SLASHES),
    ]);
}
