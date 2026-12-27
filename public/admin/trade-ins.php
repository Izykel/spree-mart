<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$view = input('view') === 'prices' ? 'prices' : 'requests';

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $id = (int) input('id');

    if ($action === 'approve' || $action === 'reject') {
        $offer = parse_dollars(input('offer'));
        $note = mb_substr(input('note'), 0, 255);
        if ($action === 'approve' && (!$offer || $offer > 10000000)) {
            flash('error', 'Enter the credit to offer, up to $100,000.');
        } else {
            $stmt = db()->prepare("UPDATE trade_ins SET status = ?, offer = ?, admin_note = ? WHERE id = ? AND status IN ('pending','approved')");
            $stmt->execute([$action === 'approve' ? 'approved' : 'rejected', $action === 'approve' ? $offer : null, $note !== '' ? $note : null, $id]);
            flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount()
                ? ($action === 'approve' ? 'Credit confirmed. The customer can use it at checkout.' : 'Trade-in declined.')
                : 'That trade-in has already been used or closed.');
        }
    } elseif ($action === 'complete') {
        $stmt = db()->prepare("UPDATE trade_ins SET status = 'completed' WHERE id = ? AND status = 'applied'");
        $stmt->execute([$id]);
        flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Marked as received.' : 'Only a trade-in that’s on an order can be marked as received.');
    } elseif ($action === 'save_model' || $action === 'add_model') {
        $name = mb_substr(input('name'), 0, 120);
        $kind = input('kind');
        $value = parse_dollars(input('base_value'));
        $storages = implode(',', array_filter(array_map('trim', explode(',', input('storage_options')))));
        if (mb_strlen($name) < 2 || !isset(TRADE_IN_KINDS[$kind]) || !$value || $value > 10000000 || mb_strlen($storages) > 120) {
            flash('error', 'Check the model: it needs a name, a type and a value up to $100,000.');
        } elseif ($action === 'add_model') {
            db()->prepare('INSERT INTO trade_in_models (kind, name, storage_options, base_value, sort_order) VALUES (?, ?, ?, ?, (SELECT COALESCE(MAX(m.sort_order), 0) + 1 FROM trade_in_models m))')
                ->execute([$kind, $name, $storages ?: null, $value]);
            flash('success', 'Model added to the trade-in list.');
        } else {
            db()->prepare('UPDATE trade_in_models SET kind = ?, name = ?, storage_options = ?, base_value = ?, is_active = ? WHERE id = ?')
                ->execute([$kind, $name, $storages ?: null, $value, isset($_POST['is_active']) ? 1 : 0, $id]);
            flash('success', 'Model updated.');
        }
    }
    redirect('admin/trade-ins.php', $view === 'prices' ? ['view' => 'prices'] : []);
}

