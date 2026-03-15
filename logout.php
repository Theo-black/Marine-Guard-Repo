<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
clearAuthenticatedSession();
session_destroy();
header('Location: ' . appUrl('/login.php'));
exit;
