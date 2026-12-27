<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/partials/product-card.php';

$user = current_user();
$models = trade_in_models();
$modelsById = array_column($models, null, 'id');

// The product they're trading up to (optional, from "Trade in and save" links)
$target = null;
if (input('for') !== '') {
    $stmt = db()->prepare('SELECT * FROM products WHERE slug = ?');
    $stmt->execute([input('for')]);
    $target = $stmt->fetch() ?: null;
}

$form = [
    'kind'      => input('kind', 'phone'),
    'model'     => input('model'),
    'storage'   => input('storage'),
    'condition' => input('condition', 'good'),
];
if (!isset(TRADE_IN_KINDS[$form['kind']])) $form['kind'] = 'phone';
$model = $modelsById[(int) $form['model']] ?? null;
if (!$model) {
    foreach ($models as $m) {
        if ($m['kind'] === $form['kind']) { $model = $m; break; }
    }
}
if ($model) $form['kind'] = $model['kind'];
$storages = $model ? trade_in_storages($model) : [];
if ($storages && !in_array($form['storage'], $storages, true)) $form['storage'] = $storages[0];
if (!$storages) $form['storage'] = '';
if (!isset(TRADE_IN_CONDITIONS[$form['condition']])) $form['condition'] = 'good';
$estimate = $model ? trade_in_value($model, $form['storage'], $form['condition']) : 0;

