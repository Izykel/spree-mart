<?php
/** @var string $pageTitle */
require_once __DIR__ . '/icons.php';
$user = current_user();
$cartCount = cart_count();
$activeCategory = $activeCategory ?? '';
$q = $_GET['q'] ?? '';
$q = is_string($q) ? $q : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(($pageTitle ?? '') !== '' ? $pageTitle . ' · SpreeMart' : 'SpreeMart · Big sprees, small prices') ?></title>
    <meta name="description" content="SpreeMart: phones, appliances and everyday essentials at great prices, delivered fast. Pay securely by card or bank transfer.">
    <link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Schibsted+Grotesk:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= filemtime(PUBLIC_ROOT . '/assets/css/app.css') ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>

<div class="announce">
    <div class="container announce-row">
        <span><?= icon('truck', 'icon icon-sm') ?> Free door delivery on orders over <?= money(config('delivery')['free_threshold']) ?></span>
        <span class="hide-sm"><?= icon('shield', 'icon icon-sm') ?> Secure card &amp; bank transfer</span>
        <span class="hide-sm"><?= icon('refresh', 'icon icon-sm') ?> 7-day easy returns</span>
    </div>
</div>

<header class="site-header">
    <div class="container header-row">
        <button class="icon-btn menu-toggle" type="button" data-menu-toggle aria-label="Open categories" aria-expanded="false">
            <?= icon('menu') ?>
        </button>

        <a class="logo" href="<?= e(url('index.php')) ?>" aria-label="SpreeMart home">
            <span class="logo-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8Z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/></svg></span>
            <span class="logo-word">spree<b>mart</b></span>
        </a>

        <form class="search" action="<?= e(url('shop.php')) ?>" method="get" role="search">
            <?= icon('search', 'icon search-icon') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search phones, appliances, brands…" aria-label="Search products">
            <button class="btn btn-primary btn-sm" type="submit">Search</button>
        </form>

        <nav class="header-actions" aria-label="Account">
            <details class="account-menu">
                <summary class="action">
                    <?= icon('user') ?>
                    <span class="action-label"><?= $user ? 'Hi, ' . e(strtok($user['name'], ' ')) : 'Account' ?></span>
                    <?= icon('chevron-down', 'icon icon-xs chevron') ?>
                </summary>
                <div class="menu-panel">
                    <?php if ($user): ?>
                        <div class="menu-head">
                            <strong><?= e($user['name']) ?></strong>
                            <span><?= e($user['email']) ?></span>
                        </div>
                        <a href="<?= e(url('orders.php')) ?>"><?= icon('package') ?> My orders</a>
                        <?php if ($user['role'] === 'admin'): ?>
                            <a href="<?= e(url('admin/index.php')) ?>"><?= icon('grid') ?> Admin dashboard</a>
                        <?php endif; ?>
                        <form action="<?= e(url('logout.php')) ?>" method="post">
                            <?= csrf_field() ?>
                            <button type="submit"><?= icon('logout') ?> Sign out</button>
                        </form>
                    <?php else: ?>
                        <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Sign in</a>
                        <a class="btn btn-ghost btn-block" href="<?= e(url('register.php')) ?>">Create an account</a>
                        <a href="<?= e(url('orders.php')) ?>"><?= icon('package') ?> My orders</a>
                    <?php endif; ?>
                </div>
            </details>

            <a class="action cart-link" href="<?= e(url('cart.php')) ?>" aria-label="Cart, <?= $cartCount ?> items">
                <span class="cart-icon"><?= icon('cart') ?><?php if ($cartCount): ?><span class="badge"><?= $cartCount ?></span><?php endif; ?></span>
                <span class="action-label">Cart</span>
            </a>
        </nav>
    </div>

    <nav class="cat-nav" data-menu aria-label="Categories">
        <div class="container cat-nav-row">
            <a href="<?= e(url('shop.php')) ?>" class="<?= $activeCategory === 'all' ? 'active' : '' ?>">All products</a>
            <a href="<?= e(url('shop.php', ['flash' => 1])) ?>" class="flash-link <?= $activeCategory === 'flash' ? 'active' : '' ?>"><?= icon('bolt', 'icon icon-sm') ?> Flash sales</a>
            <a href="<?= e(url('swap.php')) ?>" class="<?= $activeCategory === 'swap' ? 'active' : '' ?>"><?= icon('swap', 'icon icon-sm') ?> Swap</a>
            <a href="<?= e(url('index.php')) ?>#gift-finder"><?= icon('gift', 'icon icon-sm') ?> Gift picks</a>
            <?php foreach (categories() as $cat): ?>
                <a href="<?= e(url('shop.php', ['category' => $cat['slug']])) ?>" class="<?= $activeCategory === $cat['slug'] ? 'active' : '' ?>"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
</header>

<main id="main">
<?php $flashes = take_flashes(); if ($flashes): ?>
    <div class="container toasts">
        <?php foreach ($flashes as $f): ?>
            <div class="toast toast-<?= e($f['type']) ?>" role="status" data-toast>
                <?= icon($f['type'] === 'error' ? 'x' : 'check', 'icon icon-sm') ?>
                <span><?= e($f['message']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
