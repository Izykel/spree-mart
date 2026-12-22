<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$stmt = db()->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();

$items = [];
if ($orders) {
    $ids = array_column($orders, 'id');
    $q = db()->prepare('SELECT * FROM order_items WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute($ids);
    foreach ($q->fetchAll() as $it) {
        $items[$it['order_id']][] = $it;
    }
}

$statusPill = ['pending' => 'pill-warn', 'processing' => 'pill-info', 'shipped' => 'pill-brand', 'delivered' => 'pill-ok', 'cancelled' => 'pill-danger'];
$pageTitle = 'My orders';
require __DIR__ . '/partials/header.php';
?>

<div class="container" style="max-width:880px">
    <div class="page-head"><h1>My orders</h1><p>Track and review everything you’ve bought.</p></div>

    <?php if (!$orders): ?>
        <div class="card empty" style="margin-block:12px 40px">
            <div class="empty-icon"><?= icon('package') ?></div>
            <h2>No orders yet</h2>
            <p>When you place an order it will show up here.</p>
            <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Start shopping</a>
        </div>
    <?php else: ?>
        <div class="stack" style="padding-block:12px 40px">
            <?php foreach ($orders as $o): $its = $items[$o['id']] ?? []; ?>
                <a class="card order-card product-card" href="<?= e(url('order.php', ['id' => $o['id']])) ?>">
                    <div class="order-top">
                        <div>
                            <strong>Order #<?= str_pad((string) $o['id'], 6, '0', STR_PAD_LEFT) ?></strong>
                            <div class="hint">Placed <?= e(date('j M Y, g:ia', strtotime($o['created_at']))) ?> · <?= array_sum(array_column($its, 'quantity')) ?> item(s)</div>
                        </div>
                        <span class="pill <?= $statusPill[$o['status']] ?>"><?= e(status_label($o['status'])) ?></span>
                        <?php if ($o['payment_status'] !== 'paid' && $o['status'] !== 'cancelled'): ?><span class="pill <?= payment_status_pill($o['payment_status']) ?>"><?= $o['payment_status'] === 'unpaid' ? 'Payment due' : 'Confirming payment' ?></span><?php endif; ?>
                    </div>
                    <div class="order-top">
                        <div class="order-thumbs">
                            <?php foreach (array_slice($its, 0, 4) as $it): ?>
                                <img src="<?= e(image_url($it['image'])) ?>" alt="<?= e($it['name']) ?>">
                            <?php endforeach; ?>
                        </div>
                        <span class="price"><?= money((int) $o['total']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
