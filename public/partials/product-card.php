<?php
/**
 * Renders one product card.
 * @param array $p         product row
 * @param bool  $showStock show a "items left" bar (flash sale)
 */
function product_card(array $p, bool $showStock = false): string
{
    static $eta = null;
    $eta ??= delivery_estimate();

    $off = discount_percent($p);
    $href = url('product.php', ['slug' => $p['slug']]);
    $options = variant_summary($p);
    $stock = (int) $p['stock'];
    $colours = $options['colours'] ?? [];
    ob_start(); ?>
    <article class="card product-card">
        <a class="product-media" href="<?= e($href) ?>">
            <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="300" height="300">
            <span class="card-badges">
                <?php if ($off): ?><span class="pill pill-deal">-<?= $off ?>%</span><?php endif; ?>
                <?php if (!empty($p['is_new'])): ?><span class="pill pill-new">New</span><?php endif; ?>
            </span>
            <?php if ($stock === 0): ?>
                <span class="pill pill-muted card-flag">Sold out</span>
            <?php elseif ($stock <= 5 && !$showStock): ?>
                <span class="pill pill-warn card-flag">Only <?= $stock ?> left</span>
            <?php endif; ?>
        </a>
        <div class="product-body">
            <?php if (!empty($p['brand'])): ?><span class="product-brand"><?= e($p['brand']) ?></span><?php endif; ?>
            <a class="product-name" href="<?= e($href) ?>"><?= e($p['name']) ?></a>
            <?php if (count($colours) > 1): ?>
                <span class="swatch-dots" aria-label="<?= count($colours) ?> colour<?= count($colours) === 1 ? '' : 's' ?>: <?= e(implode(', ', array_keys($colours))) ?>">
                    <?php foreach (array_slice($colours, 0, 5, true) as $name => $hex): ?><i style="--c:<?= e($hex) ?>" title="<?= e($name) ?>"></i><?php endforeach; ?>
                    <?php if (count($colours) > 5): ?><small>+<?= count($colours) - 5 ?></small><?php endif; ?>
                </span>
            <?php endif; ?>
            <?php if ((float) $p['rating'] > 0): ?>
                <div class="rating-row"><?= stars((float) $p['rating']) ?><span>(<?= (int) $p['rating_count'] ?>)</span></div>
            <?php endif; ?>
            <div class="price-row">
                <?php if ($options && $options['min'] < $options['max']): ?><span class="from">From</span><?php endif; ?>
                <span class="price"><?= money((int) $p['price']) ?></span>
                <?php if ($off): ?><s class="old-price"><?= money((int) $p['old_price']) ?></s><?php endif; ?>
            </div>
            <?php if ($off): ?><span class="save-line">Save <?= money((int) $p['old_price'] - (int) $p['price']) ?></span><?php endif; ?>
            <?php if ($showStock): $left = $stock; ?>
                <div class="stock-meter" style="--fill:<?= max(6, min(100, $left * 2)) ?>%">
                    <span><?= $left ?> items left</span><i></i>
                </div>
            <?php elseif ($stock > 0): ?>
                <span class="eta-line"><?= icon('truck', 'icon icon-xs') ?> <?= e($eta['short']) ?></span>
            <?php endif; ?>
            <?php if ($stock > 0 && $options && $options['count'] > 1): ?>
                <a class="btn btn-soft btn-block btn-sm quick-add" href="<?= e($href) ?>">Choose options <?= icon('chevron-right', 'icon icon-xs') ?></a>
            <?php elseif ($stock > 0): ?>
                <form action="<?= e(url('cart.php')) ?>" method="post" class="quick-add">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                    <?php if ($options): ?><input type="hidden" name="variant_id" value="<?= (int) product_variants((int) $p['id'])[0]['id'] ?>"><?php endif; ?>
                    <button class="btn btn-soft btn-block btn-sm" type="submit"><?= icon('cart', 'icon icon-sm') ?> Add to cart</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
    <?php return ob_get_clean();
}
