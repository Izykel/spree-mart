<?php
declare(strict_types=1);

// Product options (colour, storage, size…), delivery estimates, the gift finder and trade-ins.

// ---------------------------------------------------------------- product options

/** Every option in the store, grouped by product id (one query per request). */
function all_variants(): array
{
    static $byProduct = null;
    if ($byProduct === null) {
        $byProduct = [];
        $rows = db()->query('SELECT * FROM product_variants ORDER BY product_id, sort_order, id')->fetchAll();
        foreach ($rows as $v) {
            $byProduct[(int) $v['product_id']][] = $v;
        }
    }
    return $byProduct;
}

function product_variants(int $productId): array
{
    return all_variants()[$productId] ?? [];
}

/** "Cosmic Orange · 512GB" */
function variant_label(array $v): string
{
    return implode(' · ', array_filter([$v['colour'] ?? '', $v['option_value'] ?? ''], fn ($s) => $s !== null && $s !== ''));
}

/** What a product card needs to know about a product's options, or null when it has none. */
function variant_summary(array $p): ?array
{
    $variants = product_variants((int) $p['id']);
    if (!$variants) {
        return null;
    }
    $colours = [];
    foreach ($variants as $v) {
        if ($v['colour'] && !isset($colours[$v['colour']])) {
            $colours[$v['colour']] = $v['colour_hex'] ?: '#cccccc';
        }
    }
    $prices = array_map(fn ($v) => (int) $v['price'], $variants);
    return [
        'colours' => $colours,
        'min'     => min($prices),
        'max'     => max($prices),
        'count'   => count($variants),
    ];
}

/** The option a product page opens on: the one asked for, else the cheapest in stock. */
function pick_variant(array $variants, int $wanted = 0): ?array
{
    foreach ($variants as $v) {
        if ((int) $v['id'] === $wanted) {
            return $v;
        }
    }
    $best = null;
    foreach ($variants as $v) {
        $better = $best === null
            || ((int) $v['stock'] > 0 && (int) $best['stock'] === 0)
            || (((int) $v['stock'] > 0) === ((int) $best['stock'] > 0) && (int) $v['price'] < (int) $best['price']);
        if ($better) {
            $best = $v;
        }
    }
    return $best;
}

/** Keep a product's listed price, old price and stock in step with its options. */
function sync_product_from_variants(int $productId): void
{
    $stmt = db()->prepare('SELECT * FROM product_variants WHERE product_id = ?');
    $stmt->execute([$productId]);
    $variants = $stmt->fetchAll();
    if (!$variants) {
        return;
    }
    $lead = pick_variant($variants);
    db()->prepare('UPDATE products SET price = ?, old_price = ?, stock = ? WHERE id = ?')
        ->execute([$lead['price'], $lead['old_price'], array_sum(array_column($variants, 'stock')), $productId]);
}

// ---------------------------------------------------------------- delivery estimates

function nigeria_states(): array
{
    return ['Abia', 'Abuja (FCT)', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River',
        'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi',
        'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'];
}

/** The state the shopper wants things delivered to (remembered for the visit). */
function delivery_state(): string
{
    $s = $_SESSION['deliver_to'] ?? 'Lagos';
    return in_array($s, nigeria_states(), true) ? $s : 'Lagos';
}

function set_delivery_state(string $state): void
{
    if (in_array($state, nigeria_states(), true)) {
        $_SESSION['deliver_to'] = $state;
    }
}

/** Working days for couriers: Monday to Saturday, closed on public holidays. */
function is_delivery_day(DateTimeImmutable $d): bool
{
    return $d->format('N') !== '7' && !in_array($d->format('m-d'), ['01-01', '12-25', '12-26'], true);
}

function add_delivery_days(DateTimeImmutable $d, int $days): DateTimeImmutable
{
    while (!is_delivery_day($d)) {
        $d = $d->modify('+1 day');
    }
    for ($i = 0; $i < $days; $i++) {
        do {
            $d = $d->modify('+1 day');
        } while (!is_delivery_day($d));
    }
    return $d;
}

/**
 * When an order placed now arrives.
 * Lagos: same day when ordered before 2pm on a delivery day. Elsewhere: a window of working days.
 */
function delivery_estimate(?string $state = null, ?DateTimeImmutable $now = null): array
{
    $state ??= delivery_state();
    $now ??= new DateTimeImmutable('now');
    $today = $now->setTime(0, 0);
    $cutoffHour = 14;

    $zones = [
        [['Lagos'], 0, 0],
        [['Ogun', 'Oyo', 'Osun', 'Ondo', 'Ekiti'], 1, 2],
        [['Abuja (FCT)', 'Rivers', 'Edo', 'Delta', 'Anambra', 'Enugu', 'Imo', 'Abia', 'Kwara', 'Kogi'], 2, 3],
    ];
    [$min, $max] = [3, 5];
    foreach ($zones as [$states, $a, $b]) {
        if (in_array($state, $states, true)) {
            [$min, $max] = [$a, $b];
        }
    }

    $cutoff = null;
    $start = $today;
    if (is_delivery_day($today) && (int) $now->format('G') < $cutoffHour) {
        $cutoff = $today->setTime($cutoffHour, 0);
    } else {
        $start = add_delivery_days($today->modify('+1 day'), 0);   // dispatched on the next working day
    }
    if ($min === 0 && $cutoff === null) {
        $min = $max = 0;                          // Lagos after the cut-off: arrives on the dispatch day
    }
    $from = add_delivery_days($start, $min);
    $to = add_delivery_days($start, $max);

    return [
        'state'  => $state,
        'from'   => $from,
        'to'     => $to,
        'cutoff' => ($min === 0) ? $cutoff : null,
        'label'  => $from == $to ? 'Arrives ' . relative_day($from, $today) : 'Arrives ' . $from->format('D j M') . ' – ' . $to->format('D j M'),
        'short'  => $from == $to ? 'Arrives ' . relative_day($from, $today) : 'Arrives by ' . $to->format('D j M'),
    ];
}

