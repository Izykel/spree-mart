<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$statuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
$finalStatuses = ['delivered', 'cancelled'];

if (is_post() && input('action') === 'mark_paid') {
    verify_csrf();
    $stmt = db()->prepare('SELECT payment_method FROM orders WHERE id = ?');
    $stmt->execute([(int) input('id')]);
    $method = $stmt->fetchColumn();
    if ($method !== false) {
        mark_order_paid((int) input('id'), $method);
        flash('success', 'Payment confirmed.');
    }
    redirect('admin/orders.php');
}

if (is_post()) {
    verify_csrf();
    $status = input('status');
    if (in_array($status, $statuses, true)) {
        $pdo = db();
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE');
        $lock->execute([(int) input('id')]);
        $current = $lock->fetchColumn();

        if ($current === false) {
            $pdo->rollBack();
            flash('error', 'Order not found.');
        } elseif (in_array($current, $finalStatuses, true)) {
            // Delivered and cancelled orders are closed: reopening one would throw stock off
            $pdo->rollBack();
            flash('error', 'This order is ' . strtolower(status_label($current)) . ' and can no longer be changed.');
        } elseif ($status === $current) {
            $pdo->rollBack();
        } else {
            $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status, (int) input('id')]);
            if ($status === 'cancelled') {
                // Put the items back on sale (products deleted since have product_id NULL and are skipped)
                $pdo->prepare('UPDATE products p JOIN order_items i ON i.product_id = p.id
                               SET p.stock = p.stock + i.quantity WHERE i.order_id = ?')
                    ->execute([(int) input('id')]);
                $pdo->prepare('UPDATE product_variants v JOIN order_items i ON i.variant_id = v.id
                               SET v.stock = v.stock + i.quantity WHERE i.order_id = ?')
                    ->execute([(int) input('id')]);
                // Trade-in credit spent on this order can be used again
                $pdo->prepare("UPDATE trade_ins SET status = 'approved', order_id = NULL WHERE order_id = ? AND status = 'applied'")
                    ->execute([(int) input('id')]);
            }
            $pdo->commit();
            if ($status === 'cancelled') {
                $ids = $pdo->prepare('SELECT DISTINCT product_id FROM order_items WHERE order_id = ? AND variant_id IS NOT NULL');
                $ids->execute([(int) input('id')]);
                foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $pid) sync_product_from_variants((int) $pid);
            }
            $wasPaid = $pdo->query('SELECT payment_status FROM orders WHERE id = ' . (int) input('id'))->fetchColumn() === 'paid';
            flash('success', $status === 'cancelled'
                ? 'Order cancelled, its items returned to stock and any trade-in credit released.' . ($wasPaid ? ' It was already paid, so remember to refund the customer.' : '')
                : 'Order status updated.');
        }
    }
    redirect('admin/orders.php');
}

$orders = db()->query('SELECT o.*, u.email, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS items
                       FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC')->fetchAll();
$statusPill = ['pending' => 'pill-warn', 'processing' => 'pill-info', 'shipped' => 'pill-brand', 'delivered' => 'pill-ok', 'cancelled' => 'pill-danger'];

$pageTitle = 'Admin · Orders';
$adminPage = 'orders';
require __DIR__ . '/../partials/header.php';
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head"><div><h1>Orders</h1></div></div>
        <div class="card table-card">
            <?php if (!$orders): ?>
                <div class="empty"><div class="empty-icon"><?= icon('package') ?></div><h3>No orders yet</h3><p>Orders will appear here as customers check out.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Update</th></tr></thead>
                    <tbody>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td><a class="link" href="<?= e(url('order.php', ['id' => $o['id']])) ?>">#<?= str_pad((string) $o['id'], 6, '0', STR_PAD_LEFT) ?></a>
                                <div class="hint"><?= e(date('j M, g:ia', strtotime($o['created_at']))) ?></div></td>
                            <td><strong><?= e($o['full_name']) ?></strong><div class="hint"><?= e($o['email']) ?> · <?= e($o['city']) ?>, <?= e($o['state']) ?></div></td>
                            <td><?= (int) $o['items'] ?></td>
                            <td><strong><?= money((int) $o['total']) ?></strong></td>
                            <td>
                                <span class="pill <?= payment_status_pill($o['payment_status']) ?>"><?= e(payment_status_label($o['payment_status'])) ?></span>
                                <div class="hint"><?= e(payment_method_label($o['payment_method'])) ?></div>
                                <?php if ($o['payment_status'] !== 'paid' && $o['status'] !== 'cancelled'): ?>
                                    <form method="post" data-confirm="Mark order #<?= order_number($o) ?> as paid? Only do this once the money is in your account.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_paid"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit" style="margin-top:6px"><?= icon('check', 'icon icon-sm') ?> Mark paid</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td><span class="pill <?= $statusPill[$o['status']] ?>"><?= e(status_label($o['status'])) ?></span></td>
                            <td>
                                <?php if (in_array($o['status'], $finalStatuses, true)): ?>
                                    <span class="hint">Closed</span>
                                <?php else: ?>
                                <form method="post" class="inline-form" data-confirm-cancel>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                    <select class="select" name="status" aria-label="Status">
                                        <?php foreach ($statuses as $s): ?>
                                            <option value="<?= $s ?>" <?= $s === $o['status'] ? 'selected' : '' ?>><?= e(status_label($s)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-dark btn-sm" type="submit">Save</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
