<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use Illuminate\Support\Str;
use JsonException;

/**
 * JSON for e-conomic without floats in either direction. json_encode() can't write 135.00
 * and json_decode() turns 1009.11 into a float, so amounts travel as strings in PHP and
 * are swapped into, or out of, the raw JSON text.
 */
final class EconomicJson
{
    /**
     * Keys whose numbers are amounts or rates. Their values are decoded as decimal strings.
     */
    private const array DECIMAL_KEYS = [
        'balance', 'costPrice', 'costPriceInBaseCurrency', 'discountPercentage', 'dueAmount',
        'exchangeRate', 'grossAmount', 'grossAmountInBaseCurrency', 'marginInBaseCurrency',
        'marginPercentage', 'netAmount', 'netAmountInBaseCurrency', 'quantity', 'recommendedPrice',
        'roundingAmount', 'salesPrice', 'totalNetAmount', 'unitCostPrice', 'unitNetPrice', 'vatAmount',
        'vatRate',
    ];

    /**
     * @param  array<array-key, mixed>  $payload  may hold EconomicAmount values at any depth
     *
     * @throws JsonException
     */
    public static function encode(array $payload): string
    {
        // A per-call marker, so text in a description can never be mistaken for an amount.
        $marker = 'economic-amount-'.Str::random(16);

        array_walk_recursive($payload, function (mixed &$value) use ($marker): void {
            if ($value instanceof EconomicAmount) {
                $value = $marker.':'.$value->decimal;
            }
        });

        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return (string) preg_replace('/"'.$marker.':(-?\d+(?:\.\d+)?)"/', '$1', $json);
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws JsonException
     */
    public static function decode(string $json): array
    {
        $pattern = '/"('.implode('|', self::DECIMAL_KEYS).')"(\s*:\s*)(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=\s*[,}\]])/';
        $quoted = (string) preg_replace($pattern, '"$1"$2"$3"', $json);

        $decoded = json_decode($quoted, true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
}
