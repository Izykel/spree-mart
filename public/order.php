<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
$stmt->execute([(int) input('id')]);
$order = $stmt->fetch();

// Customers may only see their own orders; admins may see any.
if (!$order || ((int) $order['user_id'] !== (int) $user['id'] && $user['role'] !== 'admin')) {
    http_response_code(404);
    flash('error', 'Order not found.');
    redirect('orders.php');
}

$items = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$order['id']]);
$items = $items->fetchAll();

$steps = ['pending' => 'Placed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
$reached = array_search($order['status'], array_keys($steps), true);
$number = str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT);
$pageTitle = 'Order #' . $number;
require __DIR__ . '/partials/header.php';
?>

<div class="container" style="max-width:880px;padding-bottom:40px">
    <?php if (input('placed') === '1'): ?>
        <div class="card success-hero" style="margin-top:24px">
            <div class="empty-icon"><?= icon('check') ?></div>
            <h1 style="font-size:28px">Thank you, your order is in!</h1>
            <p class="muted">Order #<?= $number ?> · We’ll call <?= e($order['phone']) ?> before delivery.</p>
        </div>
    <?php else: ?>
        <div class="page-head">
            <nav class="crumbs"><a href="<?= e(url('orders.php')) ?>">My orders</a><?= icon('chevron-right') ?><span>#<?= $number ?></span></nav>
            <h1>Order #<?= $number ?></h1>
            <p>Placed <?= e(date('j M Y, g:ia', strtotime($order['created_at']))) ?></p>
        </div>
    <?php endif; ?>

    <div class="stack" style="margin-top:16px">
        <section class="card checkout-card">
            <?php if ($order['status'] === 'cancelled'): ?>
                <span class="pill pill-danger" style="justify-self:start">Cancelled</span>
            <?php else: ?>
                <div class="timeline">
                    <?php $i = 0; foreach ($steps as $key => $label): ?>
                        <div class="<?= $i++ <= $reached ? 'done' : '' ?>"><?= e($label) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php foreach ($items as $it): ?>
                <div class="mini-line">
                    <img src="<?= e(image_url($it['image'])) ?>" alt="">
                    <div><strong><?= e($it['name']) ?></strong><span><?= (int) $it['quantity'] ?> × <?= money((int) $it['price']) ?></span></div>
                    <span style="font-weight:700"><?= money((int) $it['price'] * (int) $it['quantity']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="divider"></div>
            <div class="sum-row"><span>Subtotal</span><span><?= money((int) $order['subtotal']) ?></span></div>
            <div class="sum-row"><span>Delivery (<?= $order['delivery_method'] === 'pickup' ? 'pickup station' : 'door' ?>)</span><span><?= $order['delivery_fee'] ? money((int) $order['delivery_fee']) : 'Free' ?></span></div>
            <div class="sum-row total"><span>Total · pay on delivery</span><span><?= money((int) $order['total']) ?></span></div>
        </section>

        <section class="card checkout-card">
            <h2 class="step-title" style="font-size:16px"><?= icon('map-pin') ?> Delivering to</h2>
            <p><strong><?= e($order['full_name']) ?></strong> · <?= e($order['phone']) ?><br>
                <?= e($order['address']) ?>, <?= e($order['city']) ?>, <?= e($order['state']) ?></p>
        </section>

        <div class="buy-row">
            <a class="btn btn-ghost" href="<?= e(url('orders.php')) ?>">All orders</a>
            <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Keep shopping</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
