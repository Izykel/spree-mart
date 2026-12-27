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

$isOwner = (int) $order['user_id'] === (int) $user['id'];
$canPay = $isOwner && $order['status'] !== 'cancelled' && $order['payment_status'] !== 'paid';

if (is_post()) {
    verify_csrf();
    $back = ['id' => $order['id']];
    $action = input('action');
    if (!$canPay) {
        redirect('order.php', $back);
    }
    if ($action === 'pay_card' && paystack_enabled()) {
        try {
            db()->prepare("UPDATE orders SET payment_method = 'card', payment_status = 'unpaid' WHERE id = ?")->execute([$order['id']]);
            header('Location: ' . start_card_payment($order, $user['email']));
            exit;
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
        }
    } elseif ($action === 'use_transfer' && active_bank_accounts()) {
        db()->prepare("UPDATE orders SET payment_method = 'bank_transfer' WHERE id = ?")->execute([$order['id']]);
    } elseif ($action === 'transfer_sent' && $order['payment_method'] === 'bank_transfer') {
        db()->prepare("UPDATE orders SET payment_status = 'awaiting_confirmation' WHERE id = ? AND payment_status = 'unpaid'")->execute([$order['id']]);
        flash('success', 'Thanks! We’ll confirm your transfer and start preparing your order.');
    }
    redirect('order.php', $back);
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
            <p class="muted">Order #<?= $number ?> · <?= $order['payment_status'] === 'paid' ? 'Payment received.' : 'Complete your payment below so we can start preparing it.' ?></p>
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
                    <div><strong><?= e($it['name']) ?></strong><span><?= $it['variant_label'] ? e($it['variant_label']) . ' · ' : '' ?><?= (int) $it['quantity'] ?> × <?= money((int) $it['price']) ?></span></div>
                    <span style="font-weight:700"><?= money((int) $it['price'] * (int) $it['quantity']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="divider"></div>
            <div class="sum-row"><span>Subtotal</span><span><?= money((int) $order['subtotal']) ?></span></div>
            <div class="sum-row"><span>Delivery (<?= $order['delivery_method'] === 'pickup' ? 'pickup station' : 'door' ?>)</span><span><?= $order['delivery_fee'] ? money((int) $order['delivery_fee']) : 'Free' ?></span></div>
            <?php if ((int) $order['trade_in_credit'] > 0): ?>
                <div class="sum-row credit-row"><span>Trade-in credit</span><span>−<?= money((int) $order['trade_in_credit']) ?></span></div>
            <?php endif; ?>
            <div class="sum-row total"><span>Total</span><span><?= money((int) $order['total']) ?></span></div>
        </section>

        <section class="card checkout-card pay-card">
            <div class="pay-head">
                <h2 class="step-title" style="font-size:16px"><?= icon($order['payment_method'] === 'card' ? 'card' : 'bank') ?> Payment · <?= e(payment_method_label($order['payment_method'])) ?></h2>
                <span class="pill <?= payment_status_pill($order['payment_status']) ?>"><?= e(payment_status_label($order['payment_status'])) ?></span>
            </div>

            <?php if ($order['payment_status'] === 'paid'): ?>
                <p class="muted">Paid<?= $order['paid_at'] ? ' on ' . e(date('j M Y, g:ia', strtotime($order['paid_at']))) : '' ?>. Thank you!</p>

            <?php elseif ($order['status'] === 'cancelled'): ?>
                <p class="muted">This order was cancelled, so no payment is needed.</p>

            <?php elseif ($order['payment_method'] === 'bank_transfer'): ?>
                <?php $banks = active_bank_accounts(); ?>
                <?php if ($order['payment_status'] === 'awaiting_confirmation'): ?>
                    <p class="muted">You told us you’ve sent the money. We’ll confirm it as soon as it arrives, usually within one business day.</p>
                <?php else: ?>
                    <p>Transfer exactly <strong><?= money((int) $order['total']) ?></strong> to <?= count($banks) > 1 ? 'any of these accounts' : 'this account' ?>, using <strong>SM-<?= $number ?></strong> as the reference.</p>
                <?php endif; ?>
                <?php if ($order['payment_status'] === 'unpaid' && !$banks): ?>
                    <div class="alert alert-error"><?= icon('x', 'icon icon-sm') ?> Our bank details are being updated. Please check back shortly or pay by card.</div>
                <?php endif; ?>
                <div class="bank-list">
                    <?php foreach ($banks as $b): ?>
                        <div class="bank-box">
                            <span class="bank-name"><?= icon('bank', 'icon icon-sm') ?> <?= e($b['bank_name']) ?></span>
                            <div class="bank-number">
                                <strong class="mono"><?= e($b['account_number']) ?></strong>
                                <button type="button" class="btn btn-ghost btn-sm" data-copy="<?= e($b['account_number']) ?>"><?= icon('copy', 'icon icon-sm') ?> Copy</button>
                            </div>
                            <span><?= e($b['account_name']) ?></span>
                            <?php if ($b['details']): ?><span class="hint"><?= e($b['details']) ?></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($canPay): ?>
                    <div class="buy-row">
                        <?php if ($order['payment_status'] === 'unpaid' && $banks): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="transfer_sent">
                                <button class="btn btn-primary" type="submit"><?= icon('check', 'icon icon-sm') ?> I’ve made the transfer</button></form>
                        <?php endif; ?>
                        <?php if (paystack_enabled()): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay_card">
                                <button class="btn btn-ghost" type="submit"><?= icon('card', 'icon icon-sm') ?> Pay by card instead</button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <p class="muted">Your card hasn’t been charged yet. Complete payment on Paystack’s secure page; we never see your card number.</p>
                <?php if ($canPay): ?>
                    <div class="buy-row">
                        <?php if (paystack_enabled()): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay_card">
                                <button class="btn btn-primary" type="submit"><?= icon('card', 'icon icon-sm') ?> Pay <?= money((int) $order['total']) ?> now</button></form>
                        <?php endif; ?>
                        <?php if (active_bank_accounts()): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="use_transfer">
                                <button class="btn btn-ghost" type="submit"><?= icon('bank', 'icon icon-sm') ?> Pay by bank transfer instead</button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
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
