<?php

declare(strict_types=1);

namespace BudgiePay\Tests;

use BudgiePay\Amount;
use BudgiePay\BudgiePayException;
use BudgiePay\Client;
use BudgiePay\Webhook;
use BudgiePay\WebhookSignatureException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const BODY = '{"id":"evt_1","type":"payment.paid"}';
    private const SIG = 't=1700000000,v1=efa51d9ca3a76699a91b6338ee3c81b938c6da8aea8f4080480d00aedf20efab';

    public function testAmounts(): void
    {
        $this->assertSame('25500000', Amount::toBaseUnits('25.5', 6));
        $this->assertSame('12500000000000000000', Amount::toBaseUnits('12,5', 18));
        $this->assertSame('1', Amount::toBaseUnits('0.000001', 6));
        $this->assertSame('25.5', Amount::fromBaseUnits('25500000', 6));
        $this->assertSame('0.000001', Amount::fromBaseUnits('1', 6));
        $this->expectException(\InvalidArgumentException::class);
        Amount::toBaseUnits('1.0000001', 6);
    }

    public function testWebhook(): void
    {
        $event = Webhook::verify(self::BODY, self::SIG, 'whsec_test', 300, 1700000100);
        $this->assertSame('payment.paid', $event['type']);
        foreach ([['wrong', self::BODY, 1700000100], ['whsec_test', self::BODY . ' ', 1700000100], ['whsec_test', self::BODY, 1700001000]] as [$secret, $body, $now]) {
            try {
                Webhook::verify($body, self::SIG, $secret, 300, $now);
                $this->fail('expected a signature error');
            } catch (WebhookSignatureException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWebhookDuringRotation(): void
    {
        $this->assertSame('evt_1', Webhook::verify(self::BODY, self::SIG, ['whsec_new', 'whsec_test'], 300, 1700000100)['id']);
        $v1 = explode('v1=', self::SIG)[1];
        $two = 't=1700000000,v1=' . str_repeat('0', 64) . ',v1=' . $v1;
        $this->assertSame('evt_1', Webhook::verify(self::BODY, $two, 'whsec_test', 300, 1700000100)['id']);
        foreach ([[self::SIG, ['whsec_a', 'whsec_b']], [self::SIG, []], ['t=1700000000,v1=' . str_repeat('0', 64), 'whsec_test']] as [$header, $secret]) {
            try {
                Webhook::verify(self::BODY, $header, $secret, 300, 1700000100);
                $this->fail('expected a signature error');
            } catch (WebhookSignatureException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRequests(): void
    {
        $calls = [];
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
            $calls[] = compact('method', 'url', 'headers', 'body');
            if (str_ends_with($url, '/supported-assets')) {
                return [200, json_encode([['id' => 'a1', 'symbol' => 'USDT', 'network' => 'tron', 'decimals' => 6, 'status' => 'enabled']])];
            }
            if ($method === 'POST') {
                return [201, json_encode(['id' => 'p1', 'status' => 'awaiting_payment', 'checkout_token' => 'tok'])];
            }
            return [404, json_encode(['error' => ['code' => 'not_found', 'message' => 'resource not found']])];
        };
        $c = new Client('bk_test_x', transport: $transport);
        $p = $c->createPaymentForAmount('25.5', 'usdt', 'tron', ['reference' => 'order-1'], 'order-1');
        $this->assertSame('https://budgiepay.online/pay/tok', $c->checkoutUrl($p));
        $post = $calls[1];
        $this->assertContains('Authorization: Bearer bk_test_x', $post['headers']);
        $this->assertContains('Idempotency-Key: order-1', $post['headers']);
        $this->assertSame(['reference' => 'order-1', 'asset_id' => 'a1', 'amount' => '25500000'], json_decode($post['body'], true));
        $this->assertNotContains('Authorization: Bearer bk_test_x', $calls[0]['headers']);
        $this->assertFalse(Client::isFinal(['status' => 'confirming']));
        $this->assertTrue($c->isDemo());
        $this->assertFalse((new Client('bk_live_x'))->isDemo());
        $c->simulatePayment('p1', 'paid');
        $sim = end($calls);
        $this->assertSame('POST', $sim['method']);
        $this->assertStringEndsWith('/api/v1/payment-intents/p1/simulate', $sim['url']);
        $this->assertSame(['outcome' => 'paid'], json_decode($sim['body'], true));
        try {
            $c->getPayment('nope');
            $this->fail('expected an API error');
        } catch (BudgiePayException $e) {
            $this->assertSame(404, $e->status);
            $this->assertSame('not_found', $e->errorCode);
        }
    }
}
