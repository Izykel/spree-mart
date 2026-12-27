<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/partials/product-card.php';

$flash = db()->query('SELECT * FROM products WHERE is_flash = 1 AND stock > 0 ORDER BY (old_price - price) / old_price DESC LIMIT 12')->fetchAll();
$latest = db()->query('SELECT * FROM products ORDER BY rating DESC, price DESC LIMIT 12')->fetchAll();
$topRated = db()->query('SELECT * FROM products WHERE rating > 0 ORDER BY rating DESC, rating_count DESC LIMIT 2')->fetchAll();

// Gift finder: every in-stock product with gift tags, filtered here (no JS) and live in the browser
$personas = gift_personas();
$budgets = gift_budgets();
$giftFor = array_key_exists(input('for'), $personas) ? input('for') : '';
$giftBudget = array_key_exists(input('budget'), $budgets) ? input('budget') : '';
$gifts = db()->query("SELECT * FROM products WHERE stock > 0 AND gift_for IS NOT NULL AND gift_for <> '' ORDER BY rating_count DESC")->fetchAll();
$inBudget = function (array $p, string $band) use ($budgets): bool {
    if ($band === '') return true;
    [, $min, $max] = $budgets[$band];
    return (int) $p['price'] >= $min && ($max === null || (int) $p['price'] < $max);
};
$isFor = fn (array $p, string $who) => $who === '' || in_array($who, gift_tags($p), true);
$countGifts = fn (string $who, string $band) => count(array_filter($gifts, fn ($p) => $isFor($p, $who) && $inBudget($p, $band)));
$giftMatches = array_values(array_filter($gifts, fn ($p) => $isFor($p, $giftFor) && $inBudget($p, $giftBudget)));
$giftLink = fn (string $who, string $band) => url('index.php', array_filter(['for' => $who, 'budget' => $band])) . '#gift-finder';

$pageTitle = '';
$catIcons = ['phones-tablets' => 'phone', 'home-appliances' => 'home'];
require __DIR__ . '/partials/header.php';
?>

<section class="hero container">
    <div class="hero-grid">
        <div class="hero-main">
            <h1>Big sprees, <em>small prices.</em></h1>
            <p>The holiday edit is on, with up to 20% off the new iPhone 18 Pro, MacBooks, fine diamonds and solid gold, delivered insured to your door. Pay securely by card or bank transfer.</p>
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
                    <h2>iPhone 18 Pro is here</h2>
                    <p>Now in Cosmic Orange, from $1,199</p>
                </div>
                <span class="link-arrow">Shop iPhone <?= icon('arrow-right', 'icon icon-sm') ?></span>
                <img src="<?= e(url('assets/img/products/iphone-18-pro-max-orange.jpg')) ?>" alt="">
            </a>
            <a class="promo-tile tile-mint" href="<?= e(url('shop.php', ['category' => 'jewelry-gold'])) ?>">
                <div>
                    <h2>Say yes in style</h2>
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
        <div><h2>Shop by category</h2></div>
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


<section class="section container gift-finder" id="gift-finder" data-gift-finder>
    <div class="gift-head">
        <h2>Gifting, sorted.</h2>
        <p>Tell us who’s on your list and how much you’re spreeing. We’ll pull picks that are in stock and ready to ship.</p>
    </div>

    <div class="gift-question">
        <h3>Shopping for</h3>
        <div class="gift-chips" data-gift-group="for">
            <a class="gift-chip" href="<?= e($giftLink('', $giftBudget)) ?>" data-value="" aria-pressed="<?= $giftFor === '' ? 'true' : 'false' ?>">
                <?= icon('sparkle', 'icon icon-sm') ?> Everyone <small data-count><?= $countGifts('', $giftBudget) ?></small>
            </a>
            <?php foreach ($personas as $key => [$label, $ico]): ?>
                <a class="gift-chip" href="<?= e($giftLink($key, $giftBudget)) ?>" data-value="<?= e($key) ?>" aria-pressed="<?= $giftFor === $key ? 'true' : 'false' ?>">
                    <?= icon($ico, 'icon icon-sm') ?> <?= e($label) ?> <small data-count><?= $countGifts($key, $giftBudget) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="gift-question">
        <h3>Spending</h3>
        <div class="gift-chips" data-gift-group="budget">
            <a class="gift-chip" href="<?= e($giftLink($giftFor, '')) ?>" data-value="" aria-pressed="<?= $giftBudget === '' ? 'true' : 'false' ?>">
                No limit <small data-count><?= $countGifts($giftFor, '') ?></small>
            </a>
            <?php foreach ($budgets as $key => [$label, $min, $max]): ?>
                <a class="gift-chip" href="<?= e($giftLink($giftFor, $key)) ?>" data-value="<?= e($key) ?>" data-min="<?= $min ?>" data-max="<?= $max ?? '' ?>" aria-pressed="<?= $giftBudget === (string) $key ? 'true' : 'false' ?>">
                    <?= e($label) ?> <small data-count><?= $countGifts($giftFor, (string) $key) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="gift-results-head">
        <p aria-live="polite"><strong data-gift-total><?= count($giftMatches) ?></strong> pick<span data-gift-plural><?= count($giftMatches) === 1 ? '' : 's' ?></span></p>
        <div class="gift-actions">
            <a class="btn btn-ghost btn-sm" href="<?= e($giftMatches ? url('product.php', ['slug' => $giftMatches[array_rand($giftMatches)]['slug']]) : url('shop.php')) ?>" data-gift-surprise><?= icon('shuffle', 'icon icon-sm') ?> Pick one for me</a>
            <a class="link" href="<?= e(url('shop.php', array_filter(['for' => $giftFor, 'budget' => $giftBudget]))) ?>" data-gift-all>Browse every pick <?= icon('chevron-right', 'icon icon-xs') ?></a>
        </div>
    </div>
    <div class="grid-products gift-grid">
        <?php $shown = 0; foreach ($gifts as $p): $match = $isFor($p, $giftFor) && $inBudget($p, $giftBudget) && $shown++ < 8; ?>
            <div class="gift-item" data-gift data-for="<?= e(implode(',', gift_tags($p))) ?>" data-price="<?= (int) $p['price'] ?>" data-href="<?= e(url('product.php', ['slug' => $p['slug']])) ?>" <?= $match ? '' : 'hidden' ?>>
                <?= product_card($p) ?>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="card empty gift-empty" data-gift-empty <?= $giftMatches ? 'hidden' : '' ?>>
        <div class="empty-icon"><?= icon('gift') ?></div>
        <h3>No picks at this price yet</h3>
        <p>Try another price, or choose “Everyone” to see the full list.</p>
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
        <div><h2>Most loved right now</h2><p>Our highest-rated pieces, from flagship tech to fine jewelry.</p></div>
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
