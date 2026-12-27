<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$cart = cart_details();
if (!$cart['lines']) {
    flash('info', 'Your cart is empty.');
    redirect('cart.php');
}

$states = nigeria_states();
$tradeIns = available_trade_ins((int) $user['id']);

$form = [
    'full_name' => input('full_name', $user['name']),
    'phone'     => input('phone', $user['phone']),
    'address'   => input('address'),
    'city'      => input('city'),
    'state'     => input('state', delivery_state()),
    'trade_in'  => input('trade_in'),
    'delivery'  => input('delivery', 'door'),
];
$methods = available_payment_methods();
$form['payment'] = input('payment', $methods[0] ?? '');
if (!in_array($form['delivery'], ['door', 'pickup'], true)) {
    $form['delivery'] = 'door';
}
$errors = [];

if (is_post()) {
    verify_csrf();
    if (mb_strlen($form['full_name']) < 2) $errors['full_name'] = 'Enter the recipient’s name.';
    if (!preg_match('/^\+?[0-9 ]{10,15}$/', $form['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (mb_strlen($form['address']) < 5) $errors['address'] = 'Enter a street address.';
    if (mb_strlen($form['city']) < 2) $errors['city'] = 'Enter a city or area.';
    if (!in_array($form['state'], $states, true)) $errors['state'] = 'Choose a state.';
    if (!in_array($form['payment'], $methods, true)) $errors['payment'] = 'Choose how you’d like to pay.';
    $tradeIn = null;
    foreach ($tradeIns as $t) {
        if ((string) $t['id'] === $form['trade_in']) $tradeIn = $t;
    }
    if ($form['trade_in'] !== '' && !$tradeIn) $errors['trade_in'] = 'That trade-in credit is no longer available.';
    elseif ($tradeIn && (int) $tradeIn['offer'] > $cart['subtotal']) $errors['trade_in'] = 'Add items worth at least ' . money((int) $tradeIn['offer']) . ' to use this credit.';

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $subtotal = 0;
            $items = [];
            $lockProduct = $pdo->prepare('SELECT * FROM products WHERE id = ? FOR UPDATE');
            $lockVariant = $pdo->prepare('SELECT * FROM product_variants WHERE id = ? AND product_id = ? FOR UPDATE');
            foreach (cart_raw() as $key => $qty) {
                [$pid, $vid] = cart_parse_key($key);
                $lockProduct->execute([$pid]);
                $p = $lockProduct->fetch();
                $v = null;
                if ($p && $vid) {
                    $lockVariant->execute([$vid, $pid]);
                    $v = $lockVariant->fetch() ?: null;
                }
                $stock = $v ? (int) $v['stock'] : (int) ($p['stock'] ?? 0);
                if (!$p || ($vid && !$v) || $stock < $qty) {
                    throw new RuntimeException(($p['name'] ?? 'An item') . ($v ? ' (' . variant_label($v) . ')' : '') . ' no longer has enough stock.');
                }
                $price = $v ? (int) $v['price'] : (int) $p['price'];
                $subtotal += $qty * $price;
                $items[] = [$p, $v, $qty, $price];
            }
            $fee = delivery_fee($form['delivery'], $subtotal);

            // Trade-in credit: lock it so it can only be spent once
            $credit = 0;
            if ($tradeIn) {
                $lockTrade = $pdo->prepare("SELECT * FROM trade_ins WHERE id = ? AND user_id = ? AND status = 'approved' FOR UPDATE");
                $lockTrade->execute([$tradeIn['id'], $user['id']]);
                $t = $lockTrade->fetch();
                if (!$t || (int) $t['offer'] > $subtotal) {
                    throw new RuntimeException('Your trade-in credit could not be applied.');
                }
                $credit = (int) $t['offer'];
            }
            $total = $subtotal + $fee - $credit;

            $pdo->prepare('INSERT INTO orders (user_id, full_name, phone, address, city, state, delivery_method, payment_method, subtotal, delivery_fee, trade_in_credit, total)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $form['full_name'], $form['phone'], $form['address'], $form['city'], $form['state'],
                    $form['delivery'], $form['payment'], $subtotal, $fee, $credit, $total]);
            $orderId = (int) $pdo->lastInsertId();

            $addItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, variant_id, name, variant_label, image, price, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $takeStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
            $takeVariantStock = $pdo->prepare('UPDATE product_variants SET stock = stock - ? WHERE id = ?');
            foreach ($items as [$p, $v, $qty, $price]) {
                $addItem->execute([$orderId, $p['id'], $v['id'] ?? null, $p['name'], $v ? variant_label($v) : null,
                    ($v['image'] ?? null) ?: $p['image'], $price, $qty]);
                $takeStock->execute([$qty, $p['id']]);
                if ($v) {
                    $takeVariantStock->execute([$qty, $v['id']]);
                }
            }
            if ($credit) {
                $pdo->prepare("UPDATE trade_ins SET status = 'applied', order_id = ? WHERE id = ?")->execute([$orderId, $tradeIn['id']]);
            }
            $pdo->commit();
            cart_clear();
            foreach ($items as [$p, $v]) {
                if ($v) sync_product_from_variants((int) $p['id']);   // the "from" price may have changed
            }
            if ($total === 0) {
                mark_order_paid($orderId, $form['payment']);          // fully covered by trade-in credit
                redirect('order.php', ['id' => $orderId, 'placed' => 1]);
            }

            if ($form['payment'] === 'card') {
                // Send the customer to Paystack's secure page; they come back to paystack-callback.php
                try {
                    $order = $pdo->query('SELECT * FROM orders WHERE id = ' . $orderId)->fetch();
                    header('Location: ' . start_card_payment($order, $user['email']));
                    exit;
                } catch (RuntimeException $ex) {
                    flash('error', 'Your order is saved, but we couldn’t open the card payment page. Use “Pay now” below to try again.');
                }
            }
            redirect('order.php', ['id' => $orderId, 'placed' => 1]);
        } catch (PDOException $ex) {
            // Database trouble (e.g. a lock timeout): log the details, show the shopper something human
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('SpreeMart checkout failed: ' . $ex->getMessage());
            flash('error', 'We couldn’t place your order just now. Nothing was charged and your cart is safe. Please try again.');
            redirect('checkout.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $ex->getMessage() . ' Your cart has been updated.');
            foreach (cart_raw() as $key => $qty) cart_set((string) $key, $qty); // clamp to current stock
            redirect('cart.php');
        }
    }
}

$fee = delivery_fee($form['delivery'], $cart['subtotal']);
$credit = 0;
foreach ($tradeIns as $t) {
    if ((string) $t['id'] === $form['trade_in'] && (int) $t['offer'] <= $cart['subtotal']) $credit = (int) $t['offer'];
}
$eta = delivery_estimate($form['state']);
$pageTitle = 'Checkout';
require __DIR__ . '/partials/header.php';

$field = function (string $name, string $label, string $type = 'text', string $extra = '') use ($form, $errors) {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '"><label for="' . $name . '">' . e($label) . '</label>'
        . '<input class="input" type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . e($form[$name]) . '" ' . $extra . '>'
        . ($err ? '<span class="field-error">' . e($err) . '</span>' : '') . '</div>';
};
?>

<div class="container">
    <div class="page-head">
        <nav class="crumbs"><a href="<?= e(url('cart.php')) ?>">Cart</a><?= icon('chevron-right') ?><span>Checkout</span></nav>
        <h1>Checkout</h1>
    </div>

    <form method="post" class="cart-layout" novalidate data-checkout data-subtotal="<?= $cart['subtotal'] ?>" data-fee-door="<?= delivery_fee('door', $cart['subtotal']) ?>" data-fee-pickup="<?= delivery_fee('pickup', $cart['subtotal']) ?>" data-credit="<?= $credit ?>">
        <?= csrf_field() ?>
        <div class="stack">
            <section class="card checkout-card">
                <h2 class="step-title"><span class="step-num">1</span> Delivery address</h2>
                <div class="form-grid">
                    <?= $field('full_name', 'Full name', 'text', 'autocomplete="name" required') ?>
                    <?= $field('phone', 'Phone number', 'tel', 'autocomplete="tel" required placeholder="0803 123 4567"') ?>
                    <div class="span-2"><?= $field('address', 'Street address', 'text', 'autocomplete="street-address" required placeholder="House number and street"') ?></div>
                    <?= $field('city', 'City / area', 'text', 'required placeholder="e.g. Lekki"') ?>
                    <div class="field<?= isset($errors['state']) ? ' has-error' : '' ?>">
                        <label for="state">State</label>
                        <select class="select" id="state" name="state">
                            <?php foreach ($states as $s): ?>
                                <option <?= $s === $form['state'] ? 'selected' : '' ?>><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>

            <section class="card checkout-card">
                <h2 class="step-title"><span class="step-num">2</span> Delivery method</h2>
                <div class="radio-cards">
                    <label class="radio-card">
                        <input type="radio" name="delivery" value="door" <?= $form['delivery'] === 'door' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('truck') ?></span>
                        <span><strong>Door delivery</strong><span><?= $cart['subtotal'] >= config('delivery')['free_threshold'] ? 'Free on this order' : money(config('delivery')['door']) ?> · <span data-eta><?= e($eta['label']) ?></span></span></span>
                    </label>
                    <label class="radio-card">
                        <input type="radio" name="delivery" value="pickup" <?= $form['delivery'] === 'pickup' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('map-pin') ?></span>
                        <span><strong>Pickup station</strong><span><?= money(config('delivery')['pickup']) ?> · ready to collect when it arrives</span></span>
                    </label>
                </div>
            </section>

            <?php if ($tradeIns): ?>
            <section class="card checkout-card">
                <h2 class="step-title"><span class="step-num"><?= icon('refresh', 'icon icon-sm') ?></span> Trade-in credit</h2>
                <div class="radio-cards">
                    <?php foreach ($tradeIns as $t): $fits = (int) $t['offer'] <= $cart['subtotal']; ?>
                    <label class="radio-card<?= $fits ? '' : ' is-disabled' ?>">
                        <input type="radio" name="trade_in" value="<?= (int) $t['id'] ?>" data-credit="<?= (int) $t['offer'] ?>" <?= (string) $t['id'] === $form['trade_in'] ? 'checked' : '' ?> <?= $fits ? '' : 'disabled' ?>>
                        <span class="ico"><?= icon('refresh') ?></span>
                        <span><strong><?= money((int) $t['offer']) ?> off</strong><span><?= e($t['model_name']) ?><?= $t['storage'] ? ' · ' . e($t['storage']) : '' ?><?= $fits ? '' : '<br>Needs an order of ' . money((int) $t['offer']) . ' or more' ?></span></span>
                    </label>
                    <?php endforeach; ?>
                    <label class="radio-card">
                        <input type="radio" name="trade_in" value="" data-credit="0" <?= $form['trade_in'] === '' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('x') ?></span>
                        <span><strong>Not this time</strong><span>Keep your credit for a later order</span></span>
                    </label>
                </div>
                <?php if (isset($errors['trade_in'])): ?><span class="field-error"><?= e($errors['trade_in']) ?></span><?php endif; ?>
                <p class="hint">Hand your device to the rider when this order arrives. We check it matches what you told us.</p>
            </section>
            <?php endif; ?>

            <section class="card checkout-card">
                <h2 class="step-title"><span class="step-num">3</span> Payment</h2>
                <?php if (!$methods): ?>
                    <div class="alert alert-error"><?= icon('x', 'icon icon-sm') ?> Online payment isn’t set up yet, so orders can’t be placed right now. Please check back soon.</div>
                <?php else: ?>
                <div class="radio-cards">
                    <?php if (in_array('card', $methods, true)): ?>
                    <label class="radio-card">
                        <input type="radio" name="payment" value="card" <?= $form['payment'] === 'card' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('card') ?></span>
                        <span><strong>Debit or credit card</strong><span>Visa, Mastercard and more, on Paystack’s secure page.</span></span>
                    </label>
                    <?php endif; ?>
                    <?php if (in_array('bank_transfer', $methods, true)): ?>
                    <label class="radio-card">
                        <input type="radio" name="payment" value="bank_transfer" <?= $form['payment'] === 'bank_transfer' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('bank') ?></span>
                        <span><strong>Bank transfer</strong><span>We’ll show our account details after you place the order.</span></span>
                    </label>
                    <?php endif; ?>
                </div>
                <?php if (isset($errors['payment'])): ?><span class="field-error"><?= e($errors['payment']) ?></span><?php endif; ?>
                <p class="hint"><?= icon('shield', 'icon icon-sm') ?> We never see or store your card number.</p>
                <?php endif; ?>
            </section>
        </div>

        <aside class="card summary">
            <h2>Order summary</h2>
            <?php foreach ($cart['lines'] as $line): ?>
                <div class="mini-line">
                    <img src="<?= e(image_url($line['product']['image'])) ?>" alt="">
                    <div><strong><?= e($line['product']['name']) ?></strong><span><?= $line['label'] ? e($line['label']) . ' · ' : '' ?>Qty <?= $line['qty'] ?></span></div>
                    <span style="font-weight:700;color:var(--ink)"><?= money($line['total']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="divider"></div>
            <div class="sum-row"><span>Subtotal</span><span><?= money($cart['subtotal']) ?></span></div>
            <div class="sum-row"><span>Delivery</span><span data-fee><?= $fee ? money($fee) : 'Free' ?></span></div>
            <div class="sum-row credit-row" data-credit-row <?= $credit ? '' : 'hidden' ?>><span>Trade-in credit</span><span data-credit-amount>−<?= money($credit) ?></span></div>
            <div class="sum-row total"><span>Total</span><span data-total><?= money($cart['subtotal'] + $fee - $credit) ?></span></div>
            <button class="btn btn-primary btn-block btn-lg" type="submit" <?= $methods ? '' : 'disabled' ?>>Place order</button>
            <p class="hint" style="text-align:center">Card payments open on Paystack’s secure page. Bank transfers are confirmed by our team.</p>
        </aside>
    </form>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
