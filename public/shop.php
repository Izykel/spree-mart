<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/partials/product-card.php';

$q = input('q');
$categorySlug = input('category');
$flashOnly = input('flash') === '1';
$inStock = input('instock') === '1';
$giftFor = array_key_exists(input('for'), gift_personas()) ? input('for') : '';
$budget = array_key_exists(input('budget'), gift_budgets()) ? input('budget') : '';
$sort = input('sort', 'popular');
$page = max(1, (int) input('page', '1'));
$perPage = 12;

$sorts = [
    'popular'    => ['Most popular', 'p.rating_count DESC, p.id DESC'],
    'newest'     => ['Newest', 'p.created_at DESC, p.id DESC'],
    'price_asc'  => ['Price: low to high', 'p.price ASC'],
    'price_desc' => ['Price: high to low', 'p.price DESC'],
    'discount'   => ['Biggest discount', '(COALESCE(p.old_price, p.price) - p.price) / COALESCE(p.old_price, p.price) DESC'],
];
if (!isset($sorts[$sort])) {
    $sort = 'popular';
}

$category = null;
foreach (categories() as $c) {
    if ($c['slug'] === $categorySlug) {
        $category = $c;
    }
}

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.brand LIKE ? OR p.description LIKE ? OR c.name LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($category) {
    $where[] = 'p.category_id = ?';
    $params[] = $category['id'];
}
if ($flashOnly) {
    $where[] = 'p.is_flash = 1';
}
if ($inStock) {
    $where[] = 'p.stock > 0';
}
if ($giftFor !== '') {
    $where[] = 'FIND_IN_SET(?, p.gift_for)';
    $params[] = $giftFor;
}
if ($budget !== '') {
    [, $min, $max] = gift_budgets()[$budget];
    $where[] = 'p.price >= ?' . ($max !== null ? ' AND p.price < ?' : '');
    $params[] = $min;
    if ($max !== null) $params[] = $max;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = "FROM products p LEFT JOIN categories c ON c.id = p.category_id $whereSql";

$count = db()->prepare("SELECT COUNT(*) $from");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare("SELECT p.* $from ORDER BY {$sorts[$sort][1]} LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$products = $stmt->fetchAll();

$counts = db()->query('SELECT category_id, COUNT(*) n FROM products GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR);

// Keep the current filters when building links
$state = array_filter(['q' => $q, 'category' => $category['slug'] ?? '', 'flash' => $flashOnly ? 1 : '', 'instock' => $inStock ? 1 : '', 'for' => $giftFor, 'budget' => $budget, 'sort' => $sort !== 'popular' ? $sort : '']);
$link = fn (array $changes) => url('shop.php', array_filter(array_merge($state, $changes), fn ($v) => $v !== '' && $v !== null));

if ($q !== '') {
    $heading = 'Results for “' . $q . '”';
} elseif ($flashOnly) {
    $heading = 'Flash sales';
} elseif ($giftFor !== '' && !$category) {
    $heading = 'Gifts for: ' . gift_personas()[$giftFor][0];
} elseif ($budget !== '' && !$category) {
    $heading = 'Gifts ' . lcfirst(gift_budgets()[$budget][0]);
} else {
    $heading = $category['name'] ?? 'All products';
}
$pageTitle = $heading;
$activeCategory = $flashOnly ? 'flash' : ($category['slug'] ?? ($q === '' ? 'all' : ''));
require __DIR__ . '/partials/header.php';
?>

<div class="container">
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb">
            <a href="<?= e(url('index.php')) ?>">Home</a><?= icon('chevron-right') ?>
            <a href="<?= e(url('shop.php')) ?>">Shop</a>
            <?php if ($category): ?><?= icon('chevron-right') ?><span><?= e($category['name']) ?></span><?php endif; ?>
        </nav>
        <h1><?= e($heading) ?></h1>
        <?php if ($flashOnly): ?><p>Prices this low end in <?= countdown_html() ?></p><?php endif; ?>
    </div>

    <div class="shop-layout">
        <aside class="card filters" aria-label="Filters">
            <div>
                <h2>Category</h2>
                <div class="filter-list">
                    <a href="<?= e($link(['category' => ''])) ?>" class="<?= !$category ? 'active' : '' ?>">All <span><?= array_sum($counts) ?></span></a>
                    <?php foreach (categories() as $c): ?>
                        <a href="<?= e($link(['category' => $c['slug'], 'page' => ''])) ?>" class="<?= ($category['id'] ?? 0) === $c['id'] ? 'active' : '' ?>">
                            <?= e($c['name']) ?> <span><?= (int) ($counts[$c['id']] ?? 0) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h2>Show</h2>
                <div class="filter-list">
                    <a href="<?= e($link(['flash' => $flashOnly ? '' : 1])) ?>" class="<?= $flashOnly ? 'active' : '' ?>">Flash sale items</a>
                    <a href="<?= e($link(['instock' => $inStock ? '' : 1])) ?>" class="<?= $inStock ? 'active' : '' ?>">In stock only</a>
                </div>
            </div>
            <div>
                <h2>Shopping for</h2>
                <div class="filter-list">
                    <?php foreach (gift_personas() as $key => [$label]): ?>
                        <a href="<?= e($link(['for' => $giftFor === $key ? '' : $key, 'page' => ''])) ?>" class="<?= $giftFor === $key ? 'active' : '' ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h2>Spending</h2>
                <div class="filter-list">
                    <?php foreach (gift_budgets() as $key => [$label]): ?>
                        <a href="<?= e($link(['budget' => $budget === (string) $key ? '' : $key, 'page' => ''])) ?>" class="<?= $budget === (string) $key ? 'active' : '' ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>

        <section>
            <div class="toolbar">
                <span class="count"><?= $total ?> product<?= $total === 1 ? '' : 's' ?></span>
                <form method="get" action="<?= e(url('shop.php')) ?>">
                    <?php foreach ($state as $k => $v): if ($k !== 'sort'): ?>
                        <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
                    <?php endif; endforeach; ?>
                    <label class="sr-only" for="sort">Sort by</label>
                    <select class="select" id="sort" name="sort" onchange="this.form.submit()" style="height:42px;min-width:200px">
                        <?php foreach ($sorts as $key => [$label]): ?>
                            <option value="<?= e($key) ?>" <?= $key === $sort ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-sm btn-dark">Sort</button></noscript>
                </form>
            </div>

            <?php if ($q !== '' || $category || $flashOnly || $inStock || $giftFor !== '' || $budget !== ''): ?>
                <div class="chip-row" style="margin-bottom:16px">
                    <?php if ($q !== ''): ?><a class="chip" href="<?= e($link(['q' => ''])) ?>">“<?= e($q) ?>” <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <?php if ($category): ?><a class="chip" href="<?= e($link(['category' => ''])) ?>"><?= e($category['name']) ?> <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <?php if ($flashOnly): ?><a class="chip" href="<?= e($link(['flash' => ''])) ?>">Flash sale <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <?php if ($inStock): ?><a class="chip" href="<?= e($link(['instock' => ''])) ?>">In stock <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <?php if ($giftFor !== ''): ?><a class="chip" href="<?= e($link(['for' => ''])) ?>">For: <?= e(gift_personas()[$giftFor][0]) ?> <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <?php if ($budget !== ''): ?><a class="chip" href="<?= e($link(['budget' => ''])) ?>"><?= e(gift_budgets()[$budget][0]) ?> <?= icon('x', 'icon icon-xs') ?></a><?php endif; ?>
                    <a class="link" style="font-size:13px;align-self:center;margin-left:6px" href="<?= e(url('shop.php')) ?>">Clear all</a>
                </div>
            <?php endif; ?>

            <?php if ($products): ?>
                <div class="grid-products">
                    <?php foreach ($products as $p) echo product_card($p, $flashOnly); ?>
                </div>
                <?php if ($pages > 1): ?>
                    <nav class="chip-row" style="justify-content:center;margin-top:28px" aria-label="Pages">
                        <?php for ($i = 1; $i <= $pages; $i++): ?>
                            <a class="chip" href="<?= e($link(['page' => $i])) ?>" <?= $i === $page ? 'style="background:var(--ink);color:#fff;border-color:var(--ink)" aria-current="page"' : '' ?>><?= $i ?></a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="card empty">
                    <div class="empty-icon"><?= icon('search') ?></div>
                    <h2>Nothing here yet</h2>
                    <p><?= $q !== '' ? 'No products match your search. Try a different word or browse a category.' : 'There are no products in this category yet. Check back soon.' ?></p>
                    <a class="btn btn-dark" href="<?= e(url('shop.php')) ?>">Browse all products</a>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
