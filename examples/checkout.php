<?php
// Create a payment for an order and send the customer to the payment page.
require __DIR__ . '/../vendor/autoload.php';

$budgie = new BudgiePay\Client(getenv('BUDGIEPAY_API_KEY'));
$payment = $budgie->createPaymentForAmount('25.50', 'USDT', 'tron', [
    'reference' => 'order-1042',
    'description' => 'Order #1042',
], 'order-1042');
header('Location: ' . $budgie->checkoutUrl($payment));