if (is_post()) {
    verify_csrf();
    if (!$user) {
        redirect('login.php', ['next' => url('swap.php', array_filter(['for' => $target['slug'] ?? '']))]);
    }
    $back = array_filter(['for' => $target['slug'] ?? '']);

    if (input('action') === 'cancel') {
        $stmt = db()->prepare("UPDATE trade_ins SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status IN ('pending','approved')");
        $stmt->execute([(int) input('id'), $user['id']]);
        flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Trade-in cancelled.' : 'That trade-in can no longer be cancelled.');
        redirect('swap.php', $back);
    }

    $open = db()->prepare("SELECT COUNT(*) FROM trade_ins WHERE user_id = ? AND status IN ('pending','approved')");
    $open->execute([$user['id']]);
    if (!$model || !isset($modelsById[(int) input('model')])) {
        flash('error', 'Choose the device you’d like to trade in.');
    } elseif ((int) $open->fetchColumn() >= 3) {
        flash('error', 'You already have 3 open trade-ins. Use or cancel one before adding another.');
    } else {
        db()->prepare('INSERT INTO trade_ins (user_id, model_id, model_name, storage, device_condition, estimate) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$user['id'], $model['id'], $model['name'], $form['storage'] ?: null, $form['condition'], $estimate]);
        flash('success', 'Quote saved. We’ll confirm your credit within one business day.');
    }
    redirect('swap.php', $back);
}

$mine = [];
if ($user) {
    $stmt = db()->prepare('SELECT * FROM trade_ins WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $stmt->execute([$user['id']]);
    $mine = $stmt->fetchAll();
}
$targetPrice = $target ? (int) $target['price'] : 0;

$pageTitle = 'Trade in your device';
$activeCategory = 'swap';
require __DIR__ . '/partials/header.php';
?>

<div class="container">
    <div class="page-head swap-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('index.php')) ?>">Home</a><?= icon('chevron-right') ?><span>Swap</span></nav>
        <h1>Trade in. Trade up.</h1>
        <p>Tell us about your old device and get a quote straight away. Once we confirm it, the credit comes off your next order, and you hand the device to our rider when it arrives.</p>
    </div>

    <form method="post" class="swap-layout" data-swap
          data-models="<?= e(json_encode(array_map(fn ($m) => [
              'id' => (int) $m['id'], 'kind' => $m['kind'], 'name' => $m['name'],
              'storages' => trade_in_storages($m), 'base' => (int) $m['base_value'],
          ], $models))) ?>"
          data-conditions="<?= e(json_encode(array_map(fn ($c) => $c[2], TRADE_IN_CONDITIONS))) ?>"
          data-target-price="<?= $targetPrice ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="for" value="<?= e($target['slug'] ?? '') ?>">

        <div class="stack">
            <section class="card checkout-card">
                <h2 class="step-title">Your device</h2>
                <fieldset class="variant-group">
                    <legend>Type</legend>
                    <div class="option-pills">
                        <?php foreach (TRADE_IN_KINDS as $kind => $label): ?>
                            <label class="option-pill option-radio">
                                <input type="radio" name="kind" value="<?= e($kind) ?>" <?= $form['kind'] === $kind ? 'checked' : '' ?>>
                                <strong><?= e($label) ?></strong>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="field">
                    <label for="model">Model</label>
                    <select class="select" id="model" name="model" data-swap-model>
                        <?php foreach (TRADE_IN_KINDS as $kind => $label): ?>
                            <optgroup label="<?= e($label) ?>s" data-kind="<?= e($kind) ?>">
                                <?php foreach ($models as $m): if ($m['kind'] !== $kind) continue; ?>
                                    <option value="<?= (int) $m['id'] ?>" <?= $model && (int) $model['id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint">Don’t see yours? Choose the closest model and tell our team when they call.</span>
                </div>

                <fieldset class="variant-group" data-swap-storage-group <?= $storages ? '' : 'hidden' ?>>
                    <legend>Storage</legend>
                    <div class="option-pills" data-swap-storages>
                        <?php foreach ($storages as $st): ?>
                            <label class="option-pill option-radio">
                                <input type="radio" name="storage" value="<?= e($st) ?>" <?= $form['storage'] === $st ? 'checked' : '' ?>>
                                <strong><?= e($st) ?></strong>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </section>

            <section class="card checkout-card">
                <h2 class="step-title">Its condition</h2>
                <div class="radio-cards condition-cards">
                    <?php foreach (TRADE_IN_CONDITIONS as $key => [$label, $desc]): ?>
                        <label class="radio-card">
                            <input type="radio" name="condition" value="<?= e($key) ?>" <?= $form['condition'] === $key ? 'checked' : '' ?>>
                            <span><strong><?= e($label) ?></strong><span><?= e($desc) ?></span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="hint">Be honest here: we check the device when we collect it, and the credit changes if it doesn’t match.</p>
            </section>
        </div>

        <aside class="card summary swap-quote">
            <h2>Your quote</h2>
            <div class="quote-figure">
                <strong data-swap-estimate><?= money($estimate) ?></strong>
                <span data-swap-summary><?= e(($model['name'] ?? '') . ($form['storage'] ? ' · ' . $form['storage'] : '') . ' · ' . TRADE_IN_CONDITIONS[$form['condition']][0]) ?></span>
            </div>
            <noscript><button class="btn btn-ghost btn-block btn-sm" type="submit" formmethod="get">Update quote</button></noscript>

            <?php if ($target): ?>
                <div class="divider"></div>
                <div class="mini-line">
                    <img src="<?= e(image_url($target['image'])) ?>" alt="">
                    <div><strong><?= e($target['name']) ?></strong><span>From <?= money($targetPrice) ?></span></div>
                </div>
                <div class="sum-row"><span>After trade-in</span><strong data-swap-after><?= money(max(0, $targetPrice - $estimate)) ?></strong></div>
            <?php endif; ?>

            <button class="btn btn-primary btn-block btn-lg" type="submit" name="action" value="quote">
                <?= $user ? 'Save my quote' : 'Sign in to save my quote' ?>
            </button>
            <ol class="how-steps">
                <li><strong>Save your quote.</strong> It takes a minute.</li>
                <li><strong>We confirm it</strong> within one business day.</li>
                <li><strong>Use the credit at checkout</strong>, then hand over your device on delivery.</li>
            </ol>
        </aside>
    </form>

    <?php if ($mine): ?>
    <section class="section" style="padding-inline:0">
        <div class="section-head"><div><h2>Your trade-ins</h2></div></div>
        <div class="card table-card">
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Device</th><th>Condition</th><th>Credit</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($mine as $t): ?>
                        <tr>
                            <td><strong><?= e($t['model_name']) ?></strong><?= $t['storage'] ? '<br><span class="hint">' . e($t['storage']) . '</span>' : '' ?></td>
                            <td><?= e(TRADE_IN_CONDITIONS[$t['device_condition']][0] ?? '') ?></td>
                            <td>
                                <strong><?= money((int) ($t['offer'] ?? $t['estimate'])) ?></strong>
                                <?php if ($t['offer'] === null): ?><br><span class="hint">Estimate</span><?php endif; ?>
                                <?php if ($t['admin_note']): ?><br><span class="hint"><?= e($t['admin_note']) ?></span><?php endif; ?>
                            </td>
                            <td>
                                <?= trade_in_pill($t['status']) ?>
                                <?php if ($t['status'] === 'applied' && $t['order_id']): ?><br><a class="link" href="<?= e(url('order.php', ['id' => $t['order_id']])) ?>">Order #<?= str_pad((string) $t['order_id'], 6, '0', STR_PAD_LEFT) ?></a><?php endif; ?>
                            </td>
                            <td class="row-actions">
                                <?php if ($t['status'] === 'approved'): ?>
                                    <a class="btn btn-sm btn-dark" href="<?= e(url('cart.php')) ?>">Use at checkout</a>
                                <?php endif; ?>
                                <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?>
                                    <form method="post" data-confirm="Cancel this trade-in?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                        <input type="hidden" name="for" value="<?= e($target['slug'] ?? '') ?>">
                                        <button class="btn btn-sm btn-ghost" type="submit">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
