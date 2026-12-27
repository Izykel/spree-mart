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

// Options (colour, storage, size…): the page opens on ?v=ID, else the cheapest one in stock
$variants = product_variants((int) $p['id']);
$selected = $variants ? pick_variant($variants, (int) input('v')) : null;
if ($selected) {
    $p['price'] = $selected['price'];
    $p['old_price'] = $selected['old_price'];
    $p['stock'] = $selected['stock'];
    $p['image'] = $selected['image'] ?: $p['image'];
}
$colours = [];
$optionValues = [];
foreach ($variants as $v) {
    if ($v['colour'] && !isset($colours[$v['colour']])) $colours[$v['colour']] = $v['colour_hex'] ?: '#cccccc';
    if ($v['option_value'] !== null && $v['option_value'] !== '' && !in_array($v['option_value'], $optionValues, true)) $optionValues[] = $v['option_value'];
}
$variantFor = function (?string $colour, ?string $option) use ($variants) {
    foreach ($variants as $v) {
        if ($v['colour'] === $colour && $v['option_value'] === $option) return $v;
    }
    return null;
};
$variantLink = fn (array $v) => url('product.php', ['slug' => $p['slug'], 'v' => $v['id']]);

if (input('deliver_to') !== '') set_delivery_state(input('deliver_to'));
$eta = delivery_estimate();

