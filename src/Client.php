<?php

declare(strict_types=1);

namespace BudgiePay;

/**
 * BudgiePay API client.
 *
 *   $budgie = new \BudgiePay\Client(getenv('BUDGIEPAY_API_KEY'));
 *   $payment = $budgie->createPaymentForAmount('25.50', 'USDT', 'tron', ['reference' => 'order-1042'], 'order-1042');
 *   header('Location: ' . $budgie->checkoutUrl($payment));
 *
 * Amounts in API payloads are base units as decimal strings.
 */
class Client
{
    public const DEFAULT_API_BASE = 'https://api.budgiepay.online';
    public const DEFAULT_APP_BASE = 'https://budgiepay.online';
    public const VERSION = '0.3.0';

    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{0:int,1:string} */
    private $transport;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiBase = self::DEFAULT_API_BASE,
        private readonly string $appBase = self::DEFAULT_APP_BASE,
        ?callable $transport = null,
        private readonly int $timeout = 30,
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('BudgiePay: an API key is required');
        }
        $this->transport = $transport;
    }

    // Assets ----------------------------------------------------------------

    /** @return list<array<string, mixed>> every asset on the platform (public) */
    public function listAssets(): array
    {
        return $this->request('GET', '/api/v1/supported-assets', null, null, false);
    }

    /** @return array<string, mixed> the enabled asset for a symbol and network, e.g. ('USDT', 'tron') */
    public function findAsset(string $symbol, string $network): array
    {
        foreach ($this->listAssets() as $a) {
            if (($a['status'] ?? '') === 'enabled' && strcasecmp($a['symbol'], $symbol) === 0 && $a['network'] === strtolower($network)) {
                return $a;
            }
        }
        throw new BudgiePayException("{$symbol} on {$network} is not an enabled asset", 404, 'asset_not_found');
    }

    // Payments --------------------------------------------------------------

    /**
     * @param array{asset_id:string, amount:string, description?:string, reference?:string, expires_in_minutes?:int} $params
     * @return array<string, mixed>
     */
    public function createPayment(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/api/v1/payment-intents', $params, $idempotencyKey);
    }

    /**
     * Create a payment from a human amount such as "25.50".
     * @param array{description?:string, reference?:string, expires_in_minutes?:int} $extra
     * @return array<string, mixed>
     */
    public function createPaymentForAmount(string $amount, string $symbol, string $network, array $extra = [], ?string $idempotencyKey = null): array
    {
        $asset = $this->findAsset($symbol, $network);
        return $this->createPayment($extra + [
            'asset_id' => $asset['id'],
            'amount' => Amount::toBaseUnits($amount, (int) $asset['decimals']),
        ], $idempotencyKey);
    }

    /** @return array<string, mixed> the payment with its transfers and history */
    public function getPayment(string $id): array
    {
        return $this->request('GET', '/api/v1/payment-intents/' . rawurlencode($id));
    }

    /**
     * @param array{status?:string, before?:string, limit?:int} $query
     * @return list<array<string, mixed>>
     */
    public function listPayments(array $query = []): array
    {
        $qs = http_build_query(array_filter($query, static fn ($v) => $v !== null));
        return $this->request('GET', '/api/v1/payment-intents' . ($qs !== '' ? "?{$qs}" : ''));
    }

    /** @return array<string, mixed> */
    public function cancelPayment(string $id): array
    {
        return $this->request('POST', '/api/v1/payment-intents/' . rawurlencode($id) . '/cancel');
    }

    /**
     * Demo keys only: finish an open demo payment as if the customer had paid
     * ('paid', 'overpaid' = 10% more) or let it run out ('expired'). Webhooks
     * are sent as for a real payment. A live key gets a 409.
     * @return array<string, mixed>
     */
    public function simulatePayment(string $id, string $outcome): array
    {
        return $this->request('POST', '/api/v1/payment-intents/' . rawurlencode($id) . '/simulate', ['outcome' => $outcome]);
    }

    /** Whether this client uses a demo key (bk_test_): payments move no real money. */
    public function isDemo(): bool
    {
        return str_starts_with($this->apiKey, 'bk_test_');
    }

    /** @param array<string, mixed> $payment */
    public function checkoutUrl(array $payment): string
    {
        return rtrim($this->appBase, '/') . '/pay/' . $payment['checkout_token'];
    }

    /** Only paid and overpaid are final. Confirming is not.
     * @param array<string, mixed> $payment */
    public static function isFinal(array $payment): bool
    {
        return in_array($payment['status'] ?? '', ['paid', 'overpaid'], true);
    }

    // Links, balances, withdrawals, webhooks --------------------------------

    /**
     * @param array{asset_id:string, amount:string, description?:string, expires_in_minutes?:int} $params
     * @return array<string, mixed>
     */
    public function createPaymentLink(array $params): array
    {
        return $this->request('POST', '/api/v1/payment-links', $params);
    }

    /** @return list<array<string, mixed>> */
    public function listPaymentLinks(): array
    {
        return $this->request('GET', '/api/v1/payment-links');
    }

    /** @param array<string, mixed> $link */
    public function paymentLinkUrl(array $link): string
    {
        return rtrim($this->appBase, '/') . '/l/' . $link['token'];
    }

    /** @return list<array<string, mixed>> */
    public function listBalances(): array
    {
        return $this->request('GET', '/api/v1/balances');
    }

    /** @return list<array<string, mixed>> */
    public function listWithdrawals(): array
    {
        return $this->request('GET', '/api/v1/withdrawals');
    }

    /** @return array<string, mixed> */
    public function getWithdrawal(string $id): array
    {
        return $this->request('GET', '/api/v1/withdrawals/' . rawurlencode($id));
    }

    /** @return array{event_id:string, deliveries:int} */
    public function sendTestWebhook(): array
    {
        return $this->request('POST', '/api/v1/webhooks/test');
    }

    // Transport -------------------------------------------------------------

    /** @return mixed */
    private function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null, bool $auth = true)
    {
        $headers = ['Accept: application/json', 'User-Agent: budgiepay-php/' . self::VERSION];
        if ($auth) {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }
        $payload = null;
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        $url = rtrim($this->apiBase, '/') . $path;
        [$status, $text] = $this->transport !== null
            ? ($this->transport)($method, $url, $headers, $payload)
            : $this->curl($method, $url, $headers, $payload);
        $json = $text === '' ? null : json_decode($text, true);
        if ($status < 200 || $status >= 300) {
            $err = is_array($json) ? ($json['error'] ?? []) : [];
            throw new BudgiePayException($err['message'] ?? "HTTP {$status}", $status, $err['code'] ?? 'http_error', $err['details'] ?? null);
        }
        return $json;
    }

    /** @return array{0:int, 1:string} */
    private function curl(string $method, string $url, array $headers, ?string $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $text = curl_exec($ch);
        if ($text === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new BudgiePayException("Network error: {$error}", 0, 'network_error');
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, (string) $text];
    }
}
