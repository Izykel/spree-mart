<?php
// Paystack webhook: records card payments even if the customer closes the tab before returning.
// Set this URL in Paystack > Settings > API Keys & Webhooks: https://your-domain/paystack-webhook.php
require __DIR__ . '/../app/bootstrap.php';

$secret = config('paystack')['secret_key'];
$body = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $secret === ''
    || !hash_equals(hash_hmac('sha512', $body, $secret), $signature)) {
    http_response_code(401);
    exit;
}

$event = json_decode($body, true);
if (($event['event'] ?? '') === 'charge.success' && isset($event['data']['reference'])) {
    try {
        confirm_card_payment((string) $event['data']['reference']); // re-checks with Paystack
    } catch (RuntimeException $ex) {
        http_response_code(500); // Paystack retries later
        exit;
    }
}
http_response_code(200);
