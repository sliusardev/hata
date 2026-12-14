<?php

namespace Hata\Support\PublicSite\Transliterators;

use Hata\Contracts\Transliterator;

/**
 * Cyrillic in Latin letters by the Cabinet of Ministers' resolution No. 55 of 27 January 2010 (Ukraine's passport
 * standard): `Віталій Слюсар` → `Vitalii Sliusar`, `Київ` → `Kyiv`, `Згорани` → `Zghorany`. Є, Ї, Й, Ю and Я take
 * their first form (`ye`, `yi`, `y`, `yu`, `ya`) at the start of a word and their second (`ie`, `i`, `i`, `iu`, `ia`)
 * elsewhere; the soft sign and the apostrophe are dropped. Letters outside the Ukrainian alphabet follow the same
 * pattern (Ы `y`, Э `e`, Ё `yo`/`io`, Ў `u`, Ъ dropped). Anything else is left as it is.
 */
final class Kmu2010Transliterator implements Transliterator
{
    private const array LETTERS = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh',
        'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n',
        'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts',
        'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'iu', 'я' => 'ia',
        'ы' => 'y', 'э' => 'e', 'ё' => 'io', 'ў' => 'u', 'ъ' => '',
    ];

    private const array WORD_START = ['є' => 'ye', 'ї' => 'yi', 'й' => 'y', 'ю' => 'yu', 'я' => 'ya', 'ё' => 'yo'];

    private const array APOSTROPHES = ["'", '’', 'ʼ', '`', '‘'];

    public function transliterate(string $text): string
    {
        $chars = mb_str_split($text);
        $out = '';

        foreach ($chars as $i => $char) {
            if (in_array($char, self::APOSTROPHES, true) && $this->isLetter($chars[$i - 1] ?? '') && $this->isLetter($chars[$i + 1] ?? '')) {
                continue;
            }

            $lower = mb_strtolower($char);

            if (! isset(self::LETTERS[$lower])) {
                $out .= $char;

                continue;
            }

            $previous = $chars[$i - 1] ?? '';
            $latin = match (true) {
                $lower === 'г' && mb_strtolower($previous) === 'з' => 'gh',
                isset(self::WORD_START[$lower]) && ! $this->isLetter($previous) && ! in_array($previous, self::APOSTROPHES, true) => self::WORD_START[$lower],
                default => self::LETTERS[$lower],
            };

            if ($lower !== $char && $latin !== '') {
                $next = $chars[$i + 1] ?? '';
                $latin = $next !== '' && mb_strtolower($next) !== $next ? strtoupper($latin) : ucfirst($latin);
            }

            $out .= $latin;
        }

        return $out;
    }

    private function isLetter(string $char): bool
    {
        return $char !== '' && preg_match('/\A\p{L}\z/u', $char) === 1;
    }
}
