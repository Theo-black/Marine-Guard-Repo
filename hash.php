<?php
// Utility for password hash generation
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
$pwd = $_GET['password'] ?? ($argv[1] ?? '');
if ($pwd === '') {
    echo "Usage: /hash.php?password=YourPass or php hash.php YourPass\n";
    exit;
}
echo password_hash((string) $pwd, PASSWORD_DEFAULT) . PHP_EOL;