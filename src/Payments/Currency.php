<?php

namespace Hata\Payments;

use NumberFormatter;
use ResourceBundle;

/**
 * What ISO 4217 says of a currency, and an amount in it as people write it.
 */
final class Currency
{
    private const array NO_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const array THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /**
     * The currencies in use (ISO 4217, without funds, metals and test codes).
     */
    private const string CODES = 'AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BHD BIF BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD UYU UZS VES VND VUV WST XAF XCD XCG XOF XPF YER ZAR ZMW ZWG';

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return explode(' ', self::CODES);
    }

    /**
     * The currencies in use with their names in a language, for a choice of one: `UAH` => "UAH, Ukrainian Hryvnia".
     *
     * @return array<string, string>
     */
    public static function names(string $locale): array
    {
        $known = ResourceBundle::create($locale, 'ICUDATA-curr')?->get('Currencies');
        $names = [];

        foreach (self::codes() as $code) {
            $name = $known instanceof ResourceBundle ? $known->get($code)?->get(1) : null;
            $names[$code] = is_string($name) ? "{$code}, {$name}" : $code;
        }

        return $names;
    }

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
     * An amount as a person typed it (`1234.5` hryvnia) in minor units (`123450`); null when it is finer than the currency.
     */
    public static function toMinor(int|float $amount, string $code): ?int
    {
        $scaled = $amount * 10 ** self::decimals($code);
        $minor = (int) round($scaled);

        return abs($scaled - $minor) < 0.001 ? $minor : null;
    }

    /**
     * An amount in minor units as a number to type over: `123450` hryvnia is `1234.5`.
     */
    public static function toMajor(int $amount, string $code): int|float
    {
        return $amount / 10 ** self::decimals($code);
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
