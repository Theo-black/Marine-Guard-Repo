<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

function appBasePath(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($dir === '' || $dir === '.') {
        return '';
    }
    return $dir;
}

function appUrl(string $path = ''): string
{
    $base = appBasePath();
    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    $path = '/' . ltrim($path, '/');
    return $base . $path;
}

function supportedRoles(): array
{
    return ['admin', 'planner', 'operator', 'analyst', 'viewer', 'user'];
}

function currentUser(): ?array
{
    return $_SESSION['auth_user'] ?? null;
}

function currentUserId(): ?int
{
    $u = currentUser();
    return $u ? (int) ($u['id'] ?? 0) : null;
}

function currentUserRole(): string
{
    $u = currentUser();
    $role = strtolower((string) ($u['role'] ?? 'user'));
    return in_array($role, supportedRoles(), true) ? $role : 'user';
}

function roleLabel(string $role): string
{
    return match (strtolower($role)) {
        'admin' => 'Administrator',
        'planner' => 'Mission Planner',
        'operator' => 'SAR Operator',
        'analyst' => 'Data Analyst',
        'viewer' => 'Viewer',
        default => 'User',
    };
}

function canAccessPlanner(): bool
{
    return in_array(currentUserRole(), ['admin', 'planner', 'operator', 'analyst', 'user'], true);
}

function mustChangePassword(): bool
{
    return (bool) (currentUser()['force_password_change'] ?? false);
}

function rotateCsrfToken(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        rotateCsrfToken();
    }
    return (string) $_SESSION['csrf_token'];
}

function csrfInput(): string
{
    $token = htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function isValidCsrfToken(?string $token): bool
{
    if (!$token || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

function clearAuthenticatedSession(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function setAuthenticatedUser(array $user): void
{
    session_regenerate_id(true);
    rotateCsrfToken();
    $_SESSION['auth_user'] = [
        'id' => (int) ($user['id'] ?? 0),
        'username' => (string) ($user['username'] ?? ''),
        'role' => (string) ($user['role'] ?? 'user'),
        'force_password_change' => (int) ($user['force_password_change'] ?? 0),
    ];
}

function requireAuth(bool $allowForcedPassword = false): void
{
    if (!currentUser()) {
        header('Location: ' . appUrl('/login.php'));
        exit;
    }

    if (!$allowForcedPassword && mustChangePassword()) {
        header('Location: ' . appUrl('/settings.php?password=required'));
        exit;
    }
}
