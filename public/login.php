<?php
require __DIR__ . '/../app/bootstrap.php';

$next = safe_next(input('next'));
if (current_user()) {
    header('Location: ' . $next);
    exit;
}

$email = strtolower(input('email'));
$error = '';

if (is_post()) {
    verify_csrf();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($email === '' || input('password') === '') {
        $error = 'Enter your email and password.';
    } elseif (login_locked($email, $ip)) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        // Same message either way so attackers can't discover which emails exist
        if (!$row || !password_verify($_POST['password'], $row['password_hash'])) {
            record_failed_login($email, $ip);
            $error = 'That email and password don’t match.';
        } else {
            clear_failed_logins($email);
            login_user((int) $row['id']);
            flash('success', 'Welcome back!');
            header('Location: ' . $next);
            exit;
        }
    }
}

$pageTitle = 'Sign in';
require __DIR__ . '/partials/header.php';
?>

<div class="auth-wrap">
    <?php require __DIR__ . '/partials/auth-art.php'; ?>
    <div class="auth-panel">
        <div class="auth-card">
            <h1>Sign in</h1>
            <p>Good to see you again.</p>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="next" value="<?= e(input('next')) ?>">
                <?php if ($error): ?><div class="alert alert-error"><?= icon('x', 'icon icon-sm') ?> <?= e($error) ?></div><?php endif; ?>
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary btn-lg btn-block" type="submit">Sign in</button>
            </form>
            <p class="auth-foot">New to SpreeMart? <a class="link" href="<?= e(url('register.php', array_filter(['next' => input('next')]))) ?>">Create an account</a></p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
