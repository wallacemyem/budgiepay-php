<?php

declare(strict_types=1);

namespace BudgiePay;

/**
 * Verify a webhook delivery. Pass the raw body exactly as received
 * (file_get_contents('php://input')) and the Budgie-Signature header.
 */
final class Webhook
{
    /** @return array<string, mixed> the decoded event */
    public static function verify(string $rawBody, ?string $signatureHeader, string $secret, int $toleranceSeconds = 300, ?int $now = null): array
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            throw new WebhookSignatureException('Missing Budgie-Signature header');
        }
        $parts = [];
        foreach (explode(',', $signatureHeader) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }
        if (!isset($parts['t'], $parts['v1']) || !ctype_digit($parts['t'])) {
            throw new WebhookSignatureException('Malformed Budgie-Signature header');
        }
        $t = (int) $parts['t'];
        if (abs(($now ?? time()) - $t) > $toleranceSeconds) {
            throw new WebhookSignatureException('Webhook timestamp outside the tolerance');
        }
        $expected = hash_hmac('sha256', "{$t}.{$rawBody}", $secret);
        if (!hash_equals($expected, strtolower($parts['v1']))) {
            throw new WebhookSignatureException('Webhook signature does not match');
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new WebhookSignatureException('Webhook body is not JSON');
        }
        return $event;
    }
}
