<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$editId = (int) input('edit');
$editing = null;
if ($editId) {
    $stmt = db()->prepare('SELECT * FROM bank_accounts WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch() ?: null;
}

$form = [
    'bank_name'      => input('bank_name', $editing['bank_name'] ?? ''),
    'account_name'   => input('account_name', $editing['account_name'] ?? ''),
    'account_number' => input('account_number', $editing['account_number'] ?? ''),
    'details'        => input('details', $editing['details'] ?? ''),
];
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $id = (int) input('id');

    if ($action === 'toggle') {
        db()->prepare('UPDATE bank_accounts SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        flash('success', 'Bank account updated.');
        redirect('admin/banks.php');
    }
    if ($action === 'delete') {
        db()->prepare('DELETE FROM bank_accounts WHERE id = ?')->execute([$id]);
        flash('success', 'Bank account removed.');
        redirect('admin/banks.php');
    }

    // Add or save
    if (mb_strlen($form['bank_name']) < 2 || mb_strlen($form['bank_name']) > 120) $errors['bank_name'] = 'Enter the bank’s name.';
    if (mb_strlen($form['account_name']) < 2 || mb_strlen($form['account_name']) > 160) $errors['account_name'] = 'Enter the name on the account.';
    if (!preg_match('/^[A-Za-z0-9 -]{4,40}$/', $form['account_number'])) $errors['account_number'] = 'Use 4–40 letters, digits, spaces or dashes (account number or IBAN).';
    if (mb_strlen($form['details']) > 255) $errors['details'] = 'Keep this under 255 characters.';

    if (!$errors) {
        $values = [$form['bank_name'], $form['account_name'], strtoupper($form['account_number']), $form['details'] ?: null];
        if ($action === 'save' && $id) {
            db()->prepare('UPDATE bank_accounts SET bank_name = ?, account_name = ?, account_number = ?, details = ? WHERE id = ?')
                ->execute([...$values, $id]);
            flash('success', 'Bank account saved.');
        } else {
            db()->prepare('INSERT INTO bank_accounts (bank_name, account_name, account_number, details) VALUES (?, ?, ?, ?)')
                ->execute($values);
            flash('success', 'Bank account added. Customers can now pay into it.');
        }
        redirect('admin/banks.php');
    }
    $editing = $id ? ['id' => $id] : null;
}

$accounts = db()->query('SELECT * FROM bank_accounts ORDER BY is_active DESC, id DESC')->fetchAll();

$field = function (string $name, string $label, string $extra = '') use ($form, $errors) {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '"><label for="' . $name . '">' . e($label) . '</label>'
        . '<input class="input" type="text" id="' . $name . '" name="' . $name . '" value="' . e($form[$name]) . '" ' . $extra . '>'
        . ($err ? '<span class="field-error">' . e($err) . '</span>' : '') . '</div>';
};

$pageTitle = 'Admin · Bank accounts';
$adminPage = 'banks';
require __DIR__ . '/../partials/header.php';
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head">
            <div><span class="eyebrow">Admin</span><h1>Bank accounts</h1>
                <p class="muted">Customers who choose bank transfer see every active account below, with their order number to use as the reference.</p></div>
        </div>

        <div class="card table-card">
            <?php if (!$accounts): ?>
                <div class="empty"><div class="empty-icon"><?= icon('bank') ?></div><h3>No bank accounts yet</h3>
                    <p>Add one below to switch on bank transfer at checkout.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Bank</th><th>Account</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <tr>
                            <td><strong><?= e($a['bank_name']) ?></strong><?php if ($a['details']): ?><div class="hint"><?= e($a['details']) ?></div><?php endif; ?></td>
                            <td><strong class="mono"><?= e($a['account_number']) ?></strong><div class="hint"><?= e($a['account_name']) ?></div></td>
                            <td><span class="pill <?= $a['is_active'] ? 'pill-ok' : 'pill-muted' ?>"><?= $a['is_active'] ? 'Active' : 'Paused' ?></span></td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/banks.php', ['edit' => $a['id']])) ?>#bank-form"><?= icon('edit', 'icon icon-sm') ?> Edit</a>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit"><?= $a['is_active'] ? 'Pause' : 'Activate' ?></button>
                                    </form>
                                    <form method="post" data-confirm="Remove <?= e($a['bank_name']) ?> <?= e($a['account_number']) ?>? Customers will no longer see it.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                        <button class="btn btn-danger btn-sm" type="submit" aria-label="Remove"><?= icon('trash', 'icon icon-sm') ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <form method="post" class="card checkout-card" id="bank-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editing ? 'save' : 'add' ?>">
            <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
            <h2 class="step-title"><span class="step-num"><?= icon($editing ? 'edit' : 'plus', 'icon icon-sm') ?></span> <?= $editing ? 'Edit bank account' : 'Add a bank account' ?></h2>
            <div class="form-grid">
                <?= $field('bank_name', 'Bank name', 'placeholder="e.g. Chase Bank" required') ?>
                <?= $field('account_name', 'Account name', 'placeholder="e.g. SpreeMart Ltd" required') ?>
                <?= $field('account_number', 'Account number or IBAN', 'inputmode="text" autocomplete="off" required') ?>
                <?= $field('details', 'Other details (optional)', 'placeholder="e.g. Routing 021000021 · SWIFT CHASUS33 · USD"') ?>
            </div>
            <div class="buy-row">
                <?php if ($editing): ?><a class="btn btn-ghost" href="<?= e(url('admin/banks.php')) ?>">Cancel</a><?php endif; ?>
                <button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add bank account' ?></button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
