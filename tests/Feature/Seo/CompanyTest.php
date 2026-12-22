<?php

use Hata\Support\Localization\Countries;
use Hata\Support\Seo\Company;
use Hata\Support\Settings\SiteSettings;

it('gives a theme the company in the page\'s language, else in the default one', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
        'company_phones' => ['+380 (44) 123-45-67', '0 800 123 456'],
        'company_street' => ['uk' => 'Садова, 1', 'en' => '1 Sadova St'],
        'company_city' => ['uk' => 'Київ'],
        'company_country' => 'UA',
    ]);

    $company = hata_company();

    expect($company->phone())->toBe('+380 (44) 123-45-67')
        ->and($company->phoneUrl())->toBe('tel:+380441234567')
        ->and($company->phoneUrl($company->phones[1]))->toBe('tel:0800123456')
        ->and($company->address())->toBe('Садова, 1, Київ')
        ->and($company->countryName())->toBe('Україна')
        ->and(Company::for('en')->address())->toBe('1 Sadova St, Київ');
});

it('is empty, not broken, without anything entered', function () {
    $company = hata_company();

    expect($company->phones)->toBe([])
        ->and($company->phoneUrl())->toBe('')
        ->and($company->address())->toBeNull()
        ->and($company->countryName())->toBeNull();
});

it('names every country', function () {
    expect(Countries::names('en'))->toHaveCount(249)->toHaveKey('UA', 'Ukraine')
        ->and(array_filter(Countries::names('uk'), fn (string $name, string $code): bool => $name === $code, ARRAY_FILTER_USE_BOTH))->toBe([]);
});
