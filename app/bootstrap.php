<?php
// Loaded at the top of every page: config, session, database and helpers.

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('PUBLIC_ROOT', APP_ROOT . DIRECTORY_SEPARATOR . 'public');

$GLOBALS['config'] = require __DIR__ . '/config.php';
date_default_timezone_set('Africa/Lagos');

// Browser security headers: no embedding in other sites' frames, no MIME guessing,
// no full URLs leaked to other sites, and no camera/mic/location access.
if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://checkout.paystack.com; object-src 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');
}

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_name('spreemart_session');
session_start();

require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/cart.php';
require __DIR__ . '/payments.php';
require __DIR__ . '/catalog.php';

/** Shared PDO connection (created on first use). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $c['user'], $c['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(503);
            error_log('SpreeMart DB connection failed: ' . $e->getMessage());
            exit('<!doctype html><meta charset="utf-8"><title>SpreeMart</title>'
                . '<body style="font-family:system-ui;padding:3rem;max-width:40rem;margin:auto">'
                . '<h1>We\'ll be right back</h1><p>The store database is unavailable. '
                . 'If you are the developer: start MySQL and run <code>php database/setup.php</code>.</p>');
        }
    }
    return $pdo;
}
