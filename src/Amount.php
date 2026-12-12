<?php

declare(strict_types=1);

namespace BudgiePay;

/** Convert between human amounts ("25.5") and base units ("25500000"). */
final class Amount
{
    public static function toBaseUnits(string $amount, int $decimals): string
    {
        $s = str_replace(',', '.', trim($amount));
        if (!preg_match('/^\d+(\.\d+)?$/', $s)) {
            throw new \InvalidArgumentException("Invalid amount: {$amount}");
        }
        [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '');
        if (strlen($frac) > $decimals) {
            throw new \InvalidArgumentException("Amount has more than {$decimals} decimals: {$amount}");
        }
        $units = ltrim($whole . str_pad($frac, $decimals, '0'), '0');
        return $units === '' ? '0' : $units;
    }

    public static function fromBaseUnits(string $units, int $decimals): string
    {
        if (!preg_match('/^\d+$/', $units)) {
            throw new \InvalidArgumentException("Invalid base units: {$units}");
        }
        $s = ltrim($units, '0');
        if ($decimals === 0) {
            return $s === '' ? '0' : $s;
        }
        $padded = str_pad($s, $decimals + 1, '0', STR_PAD_LEFT);
        $whole = substr($padded, 0, -$decimals);
        $frac = rtrim(substr($padded, -$decimals), '0');
        return $frac === '' ? $whole : "{$whole}.{$frac}";
    }
}
