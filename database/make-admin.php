<?php
// Gives an existing account access to the admin dashboard.
// Usage:  php database/make-admin.php you@example.com

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$email = $argv[1] ?? '';
if ($email === '') {
    exit("Usage: php database/make-admin.php you@example.com\n");
}

$c = (require __DIR__ . '/../app/config.php')['db'];
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$stmt = $pdo->prepare("UPDATE users SET role = 'admin' WHERE email = ?");
$stmt->execute([strtolower(trim($email))]);

echo $stmt->rowCount()
    ? "$email is now an admin.\n"
    : "No account found for $email (register on the site first).\n";
