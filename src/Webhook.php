<?php

declare(strict_types=1);

namespace BudgiePay;

/**
 * Verify a webhook delivery. Pass the raw body exactly as received
 * (file_get_contents('php://input')) and the Budgie-Signature header.
 */
final class Webhook
{
    /**
     * @param string|list<string> $secret one signing secret, or several while
     *        rotating ([$new, $old]); every v1 signature in the header is
     *        checked and one match is enough
     * @return array<string, mixed> the decoded event
     */
    public static function verify(string $rawBody, ?string $signatureHeader, string|array $secret, int $toleranceSeconds = 300, ?int $now = null): array
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            throw new WebhookSignatureException('Missing Budgie-Signature header');
        }
        $secrets = array_values(array_filter(is_array($secret) ? $secret : [$secret], fn ($s) => is_string($s) && $s !== ''));
        if ($secrets === []) {
            throw new WebhookSignatureException('No webhook secret configured');
        }
        $t = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) !== 2) {
                continue;
            }
            [$key, $value] = [trim($kv[0]), trim($kv[1])];
            if ($key === 't') {
                $t = $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = strtolower($value);
            }
        }
        if ($t === null || !ctype_digit($t) || $signatures === []) {
            throw new WebhookSignatureException('Malformed Budgie-Signature header');
        }
        $t = (int) $t;
        if (abs(($now ?? time()) - $t) > $toleranceSeconds) {
            throw new WebhookSignatureException('Webhook timestamp outside the tolerance');
        }
        $matched = false;
        foreach ($secrets as $key) {
            $expected = hash_hmac('sha256', "{$t}.{$rawBody}", $key);
            foreach ($signatures as $v1) {
                $matched = hash_equals($expected, $v1) || $matched;
            }
        }
        if (!$matched) {
            throw new WebhookSignatureException('Webhook signature does not match');
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new WebhookSignatureException('Webhook body is not JSON');
        }
        return $event;
    }
}
