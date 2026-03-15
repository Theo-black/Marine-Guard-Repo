<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/user_management.php';

ensureUserManagementSchema();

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
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if ($username === '' || $password === '' || $confirm === '') {
            $error = 'All fields are required.';
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) {
            $error = 'Username format is invalid.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif (findUserByUsername($username)) {
            $error = 'Username already exists.';
        } else {
            try {
                createUser($username, $password);
                header('Location: ' . appUrl('/login.php'));
                exit;
            } catch (Throwable $e) {
                $error = 'Unable to create account.';
            }
        }
    }
}

$pageTitle = 'Register';
$minimalHeader = true;
require __DIR__ . '/includes/header.php';
?>
<section class="auth-shell">
    <form method="post" class="card form-card">
        <h2>Create account</h2>
        <?= csrfInput() ?>
<?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
        <label>Username <input type="text" name="username" required></label>
        <label>Password <input type="password" name="password" required></label>
        <label>Confirm password <input type="password" name="password_confirm" required></label>
        <button type="submit">Register</button>
        <p><a href="<?= htmlspecialchars(appUrl('/login.php')) ?>">Back to login</a></p>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php';
