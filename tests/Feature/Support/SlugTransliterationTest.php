<?php

use Hata\Contracts\Transliterator;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\Slugs;
use Hata\Support\PublicSite\Transliterators\Kmu2010Transliterator;

test('Ukrainian follows KMU 2010, its own examples included', function (string $text, string $latin) {
    expect((new Kmu2010Transliterator)->transliterate($text))->toBe($latin);
})->with([
    ['Віталій Слюсар', 'Vitalii Sliusar'],
    ['Київ Харків Біла Церква', 'Kyiv Kharkiv Bila Tserkva'],
    ['Згорани Розгон', 'Zghorany Rozghon'],
    ['Єнакієве Юрій Яготин Їжакевич Йосипівка', 'Yenakiieve Yurii Yahotyn Yizhakevych Yosypivka'],
    ['Знам’янка Подвір\'я Ольга', 'Znamianka Podviria Olha'],
    ['Щербухи Ґорґани Жашків', 'Shcherbukhy Gorgany Zhashkiv'],
    ['ЩУКА', 'SHCHUKA'],
    ['Hata 2026: Хата', 'Hata 2026: Khata'],
]);

test('a Ukrainian title makes a KMU 2010 slug, other languages get Laravel\'s rules', function () {
    expect(Slugs::from('Віталій Слюсар', 'uk'))->toBe('vitalii-sliusar')
        ->and(Slugs::from('Жовта хата, Київ', 'uk'))->toBe('zhovta-khata-kyiv')
        ->and(Slugs::from('Жовта хата', 'en'))->toBe(Str::slug('Жовта хата'))
        ->and(Slugs::from('Müller', 'de'))->toBe('mueller')
        ->and(Slugs::from('!!!', 'uk'))->toBe('');
});

test('a language code with a region falls back to its base language', function () {
    expect(Slugs::from('Жовта хата', 'uk-UA'))->toBe('zhovta-khata')
        ->and(Slugs::from('Жовта хата', 'uk_UA'))->toBe('zhovta-khata');
});

test('without a language the site\'s default content language decides', function () {
    expect(Slugs::from('Хата'))->toBe(Slugs::from('Хата', app(ContentLocales::class)->defaultCode()));
});

test('a site replaces, adds or drops a transliterator in config', function () {
    $dstu = new class implements Transliterator
    {
        public function transliterate(string $text): string
        {
            return strtr($text, ['Київ' => 'Kyjiv']);
        }
    };
    app()->instance($dstu::class, $dstu);

    config(['hata.content.transliterators' => ['uk' => $dstu::class]]);
    expect(Slugs::from('Київ', 'uk'))->toBe('kyjiv');

    config(['hata.content.transliterators' => ['uk' => null, '*' => Kmu2010Transliterator::class]]);
    expect(Slugs::from('Хата', 'uk'))->toBe(Str::slug('Хата', language: 'uk'))
        ->and(Slugs::from('Хата', 'en'))->toBe('khata');
});

test('a transliterator class must implement the contract', function () {
    config(['hata.content.transliterators' => ['uk' => stdClass::class]]);

    Slugs::from('Хата', 'uk');
})->throws(InvalidArgumentException::class, 'must implement');
