<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$stmt = db()->prepare('SELECT * FROM products WHERE id = ?');
$stmt->execute([(int) input('product')]);
$product = $stmt->fetch();
if (!$product) {
    flash('error', 'Product not found.');
    redirect('admin/index.php');
}
$pid = (int) $product['id'];

$load = function () use ($pid) {
    $s = db()->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order, id');
    $s->execute([$pid]);
    return $s->fetchAll();
};
$variants = $load();

// Photos the admin can pick for an option: the store's product photos and uploads
$images = array_merge(
    array_map(fn ($f) => 'assets/img/products/' . basename($f), glob(PUBLIC_ROOT . '/assets/img/products/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: []),
    array_map(fn ($f) => 'uploads/' . basename($f), glob(PUBLIC_ROOT . '/uploads/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [])
);

$optionLabel = input('option_label', $product['option_label'] ?? '');
$rows = [];
$errors = [];

/** Read and check one row of the form; returns [clean values, error message|null]. */
$readRow = function (array $r) use ($images): array {
    $clean = [
        'colour'       => trim((string) ($r['colour'] ?? '')),
        'colour_hex'   => trim((string) ($r['colour_hex'] ?? '')),
        'option_value' => trim((string) ($r['option_value'] ?? '')),
        'price'        => trim((string) ($r['price'] ?? '')),
        'old_price'    => trim((string) ($r['old_price'] ?? '')),
        'stock'        => trim((string) ($r['stock'] ?? '')),
        'image'        => (string) ($r['image'] ?? ''),
        'remove'       => !empty($r['remove']),
    ];
    if ($clean['remove']) return [$clean, null];
    $price = parse_dollars($clean['price']);
    $old = $clean['old_price'] !== '' ? parse_dollars($clean['old_price']) : null;
    if ($clean['colour'] === '' && $clean['option_value'] === '') return [$clean, 'Give it a colour, an option, or both.'];
    if (mb_strlen($clean['colour']) > 40 || mb_strlen($clean['option_value']) > 40) return [$clean, 'Keep names under 40 characters.'];
    if ($clean['colour'] !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $clean['colour_hex'])) return [$clean, 'Pick a swatch colour for “' . $clean['colour'] . '”.'];
    if (!$price || $price > 100000000) return [$clean, 'Enter a price up to $1,000,000.'];
    if ($clean['old_price'] !== '' && (!$old || $old <= $price || $old > 100000000)) return [$clean, 'The original price must be higher than the price.'];
    if (!ctype_digit($clean['stock']) || (int) $clean['stock'] > 999999) return [$clean, 'Stock must be a whole number up to 999,999.'];
    if ($clean['image'] !== '' && !in_array($clean['image'], $images, true)) return [$clean, 'Choose a photo from the list.'];
    $clean['price'] = $price;
    $clean['old_price'] = $old;
    return [$clean, null];
};

if (is_post()) {
    verify_csrf();
    if (mb_strlen($optionLabel) > 30) $errors['label'] = 'Keep the option name under 30 characters.';

    $seen = [];
    foreach ((array) ($_POST['rows'] ?? []) as $id => $r) {
        if (!is_array($r)) continue;
        [$clean, $err] = $readRow($r);
        $rows[(int) $id] = $clean;
        if ($err) $errors[(int) $id] = $err;
        $pair = mb_strtolower($clean['colour'] . '|' . $clean['option_value']);
        if (!$clean['remove'] && isset($seen[$pair])) $errors[(int) $id] = 'Two options can’t have the same colour and value.';
        $seen[$pair] = true;
    }
    $new = (array) ($_POST['new'] ?? []);
    $addNew = trim(implode('', array_map(fn ($k) => (string) ($new[$k] ?? ''), ['colour', 'option_value', 'price', 'stock']))) !== '';
    if ($addNew) {
        [$newClean, $err] = $readRow($new);
        if ($err) $errors['new'] = $err;
        $pair = mb_strtolower($newClean['colour'] . '|' . $newClean['option_value']);
        if (!$err && isset($seen[$pair])) $errors['new'] = 'That colour and value already exist.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE products SET option_label = ? WHERE id = ?')->execute([$optionLabel !== '' ? $optionLabel : null, $pid]);
        $upd = $pdo->prepare('UPDATE product_variants SET colour=?, colour_hex=?, option_value=?, price=?, old_price=?, stock=?, image=? WHERE id=? AND product_id=?');
        $del = $pdo->prepare('DELETE FROM product_variants WHERE id = ? AND product_id = ?');
        foreach ($rows as $id => $c) {
            if ($c['remove']) {
                $del->execute([$id, $pid]);
                continue;
            }
            $upd->execute([$c['colour'] ?: null, $c['colour'] !== '' ? strtolower($c['colour_hex']) : null, $c['option_value'] ?: null,
                $c['price'], $c['old_price'], (int) $c['stock'], $c['image'] ?: null, $id, $pid]);
        }
        if ($addNew) {
            $pdo->prepare('INSERT INTO product_variants (product_id, colour, colour_hex, option_value, price, old_price, stock, image, sort_order)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(v.sort_order), 0) + 1 FROM product_variants v WHERE v.product_id = ?))')
                ->execute([$pid, $newClean['colour'] ?: null, $newClean['colour'] !== '' ? strtolower($newClean['colour_hex']) : null,
                    $newClean['option_value'] ?: null, $newClean['price'], $newClean['old_price'], (int) $newClean['stock'], $newClean['image'] ?: null, $pid]);
        }
        $pdo->commit();
        sync_product_from_variants($pid);
        flash('success', 'Options saved. The store now shows the new prices and stock.');
        redirect('admin/variants.php', ['product' => $pid]);
    }
}

// Re-show what was typed after an error, otherwise what's stored
$display = [];
foreach ($variants as $v) {
    $id = (int) $v['id'];
    $display[$id] = $rows[$id] ?? [
        'colour' => $v['colour'] ?? '', 'colour_hex' => $v['colour_hex'] ?? '', 'option_value' => $v['option_value'] ?? '',
        'price' => cents_to_input((int) $v['price']), 'old_price' => cents_to_input($v['old_price'] !== null ? (int) $v['old_price'] : null),
        'stock' => (string) $v['stock'], 'image' => $v['image'] ?? '', 'remove' => false,
    ];
    foreach (['price', 'old_price'] as $k) {
        if (is_int($display[$id][$k])) $display[$id][$k] = cents_to_input($display[$id][$k]);
    }
}
$newRow = is_post() ? array_merge(['colour' => '', 'colour_hex' => '#e4e4e2', 'option_value' => '', 'price' => '', 'old_price' => '', 'stock' => '', 'image' => ''], (array) ($_POST['new'] ?? []))
                    : ['colour' => '', 'colour_hex' => '#e4e4e2', 'option_value' => '', 'price' => '', 'old_price' => '', 'stock' => '', 'image' => ''];

$pageTitle = 'Admin · Options';
$adminPage = 'products';
require __DIR__ . '/../partials/header.php';

$imageSelect = function (string $name, string $current) use ($images): string {
    $html = '<select class="select" name="' . e($name) . '"><option value="">Main product photo</option>';
    foreach ($images as $img) {
        $html .= '<option value="' . e($img) . '"' . ($img === $current ? ' selected' : '') . '>' . e(basename($img)) . '</option>';
    }
    return $html . '</select>';
};
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head">
            <div>
                <nav class="crumbs"><a href="<?= e(url('admin/index.php')) ?>">Products</a><?= icon('chevron-right') ?><a href="<?= e(url('admin/product.php', ['id' => $pid])) ?>"><?= e($product['name']) ?></a></nav>
                <h1>Colours &amp; options</h1>
            </div>
            <a class="btn btn-ghost" href="<?= e(url('product.php', ['slug' => $product['slug']])) ?>">View in store</a>
        </div>

        <form class="card admin-form" method="post" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="product" value="<?= $pid ?>">
            <?php if ($errors): ?><div class="alert alert-error"><?= icon('x', 'icon icon-sm') ?> Please fix the highlighted rows.</div><?php endif; ?>

            <div class="form-grid">
                <div class="field<?= isset($errors['label']) ? ' has-error' : '' ?>">
                    <label for="option_label">What the option is called</label>
                    <input class="input" id="option_label" name="option_label" value="<?= e($optionLabel) ?>" maxlength="30" placeholder="Storage, Size, Length…">
                    <?php if (isset($errors['label'])): ?><span class="field-error"><?= e($errors['label']) ?></span><?php endif; ?>
                </div>
                <p class="hint" style="align-self:end">Each row is one thing a shopper can buy, such as “Silver · 512GB”. The store shows the cheapest one in stock as the “From” price.</p>
            </div>

            <div class="table-wrap">
                <table class="data variant-table">
                    <thead><tr><th>Colour</th><th>Swatch</th><th><?= e($optionLabel ?: 'Option') ?></th><th>Price</th><th>Was</th><th>Stock</th><th>Photo</th><th>Remove</th></tr></thead>
                    <tbody>
                    <?php foreach ($display as $id => $r): ?>
                        <tr class="<?= isset($errors[$id]) ? 'has-error' : '' ?>">
                            <td><input class="input" name="rows[<?= $id ?>][colour]" value="<?= e($r['colour']) ?>" maxlength="40" aria-label="Colour"></td>
                            <td><input class="swatch-input" type="color" name="rows[<?= $id ?>][colour_hex]" value="<?= e($r['colour_hex'] ?: '#e4e4e2') ?>" aria-label="Swatch colour"></td>
                            <td><input class="input" name="rows[<?= $id ?>][option_value]" value="<?= e($r['option_value']) ?>" maxlength="40" aria-label="Option"></td>
                            <td><input class="input" name="rows[<?= $id ?>][price]" value="<?= e((string) $r['price']) ?>" inputmode="decimal" aria-label="Price"></td>
                            <td><input class="input" name="rows[<?= $id ?>][old_price]" value="<?= e((string) $r['old_price']) ?>" inputmode="decimal" aria-label="Original price"></td>
                            <td><input class="input" name="rows[<?= $id ?>][stock]" value="<?= e($r['stock']) ?>" inputmode="numeric" aria-label="Stock"></td>
                            <td><?= $imageSelect("rows[$id][image]", $r['image']) ?></td>
                            <td><label class="check"><input type="checkbox" name="rows[<?= $id ?>][remove]" value="1" <?= $r['remove'] ? 'checked' : '' ?>><span class="sr-only">Remove</span></label></td>
                        </tr>
                        <?php if (isset($errors[$id])): ?><tr class="row-error"><td colspan="8"><span class="field-error"><?= e($errors[$id]) ?></span></td></tr><?php endif; ?>
                    <?php endforeach; ?>
                        <tr class="new-row">
                            <td><input class="input" name="new[colour]" value="<?= e($newRow['colour']) ?>" maxlength="40" placeholder="Add a colour" aria-label="New colour"></td>
                            <td><input class="swatch-input" type="color" name="new[colour_hex]" value="<?= e($newRow['colour_hex'] ?: '#e4e4e2') ?>" aria-label="New swatch colour"></td>
                            <td><input class="input" name="new[option_value]" value="<?= e($newRow['option_value']) ?>" maxlength="40" placeholder="e.g. 1TB" aria-label="New option"></td>
                            <td><input class="input" name="new[price]" value="<?= e($newRow['price']) ?>" inputmode="decimal" placeholder="0.00" aria-label="New price"></td>
                            <td><input class="input" name="new[old_price]" value="<?= e($newRow['old_price']) ?>" inputmode="decimal" aria-label="New original price"></td>
                            <td><input class="input" name="new[stock]" value="<?= e($newRow['stock']) ?>" inputmode="numeric" placeholder="0" aria-label="New stock"></td>
                            <td><?= $imageSelect('new[image]', $newRow['image']) ?></td>
                            <td></td>
                        </tr>
                        <?php if (isset($errors['new'])): ?><tr class="row-error"><td colspan="8"><span class="field-error"><?= e($errors['new']) ?></span></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="buy-row" style="justify-content:flex-end">
                <a class="btn btn-ghost" href="<?= e(url('admin/index.php')) ?>" style="flex:0">Back to products</a>
                <button class="btn btn-primary" type="submit" style="flex:0">Save options</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
