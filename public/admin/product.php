<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

$id = (int) input('id');
$product = null;
if ($id) {
    $stmt = db()->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $product = $stmt->fetch() ?: null;
    if (!$product) {
        flash('error', 'Product not found.');
        redirect('admin/index.php');
    }
}

$form = [
    'name'        => input('name', $product['name'] ?? ''),
    'brand'       => input('brand', $product['brand'] ?? ''),
    'category_id' => input('category_id', (string) ($product['category_id'] ?? '')),
    'description' => input('description', $product['description'] ?? ''),
    'price'       => input('price', cents_to_input(isset($product['price']) ? (int) $product['price'] : null)),
    'old_price'   => input('old_price', cents_to_input(isset($product['old_price']) ? (int) $product['old_price'] : null)),
    'stock'       => input('stock', (string) ($product['stock'] ?? '')),
    'is_flash'    => is_post() ? isset($_POST['is_flash']) : (bool) ($product['is_flash'] ?? false),
    'is_new'      => is_post() ? isset($_POST['is_new']) : (bool) ($product['is_new'] ?? false),
    'gift_for'    => is_post()
        ? array_values(array_intersect(array_keys(gift_personas()), (array) ($_POST['gift_for'] ?? [])))
        : gift_tags($product ?? []),
];
$hasOptions = $product && product_variants((int) $product['id']);
$errors = [];

