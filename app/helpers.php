<?php
declare(strict_types=1);

function config(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

/** Escape for HTML output. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format US cents: 1499 -> $14.99 */
function money(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

/** Parse a dollar amount typed by a person ("14.99", "$1,299") into cents, or null if invalid. */
function parse_dollars(string $value): ?int
{
    $value = str_replace(['$', ',', ' '], '', $value);
    return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value) ? (int) round((float) $value * 100) : null;
}

/** Cents to an editable dollar string: 1499 -> "14.99" */
function cents_to_input(?int $cents): string
{
    return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
}

function discount_percent(array $product): int
{
    $old = (int) ($product['old_price'] ?? 0);
    $price = (int) $product['price'];
    return ($old > $price) ? (int) round(($old - $price) / $old * 100) : 0;
}

/**
 * URL path of the public/ folder, so links work whether the site is served at
 * "/" (php -S) or in a sub-folder like "/spreemart/public" (XAMPP htdocs).
 */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $public = str_replace('\\', '/', (string) realpath(PUBLIC_ROOT));
        $relative = substr($script, strlen($public));              // e.g. "/admin/index.php"
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $base = rtrim(substr($scriptName, 0, strlen($scriptName) - strlen($relative)), '/');
    }
    return $base;
}

function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

/** URL for a stored image path, with a fallback placeholder. */
function image_url(?string $path): string
{
    return url($path ?: 'assets/img/placeholder.svg');
}

function redirect(string $path, array $query = []): void
{
    header('Location: ' . url($path, $query));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

// ---------------------------------------------------------------- flash messages

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Call at the start of every POST handler. */
function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

// ---------------------------------------------------------------- misc

function slugify(string $text): string
{
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return $text !== '' ? $text : 'item';
}

function categories(): array
{
    static $cats = null;
    return $cats ??= db()->query('SELECT * FROM categories ORDER BY sort_order, name')->fetchAll();
}

function status_label(string $status): string
{
    return ucfirst($status);
}

/** Flash sales reset every midnight (Lagos time). */
function flash_ends_at(): string
{
    return (new DateTimeImmutable('tomorrow'))->format(DATE_ATOM);
}

function countdown_html(): string
{
    return '<span class="countdown" data-countdown="' . e(flash_ends_at()) . '" aria-label="Time left">'
        . '<span class="seg">00</span>:<span class="seg">00</span>:<span class="seg">00</span></span>';
}
