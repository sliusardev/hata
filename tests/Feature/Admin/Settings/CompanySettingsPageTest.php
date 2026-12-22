<?php

use App\Models\User;
use Hata\Livewire\Admin\Settings\CompanySettingsPage;
use Hata\Models\Setting;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'de', 'active' => false]],
        'content_default_locale' => 'en',
    ]);
    $this->actingAs(User::factory()->withRole('admin')->create());
});

it('is in Site settings, and saving it untouched stores nothing', function () {
    $this->get('/admin/settings/company')->assertOk();

    Livewire::test(CompanySettingsPage::class)->assertSet('data.company_type', 'Organization')->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'like', 'company_%')->exists())->toBeFalse();
});

it('needs settings.edit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get('/admin/settings/company')->assertForbidden();
});

it('stores a value per line and a text per language', function () {
    app(SiteSettings::class)->put(['company_city' => ['de' => 'Kiew']]);

    Livewire::test(CompanySettingsPage::class)
        ->set('data.company_phones', " +380 44 123 45 67\r\n\n0 800 123 456 \n")
        ->set('data.company_links', 'https://www.instagram.com/hata')
        ->set('data.company_city.uk', 'Київ')
        ->set('data.company_country', 'UA')
        ->call('save')->assertHasNoErrors();

    expect(config('hata.company.phones'))->toBe(['+380 44 123 45 67', '0 800 123 456'])
        ->and(config('hata.company.links'))->toBe(['https://www.instagram.com/hata'])
        ->and(config('hata.company.city'))->toEqual(['de' => 'Kiew', 'uk' => 'Київ'])
        ->and(config('hata.company.country'))->toBe('UA');

    Livewire::test(CompanySettingsPage::class)
        ->assertSet('data.company_phones', "+380 44 123 45 67\n0 800 123 456")
        ->set('data.company_phones', '')
        ->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'company_phones')->exists())->toBeFalse();
});

it('takes a phone copied from a web page', function () {
    Livewire::test(CompanySettingsPage::class)->set('data.company_phones', "+380\u{A0}44\u{202F}123\u{2011}45\u{2013}67")->call('save')->assertHasNoErrors();

    expect(config('hata.company.phones'))->toBe(['+380 44 123-45-67']);
});

it('refuses what is no phone, email, address or country', function (string $field, string $value) {
    Livewire::test(CompanySettingsPage::class)->set("data.{$field}", $value)->call('save')->assertHasErrors("data.{$field}");
})->with([
    ['company_phones', "+380 44 123 45 67\ncall me"],
    ['company_phones', '---'],
    ['company_email', 'hello'],
    ['company_links', 'javascript:alert(1)'],
    ['company_links', '@hata'],
    ['company_country', 'XX'],
    ['company_type', 'Person'],
]);
