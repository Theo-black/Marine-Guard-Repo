<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/user_management.php';

ensureUserManagementSchema();
ensureBootstrapAdmin();

if (currentUser()) {
    header('Location: ' . appUrl('/dashboard.php'));
    exit;
}

$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isValidCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid CSRF token.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Username and password are required.';
        } else {
            $user = findUserByUsername($username);
            if (!$user || !passwordMatches($password, (string) $user['password'])) {
                $error = 'Invalid credentials.';
            } else {
                upgradeLegacyPasswordIfNeeded((int) $user['id'], (string) $user['password'], $password);
                $fresh = findUserById((int) $user['id']) ?: $user;
                setAuthenticatedUser($fresh);
                if (!empty($fresh['force_password_change'])) {
                    header('Location: ' . appUrl('/dashboard.php?password=required'));
                } else {
                    header('Location: ' . appUrl('/index.php'));
                }
                exit;
            }
        }
    }
}

$pageTitle = 'Login';
$minimalHeader = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-shell">
    <form method="post" class="card form-card">
        <h2>Sign in</h2>
        <?= csrfInput() ?>
<?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
        <label>Username <input type="text" name="username" required></label>
        <label>Password <input type="password" name="password" required></label>
        <button type="submit">Login</button>
        <p><a href="<?= htmlspecialchars(appUrl('/register.php')) ?>">Create account</a></p>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php';
