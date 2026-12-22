<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/partials/product-card.php';

$stmt = db()->prepare('SELECT p.*, c.name AS category_name, c.slug AS category_slug
                       FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.slug = ?');
$stmt->execute([input('slug')]);
$p = $stmt->fetch();

if (!$p) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    require __DIR__ . '/partials/header.php'; ?>
    <div class="container section"><div class="card empty">
        <div class="empty-icon"><?= icon('search') ?></div>
        <h2>We couldn’t find that product</h2>
        <p>It may have been removed or the link is wrong.</p>
        <a class="btn btn-dark" href="<?= e(url('shop.php')) ?>">Browse products</a>
    </div></div>
    <?php require __DIR__ . '/partials/footer.php';
    exit;
}

$related = db()->prepare('SELECT * FROM products WHERE category_id <=> ? AND id <> ? ORDER BY rating_count DESC LIMIT 8');
$related->execute([$p['category_id'], $p['id']]);
$related = $related->fetchAll();

$off = discount_percent($p);
$stock = (int) $p['stock'];
$inCart = cart_raw()[$p['id']] ?? 0;
$fee = config('delivery');
$eta = (new DateTimeImmutable('+2 days'))->format('D j M') . ' – ' . (new DateTimeImmutable('+5 days'))->format('D j M');

$pageTitle = $p['name'];
$activeCategory = $p['category_slug'] ?? '';
require __DIR__ . '/partials/header.php';
?>

