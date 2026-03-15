<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/user_management.php';
require_once __DIR__ . '/includes/mission_schema.php';
require_once __DIR__ . '/includes/preferences_schema.php';
require_once __DIR__ . '/includes/theme.php';

requireAuth(true);
ensureMissionPlanningSchema();
ensureUserManagementSchema();
ensurePreferencesSchema();

$notice = [];
$error = [];
$uid = (int) (currentUser()['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isValidCsrfToken($_POST['csrf_token'] ?? null)) {
        $error[] = 'Invalid CSRF token.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'change_own_password') {
            $current = (string) ($_POST['current_password'] ?? '');
            $next = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['new_password_confirm'] ?? '');
            $user = findUserById($uid);

            if (!$user || !passwordMatches($current, (string) $user['password'])) {
                $error[] = 'Current password is incorrect.';
            } elseif ($next === '' || strlen($next) < 8) {
                $error[] = 'New password must be at least 8 characters.';
            } elseif ($next !== $confirm) {
                $error[] = 'Password confirmation mismatch.';
            } else {
                updateOwnPassword($uid, $next);
                $fresh = findUserById($uid);
                if ($fresh) {
                    setAuthenticatedUser($fresh);
                }
                $notice[] = 'Password updated.';
            }
        }

        if ($action === 'save_theme') {
            $themeName = strtolower((string) ($_POST['theme_name'] ?? 'storm'));
            $theme = ['name' => $themeName, 'custom' => []];
            if ($themeName === 'custom') {
                $theme['custom'] = [
                    'bg_overlay_top' => (string) ($_POST['bg_overlay_top'] ?? ''),
                    'bg_overlay_bottom' => (string) ($_POST['bg_overlay_bottom'] ?? ''),
                    'header_bg' => (string) ($_POST['header_bg'] ?? ''),
                    'card_bg' => (string) ($_POST['card_bg'] ?? ''),
                    'line' => (string) ($_POST['line'] ?? ''),
                    'text' => (string) ($_POST['text'] ?? ''),
                    'accent' => (string) ($_POST['accent'] ?? ''),
                ];
            }
            saveUserThemePreference($uid, $theme);
            $notice[] = 'Theme updated.';
        }

        if ($action === 'admin_create_user' && currentUserRole() === 'admin') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');
            $role = (string) ($_POST['role'] ?? 'user');
            $force = !empty($_POST['force_password_change']);

            if (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) {
                $error[] = 'Invalid username format.';
            } elseif ($password === '' || strlen($password) < 8) {
                $error[] = 'Password must be at least 8 characters.';
            } elseif ($password !== $confirm) {
                $error[] = 'Password confirmation mismatch.';
            } else {
                try {
                    createManagedUser($username, $password, $role, $force);
                    $notice[] = 'User created.';
                } catch (Throwable $e) {
                    $error[] = 'Unable to create user.';
                }
            }
        }

        if ($action === 'admin_manage_user' && currentUserRole() === 'admin') {
            $targetId = (int) ($_POST['managed_user_id'] ?? 0);
            $role = (string) ($_POST['managed_role'] ?? 'user');
            $force = !empty($_POST['managed_force_password_change']);
            $newPass = (string) ($_POST['managed_password'] ?? '');

            if ($targetId === $uid) {
                $error[] = 'You cannot edit your own account with this form.';
            } elseif ($newPass !== '' && strlen($newPass) < 8) {
                $error[] = 'Managed password must be at least 8 characters.';
            } else {
                adminUpdateManagedUser($targetId, $newPass === '' ? null : $newPass, $role, $force);
                $notice[] = 'User updated.';
            }
        }
    }
}

$users = [];
if (currentUserRole() === 'admin') {
    $users = db()->query('SELECT id, username, role, force_password_change FROM users ORDER BY username')->fetchAll();
}

