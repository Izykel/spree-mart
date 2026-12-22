<?php
declare(strict_types=1);

// The cart lives in the session as [product_id => quantity].

function cart_raw(): array
{
    return $_SESSION['cart'] ?? [];
}

/** Items in the cart, ignoring products that were deleted or sold out since they were added. */
function cart_count(): int
{
    return cart_raw() ? cart_details()['count'] : 0;
}

function cart_set(int $productId, int $qty): void
{
    if ($qty <= 0) {
        unset($_SESSION['cart'][$productId]);
        return;
    }
    $stmt = db()->prepare('SELECT stock FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $stock = $stmt->fetchColumn();
    if ($stock === false) {
        unset($_SESSION['cart'][$productId]);
        return;
    }
    $_SESSION['cart'][$productId] = min($qty, (int) $stock);
    if ($_SESSION['cart'][$productId] <= 0) {
        unset($_SESSION['cart'][$productId]);
    }
}

function cart_add(int $productId, int $qty = 1): void
{
    cart_set($productId, (cart_raw()[$productId] ?? 0) + $qty);
}

function cart_clear(): void
{
    unset($_SESSION['cart']);
}

/** Cart lines joined with current product data, plus totals. */
function cart_details(): array
{
    $raw = cart_raw();
    $lines = [];
    $subtotal = 0;
    if ($raw) {
        $ids = array_keys($raw);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("SELECT * FROM products WHERE id IN ($marks)");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
        // Forget products that no longer exist (e.g. deleted by an admin)
        $_SESSION['cart'] = array_intersect_key($raw, array_flip(array_column($rows, 'id')));
        foreach ($rows as $p) {
            $qty = min($raw[$p['id']], (int) $p['stock']);
            if ($qty <= 0) {
                continue;
            }
            $lineTotal = $qty * (int) $p['price'];
            $subtotal += $lineTotal;
            $lines[] = ['product' => $p, 'qty' => $qty, 'total' => $lineTotal];
        }
    }
    return ['lines' => $lines, 'subtotal' => $subtotal, 'count' => array_sum(array_column($lines, 'qty'))];
}

function delivery_fee(string $method, int $subtotal): int
{
    $d = config('delivery');
    if ($method === 'pickup') {
        return $d['pickup'];
    }
    return $subtotal >= $d['free_threshold'] ? 0 : $d['door'];
}
