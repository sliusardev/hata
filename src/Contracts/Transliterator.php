<?php

namespace Hata\Contracts;

/**
 * Turns a text in one language into Latin letters before `Slugs::from()` makes a slug of it. Registered per language
 * in `hata.content.transliterators`; whatever it leaves outside ASCII is handled by `Str::slug()`.
 */
interface Transliterator
{
    public function transliterate(string $text): string;
}
