<?php
declare(strict_types=1);

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT id, name, email, phone, role FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function login_user(int $userId): void
{
    session_regenerate_id(true); // prevent session fixation
    $_SESSION['user_id'] = $userId;
}

function logout_user(): void
{
    $cart = $_SESSION['cart'] ?? [];
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['cart'] = $cart; // keep the guest's cart
}

/** Send guests to the login page, then back here afterwards. */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please sign in to continue.');
        redirect('login.php', ['next' => $_SERVER['REQUEST_URI'] ?? '']);
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Admins only.');
    }
    return $user;
}

// ---- Sign-in throttling: 5 wrong passwords per account, or 30 per network, in 15 minutes
const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_MAX_PER_EMAIL = 5;
const LOGIN_MAX_PER_IP = 30;

function login_locked(string $email, string $ip): bool
{
    // Times use the database clock, so PHP and MySQL time zones can't disagree
    $stmt = db()->prepare('SELECT
        (SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL ? MINUTE),
        (SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL ? MINUTE)');
    $stmt->execute([$email, LOGIN_WINDOW_MINUTES, $ip, LOGIN_WINDOW_MINUTES]);
    [$byEmail, $byIp] = $stmt->fetch(PDO::FETCH_NUM);
    return $byEmail >= LOGIN_MAX_PER_EMAIL || $byIp >= LOGIN_MAX_PER_IP;
}

function record_failed_login(string $email, string $ip): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([mb_substr($email, 0, 190), $ip]);
    // Keep the table small
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

function clear_failed_logins(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
}

/** Only allow redirects back to this site. */
function safe_next(string $next): string
{
    return (str_starts_with($next, '/') && !str_starts_with($next, '//')) ? $next : url('index.php');
}
