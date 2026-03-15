<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function requireApiUser(): array
{
    requireAuth();
    $u = currentUser();
    if (!$u) {
        jsonResponse(['error' => 'Unauthorized'], 401);
    }
    return $u;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        jsonResponse(['error' => 'Invalid JSON payload'], 422);
    }
    return $data;
}

function cachePath(string $namespace, string $key): string
{
    $base = __DIR__ . '/../storage/cache/' . $namespace;
    if (!is_dir($base)) {
        mkdir($base, 0775, true);
    }
    return $base . '/' . sha1($key) . '.json';
}

function cacheRead(string $namespace, string $key, int $ttl): ?array
{
    $path = cachePath($namespace, $key);
    if (!is_file($path)) {
        return null;
    }
    if ((time() - filemtime($path)) > $ttl) {
        return null;
    }
    $raw = file_get_contents($path);
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : null;
}

function cacheWrite(string $namespace, string $key, array $payload): void
{
    $path = cachePath($namespace, $key);
    file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}