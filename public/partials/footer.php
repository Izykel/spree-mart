</main>

<section class="perks">
    <div class="container perks-row">
        <div class="perk"><?= icon('truck') ?><div><strong>Fast delivery</strong><span>To your door or a pickup station</span></div></div>
        <div class="perk"><?= icon('shield') ?><div><strong>Secure payment</strong><span>Card or bank transfer</span></div></div>
        <div class="perk"><?= icon('refresh') ?><div><strong>Easy returns</strong><span>7 days to change your mind</span></div></div>
        <div class="perk"><?= icon('headset') ?><div><strong>Real support</strong><span>Mon–Sat, 8am–8pm</span></div></div>
    </div>
</section>

<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <a class="logo logo-light" href="<?= e(url('index.php')) ?>">
                <span class="logo-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8Z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/></svg></span>
                <span class="logo-word">spree<b>mart</b></span>
            </a>
            <p>Big sprees, small prices. Phones, appliances and everyday essentials delivered across Nigeria.</p>
        </div>
        <div>
            <h2>Shop</h2>
            <a href="<?= e(url('shop.php')) ?>">All products</a>
            <a href="<?= e(url('shop.php', ['flash' => 1])) ?>">Flash sales</a>
            <a href="<?= e(url('swap.php')) ?>">Trade in (Swap)</a>
            <a href="<?= e(url('index.php')) ?>#gift-finder">Gift picks</a>
            <?php foreach (array_slice(categories(), 0, 3) as $cat): ?>
                <a href="<?= e(url('shop.php', ['category' => $cat['slug']])) ?>"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
        </div>
        <div>
            <h2>Account</h2>
            <a href="<?= e(url('orders.php')) ?>">My orders</a>
            <a href="<?= e(url('cart.php')) ?>">Cart</a>
            <a href="<?= e(url('login.php')) ?>">Sign in</a>
        </div>
        <div>
            <h2>Help</h2>
            <span>Delivery in 1–5 working days</span>
            <span>Pickup from <?= money(config('delivery')['pickup']) ?></span>
            <span>Returns within 7 days</span>
        </div>
    </div>
    <div class="container footer-bottom">
        <span>© <?= date('Y') ?> SpreeMart. A demo storefront.</span>
    </div>
</footer>

<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= filemtime(PUBLIC_ROOT . '/assets/js/app.js') ?>" defer></script>
</body>
</html>
