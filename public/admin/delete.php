<?php
require __DIR__ . '/../../app/bootstrap.php';
require_admin();

if (is_post()) {
    verify_csrf();
    $stmt = db()->prepare('SELECT image FROM products WHERE id = ?');
    $stmt->execute([(int) input('id')]);
    $image = $stmt->fetchColumn();
    if ($image !== false) {
        db()->prepare('DELETE FROM products WHERE id = ?')->execute([(int) input('id')]);
        if (str_starts_with((string) $image, 'uploads/')) {
            @unlink(PUBLIC_ROOT . '/' . $image);
        }
        flash('success', 'Product deleted.');
    }
}
redirect('admin/index.php');
