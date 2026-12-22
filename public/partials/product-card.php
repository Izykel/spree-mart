<?php
/**
 * Renders one product card.
 * @param array $p       product row
 * @param bool  $showStock show a "items left" bar (flash sale)
 */
function product_card(array $p, bool $showStock = false): string
{
    $off = discount_percent($p);
    $href = url('product.php', ['slug' => $p['slug']]);
    ob_start(); ?>
    <article class="card product-card">
        <a class="product-media" href="<?= e($href) ?>">
            <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="300" height="300">
            <?php if ($off): ?><span class="pill pill-deal">-<?= $off ?>%</span><?php endif; ?>
            <?php if ((int) $p['stock'] === 0): ?><span class="pill pill-muted sold-out">Sold out</span><?php endif; ?>
        </a>
        <div class="product-body">
            <?php if (!empty($p['brand'])): ?><span class="product-brand"><?= e($p['brand']) ?></span><?php endif; ?>
            <a class="product-name" href="<?= e($href) ?>"><?= e($p['name']) ?></a>
            <?php if ((float) $p['rating'] > 0): ?>
                <div class="rating-row"><?= stars((float) $p['rating']) ?><span>(<?= (int) $p['rating_count'] ?>)</span></div>
            <?php endif; ?>
            <div class="price-row">
                <span class="price"><?= money((int) $p['price']) ?></span>
                <?php if ($off): ?><s class="old-price"><?= money((int) $p['old_price']) ?></s><?php endif; ?>
            </div>
            <?php if ($showStock): $left = (int) $p['stock']; ?>
                <div class="stock-meter" style="--fill:<?= max(6, min(100, $left * 2)) ?>%">
                    <span><?= $left ?> items left</span><i></i>
                </div>
            <?php endif; ?>
            <?php if ((int) $p['stock'] > 0): ?>
                <form action="<?= e(url('cart.php')) ?>" method="post" class="quick-add">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                    <button class="btn btn-soft btn-block btn-sm" type="submit"><?= icon('cart', 'icon icon-sm') ?> Add to cart</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
    <?php return ob_get_clean();
}
