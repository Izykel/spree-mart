<?php
declare(strict_types=1);

// The cart lives in the session as [key => quantity]. The key is "productId", or
// "productId:variantId" for a product sold in options (colour, storage, size…).

function cart_raw(): array
{
    return $_SESSION['cart'] ?? [];
}

function cart_key(int $productId, ?int $variantId = null): string
{
    return $variantId ? $productId . ':' . $variantId : (string) $productId;
}

/** [productId, variantId|null] */
function cart_parse_key($key): array
{
    $parts = explode(':', (string) $key, 2);
    return [(int) $parts[0], isset($parts[1]) ? (int) $parts[1] : null];
}

/** Items in the cart, ignoring products that were deleted or sold out since they were added. */
function cart_count(): int
{
    return cart_raw() ? cart_details()['count'] : 0;
}

/** Stock for a product (or one of its options), or null when that combination doesn't exist. */
function cart_item_stock(int $productId, ?int $variantId): ?int
{
    if ($variantId) {
        $stmt = db()->prepare('SELECT stock FROM product_variants WHERE id = ? AND product_id = ?');
        $stmt->execute([$variantId, $productId]);
    } else {
        if (product_variants($productId)) {
            return null;                      // a product with options must be bought as one of them
        }
        $stmt = db()->prepare('SELECT stock FROM products WHERE id = ?');
        $stmt->execute([$productId]);
    }
    $stock = $stmt->fetchColumn();
    return $stock === false ? null : (int) $stock;
}

function cart_set(string $key, int $qty): void
{
    [$pid, $vid] = cart_parse_key($key);
    $key = cart_key($pid, $vid);
    $stock = $qty > 0 ? cart_item_stock($pid, $vid) : null;
    if ($stock === null || min($qty, $stock) <= 0) {
        unset($_SESSION['cart'][$key]);
        return;
    }
    $_SESSION['cart'][$key] = min($qty, $stock);
}

function cart_add(int $productId, ?int $variantId, int $qty = 1): void
{
    $key = cart_key($productId, $variantId);
    cart_set($key, (cart_raw()[$key] ?? 0) + $qty);
}

function cart_clear(): void
{
    unset($_SESSION['cart']);
}

/**
 * Cart lines joined with current product data, plus totals. For an option, the line's
 * product carries that option's price, old price, stock and photo.
 */
function cart_details(): array
{
    $raw = cart_raw();
    $lines = [];
    $subtotal = 0;
    if ($raw) {
        $ids = array_unique(array_map(fn ($k) => cart_parse_key($k)[0], array_keys($raw)));
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("SELECT * FROM products WHERE id IN ($marks)");
        $stmt->execute(array_values($ids));
        $products = array_column($stmt->fetchAll(), null, 'id');

        $keep = [];
        foreach ($raw as $key => $wanted) {
            [$pid, $vid] = cart_parse_key($key);
            $p = $products[$pid] ?? null;
            $variants = $p ? product_variants($pid) : [];
            $variant = null;
            foreach ($variants as $v) {
                if ((int) $v['id'] === $vid) {
                    $variant = $v;
                }
            }
            // Forget lines that no longer exist (deleted product or option, or an option-less key for a product with options)
            if (!$p || ($variants && !$variant) || (!$variants && $vid)) {
                continue;
            }
            if ($variant) {
                $p['price'] = $variant['price'];
                $p['old_price'] = $variant['old_price'];
                $p['stock'] = $variant['stock'];
                $p['image'] = $variant['image'] ?: $p['image'];
            }
            $qty = min((int) $wanted, (int) $p['stock']);
            if ($qty <= 0) {
                continue;
            }
            // Store what we can actually sell, so checkout orders exactly what the cart shows
            $keep[(string) $key] = $qty;
            $lineTotal = $qty * (int) $p['price'];
            $subtotal += $lineTotal;
            $lines[] = [
                'key'     => cart_key($pid, $vid),
                'product' => $p,
                'variant' => $variant,
                'label'   => $variant ? variant_label($variant) : '',
                'qty'     => $qty,
                'total'   => $lineTotal,
            ];
        }
        $_SESSION['cart'] = $keep;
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
