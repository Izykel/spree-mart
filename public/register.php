<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$form = [
    'name'  => input('name'),
    'email' => strtolower(input('email')),
    'phone' => input('phone'),
];
$errors = [];

if (is_post()) {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (mb_strlen($form['name']) < 2) $errors['name'] = 'Enter your full name.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!preg_match('/^\+?[0-9 ]{10,15}$/', $form['phone'])) $errors['phone'] = 'Enter a valid phone number, e.g. 0803 123 4567.';
    if (!is_string($password) || strlen($password) < 8) $errors['password'] = 'Use at least 8 characters.';
    elseif ($password !== $confirm) $errors['confirm_password'] = 'Passwords don’t match.';

    if (!isset($errors['email'])) {
        $exists = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([$form['email']]);
        if ($exists->fetchColumn()) {
            $errors['email'] = 'An account with this email already exists. Try signing in.';
        }
    }

    if (!$errors) {
        db()->prepare('INSERT INTO users (name, email, phone, password_hash) VALUES (?, ?, ?, ?)')
            ->execute([$form['name'], $form['email'], $form['phone'], password_hash($password, PASSWORD_DEFAULT)]);
        login_user((int) db()->lastInsertId());
        flash('success', 'Welcome to SpreeMart, ' . strtok($form['name'], ' ') . '!');
        header('Location: ' . safe_next(input('next')));
        exit;
    }
}

$field = function (string $name, string $label, string $type, string $extra = '') use ($form, $errors) {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '"><label for="' . $name . '">' . e($label) . '</label>'
        . '<input class="input" type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . e($form[$name] ?? '') . '" ' . $extra . '>'
        . ($err ? '<span class="field-error">' . e($err) . '</span>' : '') . '</div>';
};

$pageTitle = 'Create account';
require __DIR__ . '/partials/header.php';
?>

<div class="auth-wrap">
    <?php require __DIR__ . '/partials/auth-art.php'; ?>
    <div class="auth-panel">
        <div class="auth-card">
            <h1>Create your account</h1>
            <p>It takes less than a minute.</p>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="next" value="<?= e(input('next')) ?>">
                <?= $field('name', 'Full name', 'text', 'autocomplete="name" required autofocus') ?>
                <?= $field('email', 'Email', 'email', 'autocomplete="email" required') ?>
                <?= $field('phone', 'Phone number', 'tel', 'autocomplete="tel" placeholder="0803 123 4567" required') ?>
                <div class="form-grid">
                    <?= $field('password', 'Password', 'password', 'autocomplete="new-password" required') ?>
                    <?= $field('confirm_password', 'Confirm password', 'password', 'autocomplete="new-password" required') ?>
                </div>
                <span class="hint" style="margin-top:-8px">At least 8 characters.</span>
                <button class="btn btn-primary btn-lg btn-block" type="submit">Create account</button>
            </form>
            <p class="auth-foot">Already have an account? <a class="link" href="<?= e(url('login.php')) ?>">Sign in</a></p>
            <p class="legal">By continuing you agree to SpreeMart’s Terms and Privacy Policy.</p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
