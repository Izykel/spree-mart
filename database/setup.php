<?php
// Creates (or resets) the SpreeMart database with demo products.
// Usage:  php database/setup.php
// WARNING: drops and recreates all SpreeMart tables.

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$c = (require __DIR__ . '/../app/config.php')['db'];
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$sql = file_get_contents(__DIR__ . '/schema.sql');
$sql = str_replace('spreemart', $c['name'], $sql); // honour a custom DB_NAME
$pdo->exec($sql);

// Later changes (options, gift finder, trade-ins…) live in migrations, applied in date order
foreach (glob(__DIR__ . '/migrations/*.sql') ?: [] as $file) {
    $pdo->exec(file_get_contents($file));
    echo 'Applied ' . basename($file) . "\n";
}

echo "Database '{$c['name']}' is ready with demo products.\n";
echo "Next: register an account, then run  php database/make-admin.php you@example.com\n";
