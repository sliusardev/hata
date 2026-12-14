<?php

use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Localization\ReservedSlugs;
use Tests\Fixtures\ProductsType;

it('ships ua as a variant of uk', fn () => expect(app(LanguageCatalog::class)->variantsOf('uk'))->toContain('ua'));

it('ships only variants that are valid', function () {
    expect(app(LanguageCatalog::class)->invalidVariants())->toBe([]);
});

it('lets a site replace a language\'s variants', function () {
    config(['hata.content.prefixes' => ['uk' => ['ukr'], 'cs' => []]]);
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('uk'))->toBe(['ukr'])
        ->and($catalog->variantsOf('cs'))->toBe([])
        ->and($catalog->variantsOf('ja'))->toBe(['jp'])
        ->and($catalog->variants())->not->toHaveKey('cs');
});

it('drops invalid variants and names them', function () {
    config(['hata.content.prefixes' => ['uk' => ['UA', 'de', 'x', 'ok1'], 'ru' => ['ok1']]]);
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('uk'))->toBe(['ok1'])
        ->and($catalog->variantsOf('ru'))->toBe([])
        ->and(collect($catalog->invalidVariants())->pluck('reason', 'variant')->all())
        ->toBe(['UA' => 'format', 'de' => 'code', 'x' => 'format', 'ok1' => 'repeated']);
});

it('refuses a variant with a trailing line break', function () {
    config(['hata.content.prefixes' => ['uk' => ["ua\n"]]]);
    expect(app(LanguageCatalog::class)->variantsOf('uk'))->toBe([]);
});

it('gives a repeated variant to the language the site lists first, before the catalogue\'s own', function () {
    config(['hata.content.prefixes' => ['ru' => ['ua']]]);
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('ru'))->toBe(['ua'])
        ->and($catalog->variantsOf('uk'))->toBe([])
        ->and($catalog->invalidVariants())->toBe([['code' => 'uk', 'variant' => 'ua', 'reason' => 'repeated']]);
});

it('recomputes the variants when the config changes', function () {
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('uk'))->toContain('ua');

    config(['hata.content.prefixes' => ['uk' => ['ukr']]]);

    expect(app(LanguageCatalog::class))->toBe($catalog)
        ->and($catalog->variantsOf('uk'))->toBe(['ukr']);
});

it('puts the variants into the route pattern and the reserved slugs', function () {
    expect(preg_match('#^('.app(LanguageCatalog::class)->pattern().')$#', 'ua'))->toBe(1)
        ->and(app(ReservedSlugs::class)->contains('ua'))->toBeTrue();
});

it('lists the invalid variants in hata:content-check', function () {
    config(['hata.content.prefixes' => ['uk' => ['UA', 'de']]]);

    $this->artisan('hata:content-check')
        ->expectsOutputToContain('"UA" of uk')
        ->expectsOutputToContain('"de" of uk')
        ->assertFailed();
});

it('lists in hata:content-check a record whose first segment is a language prefix', function () {
    // stored before the prefix was chosen: a save keeps out of a language prefix, so written around the engine
    Entry::factory()->createQuietly(['slug' => 'ua', 'path' => 'ua']);
    Entry::factory()->create(['slug' => 'about', 'path' => 'about']);

    $this->artisan('hata:content-check')
        ->expectsOutputToContain('1 record(s) cannot be reached')
        ->expectsOutputToContain('/ua')
        ->doesntExpectOutputToContain('/about')
        ->assertFailed();
});

it('leaves out of hata:content-check a record of a type with a base, reachable under that base', function () {
    app(ContentTypes::class)->register(new ProductsType);
    Entry::factory()->create(['type' => 'products', 'slug' => 'ua', 'path' => 'ua']);
    Entry::factory()->create(['type' => 'products', 'slug' => 'jp', 'path' => 'jp', 'deleted_at' => now()]);

    $this->artisan('hata:content-check')->assertSuccessful();

    Entry::factory()->createQuietly(['slug' => 'kr', 'path' => 'kr']);

    $this->artisan('hata:content-check')
        ->expectsOutputToContain('1 record(s) cannot be reached: their address starts with a language prefix')
        ->expectsOutputToContain('/kr')
        ->assertFailed();
});
