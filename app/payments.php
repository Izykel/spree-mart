<?php
// Payments: card (via Paystack's hosted checkout) and bank transfer (admin-managed accounts).
// Card details never touch this server: customers type them on Paystack's own page.

declare(strict_types=1);

const PAYMENT_METHODS = [
    'card'          => 'Card',
    'bank_transfer' => 'Bank transfer',
];

const PAYMENT_STATUSES = [
    'unpaid'                => 'Unpaid',
    'awaiting_confirmation' => 'Awaiting confirmation',
    'paid'                  => 'Paid',
];

function payment_method_label(string $method): string
{
    return PAYMENT_METHODS[$method] ?? ucfirst($method);
}

function payment_status_label(string $status): string
{
    return PAYMENT_STATUSES[$status] ?? ucfirst($status);
}

function payment_status_pill(string $status): string
{
    return ['unpaid' => 'pill-danger', 'awaiting_confirmation' => 'pill-warn', 'paid' => 'pill-ok'][$status] ?? 'pill-info';
}

/** Bank accounts customers can pay into, newest first. */
function active_bank_accounts(): array
{
    return db()->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY id DESC')->fetchAll();
}

/** Payment methods the store can accept right now. */
function available_payment_methods(): array
{
    $methods = [];
    if (paystack_enabled()) $methods[] = 'card';
    if (active_bank_accounts()) $methods[] = 'bank_transfer';
    return $methods;
}

function order_number(array|int $order): string
{
    return str_pad((string) (is_array($order) ? $order['id'] : $order), 6, '0', STR_PAD_LEFT);
}

// ---------------------------------------------------------------- Paystack

function paystack_enabled(): bool
{
    return config('paystack')['secret_key'] !== '';
}

/** Call the Paystack API. Returns the decoded "data" on success, or throws RuntimeException. */
function paystack_request(string $method, string $path, ?array $body = null): array
{
    $ch = curl_init('https://api.paystack.co' . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . config('paystack')['secret_key'],
            'Content-Type: application/json',
        ],
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    $json = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($json) || empty($json['status'])) {
        error_log('Paystack ' . $path . ' failed: ' . ($error ?: ($json['message'] ?? substr((string) $raw, 0, 300))));
        throw new RuntimeException('The card payment service is not responding. Please try again.');
    }
    return $json['data'] ?? [];
}

/** Start a card payment for an order and return the Paystack checkout URL to send the customer to. */
function start_card_payment(array $order, string $email): string
{
    // A fresh reference per attempt, so a customer can retry after closing the payment page
    $reference = 'SM-' . order_number($order) . '-' . bin2hex(random_bytes(4));
    db()->prepare('UPDATE orders SET payment_reference = ? WHERE id = ?')->execute([$reference, $order['id']]);

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $callback = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('paystack-callback.php');

    $data = paystack_request('POST', '/transaction/initialize', [
        'email'        => $email,
        'amount'       => (int) $order['total'],          // already in the smallest unit (cents)
        'currency'     => config('paystack')['currency'],
        'reference'    => $reference,
        'callback_url' => $callback,
        'channels'     => ['card'],
        'metadata'     => ['order_id' => (int) $order['id']],
    ]);
    if (empty($data['authorization_url'])) {
        throw new RuntimeException('Could not start the card payment. Please try again.');
    }
    return $data['authorization_url'];
}

/**
 * Check a Paystack transaction and mark its order paid if it really succeeded
 * for the full amount. Safe to call more than once. Returns the order id, or null.
 */
function confirm_card_payment(string $reference): ?int
{
    if (!preg_match('/^SM-\d{6,}-[a-f0-9]{8}$/', $reference)) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM orders WHERE payment_reference = ?');
    $stmt->execute([$reference]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }
    if ($order['payment_status'] === 'paid') {
        return (int) $order['id'];
    }

    $tx = paystack_request('GET', '/transaction/verify/' . rawurlencode($reference));
    $ok = ($tx['status'] ?? '') === 'success'
        && (int) ($tx['amount'] ?? 0) === (int) $order['total']
        && strtoupper($tx['currency'] ?? '') === strtoupper(config('paystack')['currency']);
    if ($ok) {
        mark_order_paid((int) $order['id'], 'card');
    } elseif (($tx['status'] ?? '') === 'success') {
        error_log("SpreeMart: Paystack amount/currency mismatch on $reference");
    }
    return (int) $order['id'];
}

function mark_order_paid(int $orderId, string $method): void
{
    db()->prepare("UPDATE orders SET payment_status = 'paid', payment_method = ?, paid_at = NOW()
                   WHERE id = ? AND payment_status <> 'paid' AND status <> 'cancelled'")
        ->execute([$method, $orderId]);
}
