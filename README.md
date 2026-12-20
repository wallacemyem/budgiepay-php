# BudgiePay for PHP

Official PHP client for [BudgiePay](https://budgiepay.online): request exact amounts of USDT and USDC, send customers to a hosted payment page, and verify signed webhooks. PHP 8.1+, uses only curl and json.

Using Laravel? Use [budgiepay-laravel](https://github.com/wallacemyem/budgiepay-laravel). WordPress? Use [budgiepay-woocommerce](https://github.com/wallacemyem/budgiepay-woocommerce).

## Install

Add the repository to your `composer.json`, then require the package:

```json
"repositories": [
  { "type": "vcs", "url": "https://github.com/wallacemyem/budgiepay-php" }
]
```

```bash
composer require budgiepay/budgiepay-php:^0.3
```

No Composer? Download the release zip, then `require 'budgiepay-php/src/Client.php';` and the other four files in `src/`.

## Demo mode

Build and test without real money: create a **Demo** key (it starts with `bk_test_`) in the dashboard. Demo payments get no address and never move funds; you finish them yourself, and your webhooks fire exactly as they would for a real payment:

```php
$budgie = new BudgiePay\Client(getenv('BUDGIEPAY_API_KEY')); // bk_test_...
$payment = $budgie->createPaymentForAmount('25', 'USDT', 'tron');
$budgie->simulatePayment($payment['id'], 'paid'); // or 'overpaid', 'expired'
```

The hosted payment page of a demo payment has the same buttons. Payments carry `livemode => false`, and each mode only sees its own payments. When you are ready, swap in a **Live** key (`bk_live_`); nothing else changes.

## Take a payment

```php
$budgie = new BudgiePay\Client(getenv('BUDGIEPAY_API_KEY'));

$payment = $budgie->createPaymentForAmount('25.50', 'USDT', 'tron', [
    'reference'   => 'order-1042',
    'description' => 'Order #1042',
], idempotencyKey: 'order-1042');

header('Location: ' . $budgie->checkoutUrl($payment));
```

Create the API key in the dashboard under **API keys & webhooks** with `payments:read` and `payments:write`. Use your order id as the idempotency key so a retry never creates a second payment.

## Check a payment

```php
$p = $budgie->getPayment($id);
if (BudgiePay\Client::isFinal($p)) {
    // paid or overpaid: safe to ship. "confirming" is not final.
}
```

## Webhooks

```php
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
if (str_starts_with($event['type'], 'payment.') && BudgiePay\Client::isFinal($event['data'])) {
    markOrderPaid($event['data']['reference']);
}
http_response_code(200);
header('Content-Type: application/json');
echo '{"received":true}'; // BudgiePay counts a delivery only with a JSON reply
```

Deliveries are at least once: de-duplicate on `$event['id']`.

## Methods

`listAssets`, `findAsset`, `createPayment`, `createPaymentForAmount`, `getPayment`, `listPayments`, `cancelPayment`, `simulatePayment` (demo keys), `isDemo`, `checkoutUrl`, `createPaymentLink`, `listPaymentLinks`, `paymentLinkUrl`, `listBalances`, `listWithdrawals`, `getWithdrawal`, `sendTestWebhook`. Helpers: `Amount::toBaseUnits`, `Amount::fromBaseUnits`, `Client::isFinal`, `Webhook::verify`.

**Rotating the webhook secret:** pass both secrets while the old one may still sign deliveries, `Webhook::verify($body, $header, [$newSecret, $oldSecret])`, then remove the old one.

**Handling webhooks safely:**
- Treat a webhook as a sign that the payment changed: fetch it with `$client->getPayment($id)` and act on its current state. Retries mean an older event can arrive after a newer one.
- Only move an order forward. A paid order never goes back to unpaid because a late event says so.
- Record the event `id` with a unique constraint *before* side effects, and treat a conflict as already handled.
- Answer 200 quickly and do slow work (emails, fulfilment) in a queue, so a slow handler does not time out and get the event delivered again.

Errors throw `BudgiePay\BudgiePayException` with `status`, `errorCode` and the message.

## License

MIT
