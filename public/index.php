<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/partials/product-card.php';

$flash = db()->query('SELECT * FROM products WHERE is_flash = 1 AND stock > 0 ORDER BY (old_price - price) / old_price DESC LIMIT 12')->fetchAll();
$latest = db()->query('SELECT * FROM products ORDER BY rating DESC, price DESC LIMIT 12')->fetchAll();
$topRated = db()->query('SELECT * FROM products WHERE rating > 0 ORDER BY rating DESC, rating_count DESC LIMIT 2')->fetchAll();

$pageTitle = '';
$catIcons = ['phones-tablets' => 'phone', 'home-appliances' => 'home'];
require __DIR__ . '/partials/header.php';
?>

<section class="hero container">
    <div class="hero-grid">
        <div class="hero-main">
            <span class="eyebrow">The holiday edit · up to 20% off</span>
            <h1>Big sprees, <em>small prices.</em></h1>
            <p>The new iPhone 18 Pro, MacBooks, fine diamonds and solid gold, delivered insured to your door. Pay securely by card or bank transfer.</p>
            <div class="hero-cta">
                <a class="btn btn-primary btn-lg" href="<?= e(url('shop.php')) ?>">Start shopping <?= icon('arrow-right', 'icon icon-sm') ?></a>
                <a class="btn btn-ghost btn-lg" href="<?= e(url('shop.php', ['flash' => 1])) ?>"><?= icon('bolt', 'icon icon-sm') ?> Flash deals</a>
            </div>
            <?php if (count($topRated) === 2): ?>
                <div class="hero-stack" aria-hidden="true">
                    <?php foreach ($topRated as $p): ?>
                        <a class="hero-chip" href="<?= e(url('product.php', ['slug' => $p['slug']])) ?>" tabindex="-1">
                            <img src="<?= e(image_url($p['image'])) ?>" alt="">
                            <span><?= money((int) $p['price']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="hero-side">
            <a class="promo-tile tile-peach" href="<?= e(url('shop.php', ['category' => 'phones-tablets'])) ?>">
                <div>
                    <h3>iPhone 18 Pro is here</h3>
                    <p>Now in Cosmic Orange, from $1,199</p>
                </div>
                <span class="link-arrow">Shop iPhone <?= icon('arrow-right', 'icon icon-sm') ?></span>
                <img src="<?= e(url('assets/img/products/iphone-18-pro-max-orange.jpg')) ?>" alt="">
            </a>
            <a class="promo-tile tile-mint" href="<?= e(url('shop.php', ['category' => 'jewelry-gold'])) ?>">
                <div>
                    <h3>Say yes in style</h3>
                    <p>Certified diamonds and 18k gold, insured delivery</p>
                </div>
                <span class="link-arrow">Shop fine jewelry <?= icon('arrow-right', 'icon icon-sm') ?></span>
                <img src="<?= e(url('assets/img/products/halo-engagement-ring.jpg')) ?>" alt="">
            </a>
        </div>
    </div>
</section>

<section class="section container">
    <div class="section-head">
        <div><span class="eyebrow">Browse</span><h2>Shop by category</h2></div>
        <a class="link" href="<?= e(url('shop.php')) ?>">View all</a>
    </div>
    <div class="cat-rail">
        <?php foreach (categories() as $cat): ?>
            <a class="cat-tile" href="<?= e(url('shop.php', ['category' => $cat['slug']])) ?>">
                <span class="cat-thumb">
                    <?php if ($cat['image']): ?>
                        <img src="<?= e(url($cat['image'])) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <?= icon($catIcons[$cat['slug']] ?? 'tag') ?>
                    <?php endif; ?>
                </span>
                <?= e($cat['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($flash): ?>
<section class="section container">
    <div class="flash-panel">
        <div class="flash-head">
            <span class="flash-title"><?= icon('bolt') ?> Flash Sales</span>
            <span class="countdown-wrap" style="display:flex;align-items:center;gap:10px">Ends in <?= countdown_html() ?></span>
            <a class="link-arrow" href="<?= e(url('shop.php', ['flash' => 1])) ?>">See all <?= icon('chevron-right', 'icon icon-sm') ?></a>
        </div>
        <div class="flash-body rail">
            <button class="rail-btn prev" type="button" aria-label="Previous"><?= icon('chevron-left') ?></button>
            <div class="rail-track">
                <?php foreach ($flash as $p) echo product_card($p, true); ?>
            </div>
            <button class="rail-btn next" type="button" aria-label="Next"><?= icon('chevron-right') ?></button>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section container">
    <div class="section-head">
        <div><span class="eyebrow">The premium edit</span><h2>Most loved right now</h2><p>Our highest-rated pieces, from flagship tech to fine jewelry.</p></div>
        <a class="link" href="<?= e(url('shop.php')) ?>">See all</a>
    </div>
    <?php if ($latest): ?>
        <div class="grid-products">
            <?php foreach ($latest as $p) echo product_card($p); ?>
        </div>
    <?php else: ?>
        <div class="card empty">
            <div class="empty-icon"><?= icon('package') ?></div>
            <h3>No products yet</h3>
            <p>Products added in the admin dashboard will appear here.</p>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
