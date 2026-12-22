<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$cart = cart_details();
if (!$cart['lines']) {
    flash('info', 'Your cart is empty.');
    redirect('cart.php');
}

$states = ['Abia', 'Abuja (FCT)', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River',
    'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi',
    'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'];

$form = [
    'full_name' => input('full_name', $user['name']),
    'phone'     => input('phone', $user['phone']),
    'address'   => input('address'),
    'city'      => input('city'),
    'state'     => input('state', 'Lagos'),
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

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $subtotal = 0;
            $items = [];
            $lock = $pdo->prepare('SELECT * FROM products WHERE id = ? FOR UPDATE');
            foreach (cart_raw() as $pid => $qty) {
                $lock->execute([$pid]);
                $p = $lock->fetch();
                if (!$p || (int) $p['stock'] < $qty) {
                    throw new RuntimeException(($p['name'] ?? 'An item') . ' no longer has enough stock.');
                }
                $subtotal += $qty * (int) $p['price'];
                $items[] = [$p, $qty];
            }
            $fee = delivery_fee($form['delivery'], $subtotal);

            $pdo->prepare('INSERT INTO orders (user_id, full_name, phone, address, city, state, delivery_method, payment_method, subtotal, delivery_fee, total)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $form['full_name'], $form['phone'], $form['address'], $form['city'], $form['state'],
                    $form['delivery'], $form['payment'], $subtotal, $fee, $subtotal + $fee]);
            $orderId = (int) $pdo->lastInsertId();

            $addItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, name, image, price, quantity) VALUES (?, ?, ?, ?, ?, ?)');
            $takeStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
            foreach ($items as [$p, $qty]) {
                $addItem->execute([$orderId, $p['id'], $p['name'], $p['image'], $p['price'], $qty]);
                $takeStock->execute([$qty, $p['id']]);
            }
            $pdo->commit();
            cart_clear();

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
            foreach (cart_raw() as $pid => $qty) cart_set((int) $pid, $qty); // clamp to current stock
            redirect('cart.php');
        }
    }
}

$fee = delivery_fee($form['delivery'], $cart['subtotal']);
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

    <form method="post" class="cart-layout" novalidate data-checkout data-subtotal="<?= $cart['subtotal'] ?>" data-fee-door="<?= delivery_fee('door', $cart['subtotal']) ?>" data-fee-pickup="<?= delivery_fee('pickup', $cart['subtotal']) ?>">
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
                        <span><strong>Door delivery</strong><span><?= $cart['subtotal'] >= config('delivery')['free_threshold'] ? 'Free on this order' : money(config('delivery')['door']) ?> · 2–5 days</span></span>
                    </label>
                    <label class="radio-card">
                        <input type="radio" name="delivery" value="pickup" <?= $form['delivery'] === 'pickup' ? 'checked' : '' ?>>
                        <span class="ico"><?= icon('map-pin') ?></span>
                        <span><strong>Pickup station</strong><span><?= money(config('delivery')['pickup']) ?> · collect when ready</span></span>
                    </label>
                </div>
            </section>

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
                    <div><strong><?= e($line['product']['name']) ?></strong><span>Qty <?= $line['qty'] ?></span></div>
                    <span style="font-weight:700;color:var(--ink)"><?= money($line['total']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="divider"></div>
            <div class="sum-row"><span>Subtotal</span><span><?= money($cart['subtotal']) ?></span></div>
            <div class="sum-row"><span>Delivery</span><span data-fee><?= $fee ? money($fee) : 'Free' ?></span></div>
            <div class="sum-row total"><span>Total</span><span data-total><?= money($cart['subtotal'] + $fee) ?></span></div>
            <button class="btn btn-primary btn-block btn-lg" type="submit" <?= $methods ? '' : 'disabled' ?>>Place order</button>
            <p class="hint" style="text-align:center">Card payments open on Paystack’s secure page. Bank transfers are confirmed by our team.</p>
        </aside>
    </form>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
