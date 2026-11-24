<?php

namespace App\Support;

use App\Models\Tenant;

class MoneyFormatter
{
    /**
     * Format a minor-unit integer (e.g. 1250000) into school's currency (e.g. ₹12,500.00, $1,250.00, AED 4,500.00)
     */
    public static function format(int|float $amountMinor, ?Tenant $tenant = null, bool $withCode = false): string
    {
        $tenant = $tenant ?? (app()->bound('currentTenant') ? app('currentTenant') : null);

        $symbol = $tenant?->currencySymbol() ?? '₹';
        $code = $tenant?->currency() ?? 'INR';
        $minorUnits = $tenant?->currencyMinorUnits() ?? 2;

        $divisor = 10 ** $minorUnits;
        $decimalValue = $amountMinor / $divisor;
        $formattedNumber = number_format($decimalValue, $minorUnits);

        // Format symbol: if symbol contains letters (e.g. AED, USD, SAR), add a space
        $prefix = preg_match('/[A-Za-z]/', $symbol) ? $symbol . ' ' : $symbol;

        if ($withCode && $code !== $symbol) {
            return "{$prefix}{$formattedNumber} {$code}";
        }

        return "{$prefix}{$formattedNumber}";
    }

    /**
     * Convert decimal amount to integer minor units
     */
    public static function toMinor(float|string $decimalAmount, int $minorUnits = 2): int
    {
        $multiplier = 10 ** $minorUnits;
        return (int) round(((float) $decimalAmount) * $multiplier);
    }

    /**
     * Convert integer minor units to float decimal
     */
    public static function toDecimal(int $minorAmount, int $minorUnits = 2): float
    {
        $divisor = 10 ** $minorUnits;
        return (float) ($minorAmount / $divisor);
    }
}
