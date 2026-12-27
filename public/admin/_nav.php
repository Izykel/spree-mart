<?php if (!function_exists('icon')) { http_response_code(404); exit; } ?>
<?php $adminPage = $adminPage ?? ''; ?>
<nav class="card admin-nav" aria-label="Admin">
    <a href="<?= e(url('admin/index.php')) ?>" class="<?= $adminPage === 'products' ? 'active' : '' ?>"><?= icon('grid') ?> Products</a>
    <a href="<?= e(url('admin/product.php')) ?>" class="<?= $adminPage === 'new' ? 'active' : '' ?>"><?= icon('plus') ?> Add product</a>
    <a href="<?= e(url('admin/orders.php')) ?>" class="<?= $adminPage === 'orders' ? 'active' : '' ?>"><?= icon('package') ?> Orders</a>
    <?php $pendingSwaps = (int) db()->query("SELECT COUNT(*) FROM trade_ins WHERE status = 'pending'")->fetchColumn(); ?>
    <a href="<?= e(url('admin/trade-ins.php')) ?>" class="<?= $adminPage === 'trade-ins' ? 'active' : '' ?>"><?= icon('swap') ?> Trade-ins<?php if ($pendingSwaps): ?> <span class="nav-count"><?= $pendingSwaps ?></span><?php endif; ?></a>
    <a href="<?= e(url('admin/banks.php')) ?>" class="<?= $adminPage === 'banks' ? 'active' : '' ?>"><?= icon('bank') ?> Bank accounts</a>
    <a href="<?= e(url('index.php')) ?>"><?= icon('home') ?> View store</a>
</nav>
