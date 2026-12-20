<?php
// Receive BudgiePay webhooks.
require __DIR__ . '/../vendor/autoload.php';

try {
    $event = BudgiePay\Webhook::verify(
        file_get_contents('php://input'),
        $_SERVER['HTTP_BUDGIE_SIGNATURE'] ?? null,
        getenv('BUDGIEPAY_WEBHOOK_SECRET'),
    );
} catch (BudgiePay\WebhookSignatureException $e) {
    http_response_code(400);
    exit;
}
// Delivery is at least once: de-duplicate on $event['id'] before acting.
if (str_starts_with($event['type'], 'payment.') && BudgiePay\Client::isFinal($event['data'])) {
    // Mark order $event['data']['reference'] as paid.
}
http_response_code(200);
header('Content-Type: application/json');
echo '{"received":true}'; // BudgiePay counts a delivery only with a JSON reply