$off = discount_percent($p);
$stock = (int) $p['stock'];
$inCart = cart_raw()[cart_key((int) $p['id'], $selected ? (int) $selected['id'] : null)] ?? 0;
$fee = config('delivery');
$tradeable = in_array($p['category_slug'] ?? '', ['phones-tablets', 'computing', 'watches'], true) && trade_in_max_credit() > 0;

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
                <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['name'] . ($selected ? ', ' . variant_label($selected) : '')) ?>" width="600" height="600" data-v-image>
                <span class="pill pill-deal" data-v-off <?= $off ? '' : 'hidden' ?>>-<?= $off ?>%</span>
            </div>
        </div>

        <div class="card pdp-info">
            <h1><?= e($p['name']) ?></h1>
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
                <span class="price" data-v-price><?= money((int) $p['price']) ?></span>
                <s class="old-price" data-v-old <?= $off ? '' : 'hidden' ?>><?= $off ? money((int) $p['old_price']) : '' ?></s>
                <span class="pill pill-brand" data-v-save <?= $off ? '' : 'hidden' ?>>You save <?= $off ? money((int) $p['old_price'] - (int) $p['price']) : '' ?></span>
            </div>

            <?php if ($variants): ?>
            <div class="variant-picker" data-variant-picker>
                <script type="application/json" data-variants><?= json_encode(array_map(fn ($v) => [
                    'id'     => (int) $v['id'],
                    'colour' => $v['colour'],
                    'option' => $v['option_value'],
                    'price'  => (int) $v['price'],
                    'old'    => (int) $v['old_price'],
                    'stock'  => (int) $v['stock'],
                    'image'  => image_url($v['image'] ?: $p['image']),
                    'url'    => $variantLink($v),
                ], $variants), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>

                <?php if ($colours): ?>
                <fieldset class="variant-group">
                    <legend>Colour <span data-v-colour-name><?= e($selected['colour'] ?? '') ?></span></legend>
                    <div class="swatches">
                        <?php foreach ($colours as $name => $hex):
                            $target = $variantFor($name, $selected['option_value'] ?? null)
                                ?? pick_variant(array_values(array_filter($variants, fn ($v) => $v['colour'] === $name)));
                            $any = array_sum(array_map(fn ($v) => $v['colour'] === $name ? (int) $v['stock'] : 0, $variants)) > 0; ?>
                            <a class="swatch<?= $any ? '' : ' is-out' ?>" href="<?= e($variantLink($target)) ?>" data-colour="<?= e($name) ?>"
                               aria-current="<?= ($selected['colour'] ?? '') === $name ? 'true' : 'false' ?>" aria-label="<?= e($name) ?><?= $any ? '' : ', sold out' ?>">
                                <i style="--c:<?= e($hex) ?>"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <?php endif; ?>

                <?php if ($optionValues): ?>
                <fieldset class="variant-group">
                    <legend><?= e($p['option_label'] ?: 'Option') ?></legend>
                    <div class="option-pills">
                        <?php foreach ($optionValues as $value):
                            $target = $variantFor($selected['colour'] ?? null, $value);
                            $state = !$target ? 'is-none' : ((int) $target['stock'] > 0 ? '' : 'is-out'); ?>
                            <?php if ($target): ?>
                                <a class="option-pill <?= $state ?>" href="<?= e($variantLink($target)) ?>" data-option="<?= e($value) ?>"
                                   aria-current="<?= ($selected['option_value'] ?? null) === $value ? 'true' : 'false' ?>">
                                    <strong><?= e($value) ?></strong><span><?= (int) $target['stock'] > 0 ? money((int) $target['price']) : 'Sold out' ?></span>
                                </a>
                            <?php else: ?>
                                <span class="option-pill is-none" data-option="<?= e($value) ?>" aria-disabled="true"><strong><?= e($value) ?></strong><span>Not in this colour</span></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <span class="stock-note <?= $stock === 0 ? 'out' : ($stock <= 10 ? 'low' : 'ok') ?>" data-v-stock>
                <?= icon('x', 'icon icon-sm sn-out') ?><?= icon('clock', 'icon icon-sm sn-low') ?><?= icon('check', 'icon icon-sm sn-ok') ?>
                <span><?= $stock === 0 ? 'Out of stock' : ($stock <= 10 ? 'Only ' . $stock . ' left, order soon' : 'In stock') ?></span>
            </span>

            <form action="<?= e(url('cart.php')) ?>" method="post" class="stack" data-buy-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <?php if ($selected): ?><input type="hidden" name="variant_id" value="<?= (int) $selected['id'] ?>" data-v-id><?php endif; ?>
                <div class="buy-row">
                    <div class="qty">
                        <button type="button" data-step="-1" aria-label="Decrease quantity"><?= icon('minus', 'icon icon-sm') ?></button>
                        <input type="number" name="qty" value="1" min="1" max="<?= max(1, $stock) ?>" aria-label="Quantity" data-v-qty>
                        <button type="button" data-step="1" aria-label="Increase quantity"><?= icon('plus', 'icon icon-sm') ?></button>
                    </div>
                    <button class="btn btn-primary" type="submit" data-v-buy <?= $stock > 0 ? '' : 'disabled' ?>><?= icon('cart', 'icon icon-sm') ?> Add to cart</button>
                    <button class="btn btn-dark" type="submit" name="buy_now" value="1" data-v-buy <?= $stock > 0 ? '' : 'disabled' ?>>Buy now</button>
                </div>
                <?php if ($inCart): ?><span class="hint"><?= $inCart ?> already in your <a class="link" href="<?= e(url('cart.php')) ?>">cart</a></span><?php endif; ?>
            </form>

            <div class="eta-box">
                <?= icon('truck') ?>
                <div>
                    <strong><?= e($eta['label']) ?> to <?= e($eta['state']) ?></strong>
                    <?php if ($eta['cutoff']): ?>
                        <span>Order within <b data-cutoff="<?= e($eta['cutoff']->format(DATE_ATOM)) ?>"><?= e(time_left($eta['cutoff'])) ?></b> for same-day delivery</span>
                    <?php else: ?>
                        <span><?= $fee['free_threshold'] <= (int) $p['price'] ? 'Free door delivery on this item' : 'Free door delivery over ' . money($fee['free_threshold']) ?></span>
                    <?php endif; ?>
                </div>
                <a class="link" href="#deliver-to">Change</a>
            </div>

            <?php if ($tradeable): ?>
                <a class="swap-nudge" href="<?= e(url('swap.php', ['for' => $p['slug']])) ?>">
                    <?= icon('swap') ?>
                    <span><strong>Trade in and get up to <?= money(trade_in_max_credit()) ?> off</strong><span>Get an instant quote for your old phone, tablet, laptop or watch</span></span>
                    <?= icon('chevron-right', 'icon icon-sm') ?>
                </a>
            <?php endif; ?>

            <?php if ($p['description']): ?>
                <div class="divider"></div>
                <div class="desc">
                    <h2>About this product</h2>
                    <p><?= nl2br(e($p['description'])) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <aside class="card delivery-card" id="deliver-to">
            <h2>Delivery &amp; returns</h2>
            <form method="get" action="<?= e(url('product.php')) ?>" class="deliver-to">
                <input type="hidden" name="slug" value="<?= e($p['slug']) ?>">
                <?php if ($selected): ?><input type="hidden" name="v" value="<?= (int) $selected['id'] ?>" data-v-id><?php endif; ?>
                <label for="deliver-state"><?= icon('map-pin', 'icon icon-sm') ?> Deliver to</label>
                <select class="select" id="deliver-state" name="deliver_to" data-autosubmit-select>
                    <?php foreach (nigeria_states() as $st): ?>
                        <option <?= $st === $eta['state'] ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-sm btn-ghost" type="submit">Update</button></noscript>
            </form>
            <div class="delivery-opt">
                <span class="ico"><?= icon('truck') ?></span>
                <div><strong>Door delivery</strong><span><?= money($fee['door']) ?> · free over <?= money($fee['free_threshold']) ?><br><?= e($eta['label']) ?></span></div>
            </div>
            <div class="delivery-opt">
                <span class="ico"><?= icon('map-pin') ?></span>
                <div><strong>Pickup station</strong><span><?= money($fee['pickup']) ?> · <?= e(str_replace('Arrives', 'ready', $eta['label'])) ?></span></div>
            </div>
            <div class="divider"></div>
            <div class="delivery-opt">
                <span class="ico"><?= icon('shield') ?></span>
                <div><strong>Secure payment</strong><span>Pay by card on Paystack or by bank transfer</span></div>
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
        <div class="section-head"><div><h2>You may also like</h2></div></div>
        <div class="grid-products">
            <?php foreach ($related as $r) echo product_card($r); ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
