<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';

function ensureUserManagementSchema(): void
{
    $pdo = db();
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'user'");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS full_name VARCHAR(160) NULL");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS force_password_change TINYINT(1) NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL");
    $pdo->exec("UPDATE users SET role = 'user' WHERE role = 'coordinator'");

    $roleCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if (!$roleCol) {
        throw new RuntimeException('users.role column is required');
    }

    if (str_contains(strtolower((string) ($roleCol['Type'] ?? '')), 'enum(')) {
        $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL DEFAULT 'user'");
    }
}

function passwordMatches(string $plain, string $stored): bool
{
    if (password_verify($plain, $stored)) {
        return true;
    }

    if (preg_match('/^[a-f0-9]{32}$/', $stored)) {
        return hash_equals($stored, md5($plain));
    }
    if (preg_match('/^[a-f0-9]{40}$/', $stored)) {
        return hash_equals($stored, sha1($plain));
    }
    if (preg_match('/^[a-f0-9]{64}$/', $stored)) {
        return hash_equals($stored, hash('sha256', $plain));
    }

    return hash_equals($stored, $plain);
}

function upgradeLegacyPasswordIfNeeded(int $userId, string $storedHash, string $plain): bool
{
    if (password_get_info($storedHash)['algo'] !== null) {
        return false;
    }

    $hash = password_hash($plain, PASSWORD_DEFAULT);
    $stmt = db()->prepare('UPDATE users SET password = :password, password_changed_at = NOW() WHERE id = :id');
    $stmt->execute([':password' => $hash, ':id' => $userId]);
    return true;
}

function findUserByUsername(string $username): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function findUserById(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function createUser(string $username, string $password): int
{
    $stmt = db()->prepare('INSERT INTO users (username, password, role, force_password_change, password_changed_at) VALUES (:username, :password, :role, 0, NOW())');
    $stmt->execute([
        ':username' => $username,
        ':password' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => 'user',
    ]);
    return (int) db()->lastInsertId();
}

function createManagedUser(string $username, string $password, string $role, bool $force = false): int
{
    $role = in_array($role, supportedRoles(), true) ? $role : 'user';
    $stmt = db()->prepare('INSERT INTO users (username, password, role, force_password_change, password_changed_at) VALUES (:username, :password, :role, :force, NOW())');
    $stmt->execute([
        ':username' => $username,
        ':password' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => $role,
        ':force' => $force ? 1 : 0,
    ]);
    return (int) db()->lastInsertId();
}

function updateOwnPassword(int $userId, string $newPassword): void
{
    $stmt = db()->prepare('UPDATE users SET password = :password, force_password_change = 0, password_changed_at = NOW() WHERE id = :id');
    $stmt->execute([
        ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
        ':id' => $userId,
    ]);
}

function adminUpdateManagedUser(int $userId, ?string $newPassword, string $role, bool $force): void
{
    $role = in_array($role, supportedRoles(), true) ? $role : 'user';
    if ($newPassword !== null && $newPassword !== '') {
        $stmt = db()->prepare('UPDATE users SET password = :password, role = :role, force_password_change = :force, password_changed_at = NOW() WHERE id = :id');
        $stmt->execute([
            ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':role' => $role,
            ':force' => $force ? 1 : 0,
            ':id' => $userId,
        ]);
        return;
    }

    $stmt = db()->prepare('UPDATE users SET role = :role, force_password_change = :force WHERE id = :id');
    $stmt->execute([
        ':role' => $role,
        ':force' => $force ? 1 : 0,
        ':id' => $userId,
    ]);
}

function ensureBootstrapAdmin(): void
{
    $username = getenv('BOOTSTRAP_ADMIN_USERNAME') ?: getenv('ADMIN_USERNAME') ?: null;
    $password = getenv('BOOTSTRAP_ADMIN_PASSWORD') ?: getenv('ADMIN_PASSWORD') ?: null;
    $fullName = getenv('BOOTSTRAP_ADMIN_FULL_NAME') ?: getenv('ADMIN_FULL_NAME') ?: null;
    $force = filter_var(getenv('BOOTSTRAP_ADMIN_FORCE_PASSWORD_CHANGE') ?: getenv('ADMIN_FORCE_PASSWORD_CHANGE') ?: '0', FILTER_VALIDATE_BOOLEAN);

    if (!$username || !$password) {
        return;
    }

    $pdo = db();
    $adminCount = (int) ($pdo->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'")->fetch()['c'] ?? 0);
    if ($adminCount > 0) {
        return;
    }

    $existing = findUserByUsername($username);
    if ($existing) {
        $stmt = $pdo->prepare('UPDATE users SET role = :role, full_name = :full_name, force_password_change = :force WHERE id = :id');
        $stmt->execute([
            ':role' => 'admin',
            ':full_name' => $fullName,
            ':force' => $force ? 1 : 0,
            ':id' => (int) $existing['id'],
        ]);
        return;
    }

    $stmt = $pdo->prepare('INSERT INTO users (username, full_name, password, role, force_password_change, password_changed_at) VALUES (:username, :full_name, :password, :role, :force, NOW())');
    $stmt->execute([
        ':username' => $username,
        ':full_name' => $fullName,
        ':password' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => 'admin',
        ':force' => $force ? 1 : 0,
    ]);
}