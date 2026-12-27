<?php
require __DIR__ . '/../app/bootstrap.php';

if (is_post()) {
    verify_csrf();
    $qty = max(0, (int) input('qty', '1'));

    switch (input('action')) {
        case 'add':
            $pid = (int) input('product_id');
            $vid = (int) input('variant_id') ?: null;
            if (!$vid && product_variants($pid)) {
                // Card buttons on products with options lead to the product page to choose one
                $slug = db()->prepare('SELECT slug FROM products WHERE id = ?');
                $slug->execute([$pid]);
                flash('info', 'Choose an option first.');
                redirect('product.php', ['slug' => (string) $slug->fetchColumn()]);
            }
            $key = cart_key($pid, $vid);
            $before = cart_raw()[$key] ?? 0;
            $stock = cart_item_stock($pid, $vid);
            cart_add($pid, $vid, max(1, $qty));
            $after = cart_raw()[$key] ?? 0;
            if ($stock === null) {
                flash('error', 'Sorry, that item isn’t available any more.');
            } elseif ($after > $before) {
                flash('success', 'Added to your cart.');
            } else {
                flash('error', 'Sorry, no more stock is available for that item.');
            }
            if (input('buy_now') === '1') {
                redirect('checkout.php');
            }
            break;
        case 'update':
            cart_set(input('item'), $qty);
            break;
        case 'remove':
            cart_set(input('item'), 0);
            flash('success', 'Item removed from your cart.');
            break;
    }

    // Go back where the shopper came from (product page, home…) unless they were on the cart
    $back = $_SERVER['HTTP_REFERER'] ?? '';
    $sameSite = $back !== '' && parse_url($back, PHP_URL_HOST) === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if (input('action') === 'add' && $sameSite && !str_contains($back, 'cart.php')) {
        header('Location: ' . $back);
        exit;
    }
    redirect('cart.php');
}

$cart = cart_details();
$fee = config('delivery');
$threshold = $fee['free_threshold'];
$pageTitle = 'Your cart';
require __DIR__ . '/partials/header.php';
?>

<div class="container">
    <div class="page-head">
        <h1>Your cart</h1>
        <?php if ($cart['count']): ?><p><?= $cart['count'] ?> item<?= $cart['count'] === 1 ? '' : 's' ?></p><?php endif; ?>
    </div>

    <?php if (!$cart['lines']): ?>
        <div class="card empty" style="margin-bottom:40px">
            <div class="empty-icon"><?= icon('cart') ?></div>
            <h2>Your cart is empty</h2>
            <p>Browse our categories and discover today’s best deals.</p>
            <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Start shopping</a>
        </div>
    <?php else: ?>
        <div class="cart-layout">
            <div class="card cart-list">
                <?php foreach ($cart['lines'] as $line): $p = $line['product']; $href = url('product.php', array_filter(['slug' => $p['slug'], 'v' => $line['variant']['id'] ?? null])); ?>
                    <div class="cart-line">
                        <a href="<?= e($href) ?>"><img src="<?= e(image_url($p['image'])) ?>" alt=""></a>
                        <div>
                            <a class="cart-line-name" href="<?= e($href) ?>"><?= e($p['name']) ?></a>
                            <?php if ($line['label']): ?><span class="cart-line-option"><?= e($line['label']) ?></span><?php endif; ?>
                            <div class="cart-line-meta">
                                <?php if ((int) $p['stock'] <= 10): ?>
                                    <span class="pill pill-warn">Only <?= (int) $p['stock'] ?> left</span>
                                <?php else: ?>
                                    <span class="pill pill-ok">In stock</span>
                                <?php endif; ?>
                                <?php if ($p['brand']): ?><span><?= e($p['brand']) ?></span><?php endif; ?>
                            </div>
                            <div class="cart-line-actions">
                                <form action="<?= e(url('cart.php')) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="item" value="<?= e($line['key']) ?>">
                                    <div class="qty qty-sm" data-autosubmit>
                                        <button type="button" data-step="-1" aria-label="Decrease quantity"><?= icon('minus', 'icon icon-sm') ?></button>
                                        <input type="number" name="qty" value="<?= $line['qty'] ?>" min="1" max="<?= (int) $p['stock'] ?>" aria-label="Quantity">
                                        <button type="button" data-step="1" aria-label="Increase quantity"><?= icon('plus', 'icon icon-sm') ?></button>
                                    </div>
                                    <noscript><button class="btn btn-sm btn-ghost">Update</button></noscript>
                                </form>
                                <form action="<?= e(url('cart.php')) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="item" value="<?= e($line['key']) ?>">
                                    <button class="remove-btn" type="submit"><?= icon('trash', 'icon icon-sm') ?> Remove</button>
                                </form>
                            </div>
                        </div>
                        <div class="cart-line-price">
                            <span class="price"><?= money($line['total']) ?></span>
                            <?php if ($line['qty'] > 1): ?><span class="hint"><?= money((int) $p['price']) ?> each</span><?php endif; ?>
                            <?php if (discount_percent($p)): ?><s class="old-price"><?= money((int) $p['old_price'] * $line['qty']) ?></s><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <aside class="card summary">
                <h2>Order summary</h2>
                <?php if ($cart['subtotal'] < $threshold): ?>
                    <div class="free-bar" style="--fill:<?= round($cart['subtotal'] / $threshold * 100) ?>%">
                        <span>Add <?= money($threshold - $cart['subtotal']) ?> more for free door delivery</span><i></i>
                    </div>
                <?php else: ?>
                    <div class="free-bar" style="--fill:100%"><span><?= icon('check', 'icon icon-xs') ?> You’ve unlocked free door delivery</span><i></i></div>
                <?php endif; ?>
                <div class="sum-row"><span>Subtotal</span><span><?= money($cart['subtotal']) ?></span></div>
                <div class="sum-row"><span>Delivery</span><span class="muted">Calculated at checkout</span></div>
                <div class="sum-row total"><span>Total</span><span><?= money($cart['subtotal']) ?></span></div>
                <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('checkout.php')) ?>">Checkout <?= icon('arrow-right', 'icon icon-sm') ?></a>
                <a class="btn btn-ghost btn-block" href="<?= e(url('shop.php')) ?>">Continue shopping</a>
                <p class="hint" style="text-align:center"><?= icon('shield', 'icon icon-xs') ?> Secure card or bank transfer · 7-day returns</p>
            </aside>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