<div class="container">
    <nav class="crumbs" aria-label="Breadcrumb" style="padding-top:22px">
        <a href="<?= e(url('index.php')) ?>">Home</a><?= icon('chevron-right') ?>
        <?php if ($p['category_slug']): ?>
            <a href="<?= e(url('shop.php', ['category' => $p['category_slug']])) ?>"><?= e($p['category_name']) ?></a><?= icon('chevron-right') ?>
        <?php endif; ?>
        <span><?= e($p['name']) ?></span>
    </nav>

    <div class="pdp">
        <div class="card gallery">
            <div class="gallery-main">
                <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" width="600" height="600">
                <?php if ($off): ?><span class="pill pill-deal">-<?= $off ?>%</span><?php endif; ?>
            </div>
        </div>

        <div class="card pdp-info">
            <div>
                <?php if ($p['brand']): ?><span class="product-brand"><?= e($p['brand']) ?></span><?php endif; ?>
                <h1><?= e($p['name']) ?></h1>
            </div>
            <div class="pdp-meta">
                <?php if ((float) $p['rating'] > 0): ?>
                    <span class="rating-row"><?= stars((float) $p['rating']) ?> <a href="#reviews"><?= e($p['rating']) ?> (<?= (int) $p['rating_count'] ?> ratings)</a></span>
                <?php endif; ?>
                <?php if ($p['brand']): ?><a href="<?= e(url('shop.php', ['q' => $p['brand']])) ?>">More from <?= e($p['brand']) ?></a><?php endif; ?>
            </div>

            <?php if ($p['is_flash'] && $stock > 0): ?>
                <div class="flash-strip"><span style="display:flex;gap:8px;align-items:center"><?= icon('bolt', 'icon icon-sm') ?> Flash sale</span><span style="display:flex;gap:8px;align-items:center">Ends in <?= countdown_html() ?></span></div>
            <?php endif; ?>

            <div class="pdp-price">
                <span class="price"><?= money((int) $p['price']) ?></span>
                <?php if ($off): ?>
                    <s class="old-price"><?= money((int) $p['old_price']) ?></s>
                    <span class="pill pill-brand">You save <?= money((int) $p['old_price'] - (int) $p['price']) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($stock === 0): ?>
                <span class="stock-note out"><?= icon('x', 'icon icon-sm') ?> Out of stock</span>
            <?php elseif ($stock <= 10): ?>
                <span class="stock-note low"><?= icon('clock', 'icon icon-sm') ?> Only <?= $stock ?> left, order soon</span>
            <?php else: ?>
                <span class="stock-note ok"><?= icon('check', 'icon icon-sm') ?> In stock</span>
            <?php endif; ?>

            <?php if ($stock > 0): ?>
                <form action="<?= e(url('cart.php')) ?>" method="post" class="stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                    <div class="buy-row">
                        <div class="qty">
                            <button type="button" data-step="-1" aria-label="Decrease quantity"><?= icon('minus', 'icon icon-sm') ?></button>
                            <input type="number" name="qty" value="1" min="1" max="<?= $stock ?>" aria-label="Quantity">
                            <button type="button" data-step="1" aria-label="Increase quantity"><?= icon('plus', 'icon icon-sm') ?></button>
                        </div>
                        <button class="btn btn-primary" type="submit"><?= icon('cart', 'icon icon-sm') ?> Add to cart</button>
                        <button class="btn btn-dark" type="submit" name="buy_now" value="1">Buy now</button>
                    </div>
                    <?php if ($inCart): ?><span class="hint"><?= $inCart ?> already in your <a class="link" href="<?= e(url('cart.php')) ?>">cart</a></span><?php endif; ?>
                </form>
            <?php endif; ?>

            <?php if ($p['description']): ?>
                <div class="divider"></div>
                <div class="desc">
                    <h3>About this product</h3>
                    <p><?= nl2br(e($p['description'])) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <aside class="card delivery-card">
            <h3>Delivery &amp; returns</h3>
            <div class="delivery-opt">
                <span class="ico"><?= icon('truck') ?></span>
                <div><strong>Door delivery</strong><span><?= money($fee['door']) ?> · free over <?= money($fee['free_threshold']) ?><br>Arrives <?= e($eta) ?></span></div>
            </div>
            <div class="delivery-opt">
                <span class="ico"><?= icon('map-pin') ?></span>
                <div><strong>Pickup station</strong><span><?= money($fee['pickup']) ?> · ready <?= e($eta) ?></span></div>
            </div>
            <div class="divider"></div>
            <div class="delivery-opt">
                <span class="ico"><?= icon('shield') ?></span>
                <div><strong>Pay on delivery</strong><span>Cash or bank transfer when your order arrives</span></div>
            </div>
            <div class="delivery-opt">
                <span class="ico"><?= icon('refresh') ?></span>
                <div><strong>7-day free returns</strong><span>Changed your mind? Send it back.</span></div>
            </div>
        </aside>
    </div>

    <?php if ((float) $p['rating'] > 0): ?>
    <section class="card reviews" id="reviews">
        <div class="score">
            <strong><?= e($p['rating']) ?></strong>
            <?= stars((float) $p['rating']) ?>
            <span><?= (int) $p['rating_count'] ?> verified ratings</span>
        </div>
        <div>
            <h2 style="font-size:18px">What customers say</h2>
            <p class="hint" style="margin-bottom:6px">Sample reviews for this demo store</p>
            <div class="review">
                <div class="review-top"><?= stars(5) ?><span class="pill pill-ok"><?= icon('check', 'icon icon-xs') ?> Verified purchase</span></div>
                <p><strong>Exactly as described.</strong> Delivery was quick and it works perfectly.</p>
                <small>Adedeji · 19 Dec</small>
            </div>
            <div class="review">
                <div class="review-top"><?= stars(4) ?><span class="pill pill-ok"><?= icon('check', 'icon icon-xs') ?> Verified purchase</span></div>
                <p><strong>Good value.</strong> Great price for the quality. Would buy again.</p>
                <small>Chiamaka · 12 Dec</small>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($related): ?>
    <section class="section" style="padding-inline:0">
        <div class="section-head"><div><span class="eyebrow">You may also like</span><h2>Related products</h2></div></div>
        <div class="grid-products">
            <?php foreach ($related as $r) echo product_card($r); ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