if (is_post()) {
    verify_csrf();
    if (mb_strlen($form['name']) < 3) $errors['name'] = 'Name must be at least 3 characters.';
    $priceCents = parse_dollars($form['price']);
    $oldCents = $form['old_price'] !== '' ? parse_dollars($form['old_price']) : null;
    $maxCents = 100000000; // $1,000,000 — keeps values well inside the database column
    if (!$priceCents) $errors['price'] = 'Enter a price in dollars, e.g. 14.99.';
    elseif ($priceCents > $maxCents) $errors['price'] = 'Prices go up to $1,000,000.';
    if ($form['old_price'] !== '' && (!$oldCents || $oldCents <= (int) $priceCents)) {
        $errors['old_price'] = 'Must be higher than the price (or leave empty).';
    } elseif ($oldCents > $maxCents) {
        $errors['old_price'] = 'Prices go up to $1,000,000.';
    }
    if (!ctype_digit($form['stock'])) $errors['stock'] = 'Enter a whole number.';
    elseif (strlen(ltrim($form['stock'], '0')) > 6) $errors['stock'] = 'Stock goes up to 999,999 units.';
    $validCats = array_column(categories(), 'id');
    if ($form['category_id'] !== '' && !in_array((int) $form['category_id'], $validCats, true)) $errors['category_id'] = 'Choose a category.';

    // Image upload: type sniffed from the file contents, random file name, size-limited
    $imagePath = $product['image'] ?? null;
    $file = $_FILES['image'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = $file['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > config('upload_max_bytes')) {
            $errors['image'] = 'Upload failed. Images must be under 2 MB.';
        } elseif (!isset($allowed[$mime])) {
            $errors['image'] = 'Use a JPG, PNG or WebP image.';
        } elseif (!$errors) {
            $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
            if (move_uploaded_file($file['tmp_name'], PUBLIC_ROOT . '/uploads/' . $name)) {
                $imagePath = 'uploads/' . $name;
            } else {
                $errors['image'] = 'Could not save the image.';
            }
        }
    }
    if (!$product && !$imagePath && !isset($errors['image'])) {
        $errors['image'] = 'Add a product image.';
    }

    if (!$errors) {
        // Unique slug from the name
        $slug = $base = slugify($form['name']);
        $check = db()->prepare('SELECT COUNT(*) FROM products WHERE slug = ? AND id <> ?');
        for ($n = 2; $check->execute([$slug, $id]) && $check->fetchColumn(); $n++) {
            $slug = "$base-$n";
        }
        $values = [
            $form['category_id'] !== '' ? (int) $form['category_id'] : null,
            $form['name'], $slug, $form['brand'] ?: null, $form['description'],
            $priceCents, $oldCents,
            (int) $form['stock'], $imagePath, $form['is_flash'] ? 1 : 0,
            $form['is_new'] ? 1 : 0, $form['gift_for'] ? implode(',', $form['gift_for']) : null,
        ];
        if ($product) {
            db()->prepare('UPDATE products SET category_id=?, name=?, slug=?, brand=?, description=?, price=?, old_price=?, stock=?, image=?, is_flash=?, is_new=?, gift_for=? WHERE id=?')
                ->execute([...$values, $id]);
            sync_product_from_variants($id);   // products with options keep their option prices and stock
            // Remove the old uploaded file if it was replaced
            if ($product['image'] !== $imagePath && str_starts_with((string) $product['image'], 'uploads/')) {
                @unlink(PUBLIC_ROOT . '/' . $product['image']);
            }
            flash('success', 'Product updated.');
        } else {
            db()->prepare('INSERT INTO products (category_id, name, slug, brand, description, price, old_price, stock, image, is_flash, is_new, gift_for) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute($values);
            flash('success', 'Product added. It’s live in the store.');
        }
        redirect('admin/index.php');
    }
}

$field = function (string $name, string $label, string $type = 'text', string $extra = '') use ($form, $errors) {
    $err = $errors[$name] ?? '';
    return '<div class="field' . ($err ? ' has-error' : '') . '"><label for="' . $name . '">' . e($label) . '</label>'
        . '<input class="input" type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . e($form[$name]) . '" ' . $extra . '>'
        . ($err ? '<span class="field-error">' . e($err) . '</span>' : '') . '</div>';
};

$pageTitle = $product ? 'Edit product' : 'Add product';
$adminPage = $product ? 'products' : 'new';
require __DIR__ . '/../partials/header.php';
?>

<div class="container admin-shell">
    <?php require __DIR__ . '/_nav.php'; ?>
    <div class="admin-main">
        <div class="admin-head">
            <div><h1><?= $product ? 'Edit product' : 'Add a product' ?></h1></div>
            <?php if ($product): ?>
                <div class="row-actions">
                    <a class="btn btn-ghost" href="<?= e(url('admin/variants.php', ['product' => $product['id']])) ?>">Colours &amp; options</a>
                    <a class="btn btn-ghost" href="<?= e(url('product.php', ['slug' => $product['slug']])) ?>">View in store</a>
                </div>
            <?php endif; ?>
        </div>

        <form class="card admin-form" method="post" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <?php if ($errors): ?><div class="alert alert-error"><?= icon('x', 'icon icon-sm') ?> Please fix the highlighted fields.</div><?php endif; ?>

            <?= $field('name', 'Product name', 'text', 'required maxlength="200"') ?>
            <div class="form-grid">
                <?= $field('brand', 'Brand', 'text', 'maxlength="80"') ?>
                <div class="field<?= isset($errors['category_id']) ? ' has-error' : '' ?>">
                    <label for="category_id">Category</label>
                    <select class="select" id="category_id" name="category_id">
                        <option value="">Uncategorised</option>
                        <?php foreach (categories() as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (string) $c['id'] === $form['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="description">Description</label>
                <textarea class="textarea" id="description" name="description" rows="5"><?= e($form['description']) ?></textarea>
            </div>
            <div class="form-grid">
                <?= $field('price', 'Price (USD)', 'number', 'min="0.01" step="0.01" required placeholder="14.99"') ?>
                <?= $field('old_price', 'Original price (USD), optional', 'number', 'min="0.01" step="0.01"') ?>
                <?= $field('stock', 'Units in stock', 'number', 'min="0" max="999999" step="1" required') ?>
                <div class="field" style="align-content:end">
                    <label class="check" style="height:48px"><input type="checkbox" name="is_flash" value="1" <?= $form['is_flash'] ? 'checked' : '' ?>> Include in flash sales</label>
                </div>
                <?php if ($hasOptions): ?>
                    <p class="hint span-2"><?= icon('tag', 'icon icon-xs') ?> This product is sold in options, so its price and stock come from <a class="link" href="<?= e(url('admin/variants.php', ['product' => $product['id']])) ?>">Colours &amp; options</a>. Changes here are replaced by those.</p>
                <?php endif; ?>
                <div class="field" style="align-content:end">
                    <label class="check" style="height:48px"><input type="checkbox" name="is_new" value="1" <?= $form['is_new'] ? 'checked' : '' ?>> Show a “New” badge</label>
                </div>
            </div>

            <fieldset class="field gift-tags">
                <legend>Gift picks: who would love this?</legend>
                <div class="chip-row">
                    <?php foreach (gift_personas() as $key => [$label, $ico]): ?>
                        <label class="check-chip"><input type="checkbox" name="gift_for[]" value="<?= e($key) ?>" <?= in_array($key, $form['gift_for'], true) ? 'checked' : '' ?>> <?= icon($ico, 'icon icon-xs') ?> <?= e($label) ?></label>
                    <?php endforeach; ?>
                </div>
                <span class="hint">Leave all unticked to keep it out of the gift finder.</span>
            </fieldset>

            <div class="field<?= isset($errors['image']) ? ' has-error' : '' ?>">
                <label for="image">Product image</label>
                <div class="image-drop">
                    <img src="<?= e(image_url($product['image'] ?? null)) ?>" alt="" data-image-preview>
                    <div style="display:grid;gap:6px">
                        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" data-image-input>
                        <span class="hint">JPG, PNG or WebP, up to 2 MB. A square image on a white background looks best.<?= $product ? ' Leave empty to keep the current image.' : '' ?></span>
                        <?php if (isset($errors['image'])): ?><span class="field-error"><?= e($errors['image']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="buy-row" style="justify-content:flex-end">
                <a class="btn btn-ghost" href="<?= e(url('admin/index.php')) ?>" style="flex:0">Cancel</a>
                <button class="btn btn-primary" type="submit" style="flex:0"><?= $product ? 'Save changes' : 'Publish product' ?></button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
