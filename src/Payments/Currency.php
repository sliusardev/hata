<?php

namespace Hata\Payments;

use NumberFormatter;

/**
 * What ISO 4217 says of a currency, and an amount in it as people write it.
 */
final class Currency
{
    private const array NO_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const array THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /**
     * How many digits of an amount in minor units stand after the point: 2 for most (`12345` hryvnia is 123.45), 0 for
     * the yen, 3 for the Kuwaiti dinar.
     */
    public static function decimals(string $code): int
    {
        return match (true) {
            in_array(strtoupper($code), self::NO_DECIMALS, true) => 0,
            in_array(strtoupper($code), self::THREE_DECIMALS, true) => 3,
            default => 2,
        };
    }

    /**
     * An amount in minor units in the words of a language: `123450` hryvnia is "1 234,50 ₴" in Ukrainian.
     */
    public static function format(int $amount, string $code, string $locale): string
    {
        $decimals = self::decimals($code);
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

        return (string) $formatter->formatCurrency($amount / 10 ** $decimals, strtoupper($code));
    }
}
