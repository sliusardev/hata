<?php

namespace Hata\Support\Localization;

use Collator;
use Locale;

/**
 * The countries of ISO 3166-1 by their two-letter code, named in a language by PHP's `intl` extension (the code itself
 * without it).
 */
final class Countries
{
    private const string CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

    /**
     * Every country's name by its code, in the order of the language (this request's by default).
     *
     * @return array<string, string>
     */
    public static function names(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $names = [];

        foreach (explode(' ', self::CODES) as $code) {
            $names[$code] = self::name($code, $locale);
        }

        class_exists(Collator::class) ? (new Collator($locale))->asort($names) : asort($names);

        return $names;
    }

    public static function name(string $code, ?string $locale = null): string
    {
        $name = class_exists(Locale::class) ? Locale::getDisplayRegion('-'.$code, $locale ?? app()->getLocale()) : '';

        return is_string($name) && $name !== '' ? $name : $code;
    }
}