$requests = db()->query("SELECT t.*, u.name AS customer, u.email, u.phone FROM trade_ins t JOIN users u ON u.id = t.user_id
                         ORDER BY FIELD(t.status, 'pending', 'approved', 'applied', 'completed', 'rejected', 'cancelled'), t.id DESC")->fetchAll();
$models = trade_in_models(false);

$pageTitle = 'Admin · Trade-ins';
$adminPage = 'trade-ins';
require __DIR__ . '/../partials/header.php';
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head">
            <div><h1>Trade-ins</h1></div>
            <div class="chip-row">
                <a class="chip<?= $view === 'requests' ? ' chip-on' : '' ?>" href="<?= e(url('admin/trade-ins.php')) ?>">Requests</a>
                <a class="chip<?= $view === 'prices' ? ' chip-on' : '' ?>" href="<?= e(url('admin/trade-ins.php', ['view' => 'prices'])) ?>">Prices we pay</a>
            </div>
        </div>

        <?php if ($view === 'requests'): ?>
            <p class="muted">Call the customer to check the device, then confirm the credit. It comes off their next order, and the rider collects the device on delivery.</p>
            <div class="card table-card">
                <?php if (!$requests): ?>
                    <div class="empty"><div class="empty-icon"><?= icon('swap') ?></div><h3>No trade-ins yet</h3><p>Requests from the Swap page appear here.</p></div>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Customer</th><th>Device</th><th>Quote</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($requests as $t): ?>
                            <tr>
                                <td><strong><?= e($t['customer']) ?></strong><br><span class="hint"><?= e($t['phone']) ?> · <?= e($t['email']) ?></span></td>
                                <td>
                                    <strong><?= e($t['model_name']) ?></strong><?= $t['storage'] ? ' · ' . e($t['storage']) : '' ?><br>
                                    <span class="hint"><?= e(TRADE_IN_CONDITIONS[$t['device_condition']][0] ?? '') ?> · <?= e(date('j M, g:ia', strtotime($t['created_at']))) ?></span>
                                </td>
                                <td>
                                    <strong><?= money((int) ($t['offer'] ?? $t['estimate'])) ?></strong>
                                    <?php if ($t['offer'] !== null && (int) $t['offer'] !== (int) $t['estimate']): ?><br><span class="hint">Estimate <?= money((int) $t['estimate']) ?></span><?php endif; ?>
                                </td>
                                <td>
                                    <?= trade_in_pill($t['status']) ?>
                                    <?php if ($t['order_id']): ?><br><a class="link" href="<?= e(url('order.php', ['id' => $t['order_id']])) ?>">Order #<?= str_pad((string) $t['order_id'], 6, '0', STR_PAD_LEFT) ?></a><?php endif; ?>
                                </td>
                                <td>
                                    <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?>
                                        <form method="post" class="inline-form trade-decide">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                            <label class="sr-only" for="offer-<?= (int) $t['id'] ?>">Credit to offer</label>
                                            <input class="input input-sm" id="offer-<?= (int) $t['id'] ?>" name="offer" inputmode="decimal" value="<?= e(cents_to_input((int) ($t['offer'] ?? $t['estimate']))) ?>">
                                            <label class="sr-only" for="note-<?= (int) $t['id'] ?>">Note for the customer</label>
                                            <input class="input input-sm" id="note-<?= (int) $t['id'] ?>" name="note" maxlength="255" placeholder="Note (optional)" value="<?= e($t['admin_note'] ?? '') ?>">
                                            <button class="btn btn-sm btn-dark" name="action" value="approve"><?= $t['status'] === 'approved' ? 'Update' : 'Confirm' ?></button>
                                            <button class="btn btn-sm btn-ghost" name="action" value="reject">Decline</button>
                                        </form>
                                    <?php elseif ($t['status'] === 'applied'): ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                            <button class="btn btn-sm btn-ghost" name="action" value="complete"><?= icon('check', 'icon icon-sm') ?> Device received</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="hint">Closed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <p class="muted">The value is for a flawless device with the smallest storage. Each storage step up adds 10%. Good pays 85%, Fair 65% and Damaged 30%.</p>
            <div class="card table-card">
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Model</th><th>Type</th><th>Storage options</th><th>Value</th><th>Live</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($models as $m): $fid = 'model-' . (int) $m['id']; ?>
                            <tr>
                                <td><input class="input input-sm" form="<?= $fid ?>" name="name" value="<?= e($m['name']) ?>" aria-label="Model name"></td>
                                <td>
                                    <select class="select input-sm" form="<?= $fid ?>" name="kind" aria-label="Type">
                                        <?php foreach (TRADE_IN_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $m['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input class="input input-sm" form="<?= $fid ?>" name="storage_options" value="<?= e($m['storage_options'] ?? '') ?>" placeholder="256GB,512GB" aria-label="Storage options"></td>
                                <td><input class="input input-sm" form="<?= $fid ?>" name="base_value" inputmode="decimal" value="<?= e(cents_to_input((int) $m['base_value'])) ?>" aria-label="Value in dollars"></td>
                                <td><label class="check"><input type="checkbox" form="<?= $fid ?>" name="is_active" value="1" <?= $m['is_active'] ? 'checked' : '' ?>><span class="sr-only">Offered on the Swap page</span></label></td>
                                <td>
                                    <form method="post" id="<?= $fid ?>" action="<?= e(url('admin/trade-ins.php', ['view' => 'prices'])) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                        <button class="btn btn-sm btn-ghost" name="action" value="save_model">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                            <tr class="new-row">
                                <td><input class="input input-sm" form="model-new" name="name" placeholder="Add a model" aria-label="New model name"></td>
                                <td>
                                    <select class="select input-sm" form="model-new" name="kind" aria-label="New model type">
                                        <?php foreach (TRADE_IN_KINDS as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input class="input input-sm" form="model-new" name="storage_options" placeholder="128GB,256GB" aria-label="New model storage options"></td>
                                <td><input class="input input-sm" form="model-new" name="base_value" inputmode="decimal" placeholder="0.00" aria-label="New model value"></td>
                                <td></td>
                                <td>
                                    <form method="post" id="model-new" action="<?= e(url('admin/trade-ins.php', ['view' => 'prices'])) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-dark" name="action" value="add_model">Add</button>
                                    </form>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
