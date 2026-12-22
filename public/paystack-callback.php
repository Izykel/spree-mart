<?php
// Paystack sends the customer back here after the card payment page.
// We never trust the redirect itself: confirm_card_payment() asks Paystack directly.
require __DIR__ . '/../app/bootstrap.php';

$reference = (string) ($_GET['reference'] ?? $_GET['trxref'] ?? '');
$orderId = null;
try {
    $orderId = confirm_card_payment($reference);
} catch (RuntimeException $ex) {
    flash('error', 'We couldn’t confirm your payment just yet. If you were charged, it will show on your order shortly.');
}

if (!$orderId) {
    flash('error', 'We couldn’t find that payment.');
    redirect('orders.php');
}

$stmt = db()->prepare('SELECT payment_status FROM orders WHERE id = ?');
$stmt->execute([$orderId]);
if ($stmt->fetchColumn() === 'paid') {
    flash('success', 'Payment received. Thank you!');
    redirect('order.php', ['id' => $orderId, 'placed' => 1]);
}
flash('error', 'Your card payment didn’t go through. You haven’t been charged; you can try again below.');
redirect('order.php', ['id' => $orderId]);
