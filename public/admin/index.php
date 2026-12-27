<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$stats = db()->query("SELECT
    (SELECT COUNT(*) FROM products) AS products,
    (SELECT COUNT(*) FROM products WHERE stock <= 5) AS low_stock,
    (SELECT COUNT(*) FROM orders) AS orders,
    (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status <> 'cancelled' AND payment_status = 'paid') AS revenue,
    (SELECT COUNT(*) FROM orders WHERE payment_status = 'awaiting_confirmation' AND status <> 'cancelled') AS to_confirm")->fetch();

$products = db()->query('SELECT p.*, c.name AS category_name FROM products p
                         LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC')->fetchAll();

$pageTitle = 'Admin · Products';
$adminPage = 'products';
require __DIR__ . '/../partials/header.php';
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head">
            <div><h1>Products</h1></div>
            <a class="btn btn-primary" href="<?= e(url('admin/product.php')) ?>"><?= icon('plus', 'icon icon-sm') ?> Add product</a>
        </div>

        <div class="stats">
            <div class="card stat"><span>Revenue (paid)</span><strong><?= money((int) $stats['revenue']) ?></strong></div>
            <a class="card stat" href="<?= e(url('admin/orders.php')) ?>"><span>Orders<?= $stats['to_confirm'] ? ' · ' . (int) $stats['to_confirm'] . ' to confirm' : '' ?></span><strong style="<?= $stats['to_confirm'] ? 'color:var(--brand)' : '' ?>"><?= (int) $stats['orders'] ?></strong></a>
            <div class="card stat"><span>Products</span><strong><?= (int) $stats['products'] ?></strong></div>
            <div class="card stat"><span>Low stock (≤5)</span><strong style="<?= $stats['low_stock'] ? 'color:var(--brand)' : '' ?>"><?= (int) $stats['low_stock'] ?></strong></div>
        </div>

        <div class="card table-card">
            <?php if (!$products): ?>
                <div class="empty"><div class="empty-icon"><?= icon('package') ?></div><h3>No products yet</h3>
                    <a class="btn btn-primary" href="<?= e(url('admin/product.php')) ?>">Add your first product</a></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td>
                                <div class="prod-cell">
                                    <img src="<?= e(image_url($p['image'])) ?>" alt="">
                                    <div>
                                        <strong><?= e($p['name']) ?></strong>
                                        <?php if ($p['is_flash']): ?><span class="pill pill-brand" style="margin-top:4px"><?= icon('bolt', 'icon icon-xs') ?> Flash</span><?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($p['category_name'] ?? '—') ?></td>
                            <td>
                                <?php $opts = variant_summary($p); ?>
                                <strong><?= $opts && $opts['min'] < $opts['max'] ? 'From ' : '' ?><?= money((int) $p['price']) ?></strong>
                                <?php if ($opts): ?><div class="hint"><?= $opts['count'] ?> options</div><?php endif; ?>
                                <?php if (discount_percent($p)): ?><div class="hint">-<?= discount_percent($p) ?>%</div><?php endif; ?>
                            </td>
                            <td>
                                <?php $s = (int) $p['stock']; ?>
                                <span class="pill <?= $s === 0 ? 'pill-danger' : ($s <= 5 ? 'pill-warn' : 'pill-ok') ?>"><?= $s ?></span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/product.php', ['id' => $p['id']])) ?>"><?= icon('edit', 'icon icon-sm') ?> Edit</a>
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/variants.php', ['product' => $p['id']])) ?>"><?= icon('tag', 'icon icon-sm') ?> Options</a>
                                    <form action="<?= e(url('admin/delete.php')) ?>" method="post" data-confirm="Delete “<?= e($p['name']) ?>”? This cannot be undone.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button class="btn btn-danger btn-sm" type="submit" aria-label="Delete"><?= icon('trash', 'icon icon-sm') ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