$themeConfig = loadUserThemePreference($uid);
$themePalette = resolveThemePalette($themeConfig);
$passwordRequired = (string) ($_GET['password'] ?? '') === 'required';
$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
?>
<section class="grid cards-2">
    <article class="card">
        <h3>Change Your Password</h3>
<?php if ($passwordRequired): ?><p class="warning">Password reset required before continuing operations.</p><?php endif; ?>
<?php foreach ($notice as $n): ?><p class="ok"><?= htmlspecialchars($n) ?></p><?php endforeach; ?>
<?php foreach ($error as $e): ?><p class="error"><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
        <form method="post">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="change_own_password">
            <label>Current password <input type="password" name="current_password" required></label>
            <label>New password <input type="password" name="new_password" required></label>
            <label>Confirm new password <input type="password" name="new_password_confirm" required></label>
            <button type="submit">Update Password</button>
        </form>
    </article>

    <article class="card">
        <h3>Theme & Appearance</h3>
        <form method="post">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="save_theme">
            <label>Theme preset
                <select name="theme_name">
                    <option value="storm" <?= $themeConfig['name'] === 'storm' ? 'selected' : '' ?>>Storm (Recommended)</option>
                    <option value="sea_night" <?= $themeConfig['name'] === 'sea_night' ? 'selected' : '' ?>>Sea Night</option>
                    <option value="sandbar" <?= $themeConfig['name'] === 'sandbar' ? 'selected' : '' ?>>Sandbar</option>
                    <option value="custom" <?= $themeConfig['name'] === 'custom' ? 'selected' : '' ?>>Custom</option>
                </select>
            </label>
            <div class="theme-grid">
                <label>Overlay Top <input type="color" name="bg_overlay_top" value="<?= htmlspecialchars($themePalette['bg_overlay_top']) ?>"></label>
                <label>Overlay Bottom <input type="color" name="bg_overlay_bottom" value="<?= htmlspecialchars($themePalette['bg_overlay_bottom']) ?>"></label>
                <label>Header <input type="color" name="header_bg" value="<?= htmlspecialchars($themePalette['header_bg']) ?>"></label>
                <label>Card <input type="color" name="card_bg" value="<?= htmlspecialchars($themePalette['card_bg']) ?>"></label>
                <label>Border <input type="color" name="line" value="<?= htmlspecialchars($themePalette['line']) ?>"></label>
                <label>Text <input type="color" name="text" value="<?= htmlspecialchars($themePalette['text']) ?>"></label>
                <label>Accent <input type="color" name="accent" value="<?= htmlspecialchars($themePalette['accent']) ?>"></label>
            </div>
            <button type="submit">Save Theme</button>
        </form>
    </article>

<?php if (currentUserRole() === 'admin'): ?>
    <article class="card">
        <h3>Create User (Admin)</h3>
        <form method="post">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="admin_create_user">
            <label>Username <input name="username" required></label>
            <label>Password <input type="password" name="password" required></label>
            <label>Confirm <input type="password" name="password_confirm" required></label>
            <label>Role
                <select name="role"><option value="admin">admin</option><option value="user">user</option></select>
            </label>
            <label><input type="checkbox" name="force_password_change" value="1"> Force password change</label>
            <button type="submit">Create User</button>
        </form>
    </article>

    <article class="card">
        <h3>Manage User</h3>
        <form method="post">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="admin_manage_user">
            <label>User
                <select name="managed_user_id">
<?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"><?= htmlspecialchars($u['username']) ?> (<?= htmlspecialchars($u['role']) ?>)</option>
<?php endforeach; ?>
                </select>
            </label>
            <label>New password (optional) <input type="password" name="managed_password"></label>
            <label>Role
                <select name="managed_role"><option value="admin">admin</option><option value="user">user</option></select>
            </label>
            <label><input type="checkbox" name="managed_force_password_change" value="1"> Force password change</label>
            <button type="submit">Apply</button>
        </form>
    </article>
<?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php';
