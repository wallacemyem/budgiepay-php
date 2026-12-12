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
composer require budgiepay/budgiepay-php:^0.1
```

No Composer? Download the release zip, then `require 'budgiepay-php/src/Client.php';` and the other four files in `src/`.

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
```

Deliveries are at least once: de-duplicate on `$event['id']`.

## Methods

`listAssets`, `findAsset`, `createPayment`, `createPaymentForAmount`, `getPayment`, `listPayments`, `cancelPayment`, `checkoutUrl`, `createPaymentLink`, `listPaymentLinks`, `paymentLinkUrl`, `listBalances`, `listWithdrawals`, `getWithdrawal`, `sendTestWebhook`. Helpers: `Amount::toBaseUnits`, `Amount::fromBaseUnits`, `Client::isFinal`, `Webhook::verify`.

Errors throw `BudgiePay\BudgiePayException` with `status`, `errorCode` and the message.

## License

MIT