/** "today", "tomorrow" or "Tue 29 Dec" */
function relative_day(DateTimeImmutable $d, DateTimeImmutable $today): string
{
    $days = (int) $today->diff($d->setTime(0, 0))->format('%r%a');
    return $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : $d->format('D j M'));
}

// ---------------------------------------------------------------- gift finder

function gift_personas(): array
{
    return [
        'romantic'  => ['Someone special', 'heart'],
        'tech'      => ['Tech lover', 'phone'],
        'gamer'     => ['Gamer', 'gamepad'],
        'host'      => ['Foodie', 'glass'],
        'home'      => ['Homebody', 'home'],
        'active'    => ['Gym and fitness', 'pulse'],
        'family'    => ['Little ones', 'gift'],
        'student'   => ['Student', 'book'],
        'collector' => ['Collector', 'gem'],
    ];
}

/** Budget bands in US cents: key => [label, min (inclusive), max (exclusive) or null] */
function gift_budgets(): array
{
    return [
        'u100'  => ['Below $100', 0, 10000],
        '100'   => ['$100 – $500', 10000, 50000],
        '500'   => ['$500 – $2,000', 50000, 200000],
        '2000'  => ['$2,000 – $10,000', 200000, 1000000],
        '10000' => ['$10,000 and up', 1000000, null],
    ];
}

function gift_tags(array $p): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) ($p['gift_for'] ?? '')))));
}

// ---------------------------------------------------------------- trade-ins (Swap)

const TRADE_IN_KINDS = ['phone' => 'Phone', 'tablet' => 'Tablet', 'laptop' => 'Laptop', 'watch' => 'Watch'];

/** condition => [label, what it means, share of the full value] */
const TRADE_IN_CONDITIONS = [
    'like_new' => ['Flawless', 'No scratches, dents or marks, and everything works. Battery health 85% or more.', 1.0],
    'good'     => ['Good', 'Light signs of use, no cracks, and everything works.', 0.85],
    'fair'     => ['Fair', 'Visible scratches or dents but no cracks, and everything works.', 0.65],
    'damaged'  => ['Damaged', 'A cracked screen or back, or something doesn’t work. It must still turn on.', 0.3],
];

const TRADE_IN_STATUSES = [
    'pending'   => ['Reviewing', 'pill-warn'],
    'approved'  => ['Credit ready', 'pill-ok'],
    'applied'   => ['Used on an order', 'pill-info'],
    'completed' => ['Completed', 'pill-muted'],
    'rejected'  => ['Not accepted', 'pill-danger'],
    'cancelled' => ['Cancelled', 'pill-danger'],
];

function trade_in_models(bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM trade_in_models' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id';
    return db()->query($sql)->fetchAll();
}

function trade_in_storages(array $model): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) $model['storage_options']))));
}

/** Instant quote: +10% per storage step up, scaled by condition, rounded down to $5. */
function trade_in_value(array $model, string $storage, string $condition): int
{
    $steps = array_search($storage, trade_in_storages($model), true);
    $factor = (1 + 0.1 * ($steps === false ? 0 : $steps)) * (TRADE_IN_CONDITIONS[$condition][2] ?? 0);
    return (int) (floor((int) $model['base_value'] * $factor / 500) * 500);
}

/** The most any device earns, for "trade in and save up to…" */
function trade_in_max_credit(): int
{
    static $max = null;
    if ($max === null) {
        $max = 0;
        foreach (trade_in_models() as $m) {
            $storages = trade_in_storages($m);
            $max = max($max, trade_in_value($m, $storages ? end($storages) : '', 'like_new'));
        }
    }
    return $max;
}

/** Approved trade-in credit the user can spend at checkout. */
function available_trade_ins(int $userId): array
{
    $stmt = db()->prepare("SELECT * FROM trade_ins WHERE user_id = ? AND status = 'approved' ORDER BY offer DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function trade_in_pill(string $status): string
{
    [$label, $class] = TRADE_IN_STATUSES[$status] ?? [ucfirst($status), 'pill-muted'];
    return '<span class="pill ' . $class . '">' . e($label) . '</span>';
}

/** "3 hr 12 min" until a moment (for delivery cut-offs) */
function time_left(DateTimeImmutable $until, ?DateTimeImmutable $now = null): string
{
    $mins = max(0, intdiv($until->getTimestamp() - ($now ?? new DateTimeImmutable())->getTimestamp(), 60));
    $h = intdiv($mins, 60);
    return ($h ? $h . ' hr ' : '') . ($mins % 60) . ' min';
}
