<?php

use App\Models\User;
use Hata\Analytics\Tracker;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\AnalyticsSettingsPage;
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

it('is in Site settings, asking for consent on a new site', function () {
    $this->get('/admin/settings/analytics')->assertOk()->assertDontSee('data-test="analytics-from-code"', false);

    Livewire::test(AnalyticsSettingsPage::class)->assertSet('data.analytics_consent', true)->assertSet('data.analytics_google', '');
});

it('needs settings.edit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get('/admin/settings/analytics')->assertForbidden();
});

it('stores the numbers as the services write them', function () {
    Livewire::test(AnalyticsSettingsPage::class)
        ->set('data.analytics_google', ' g-ab12cd34ef ')
        ->set('data.analytics_gtm', 'GTM-AB12CD3')
        ->set('data.analytics_meta', '1234567890123456')
        ->call('save')->assertHasNoErrors();

    expect(config('hata.analytics.google'))->toBe('G-AB12CD34EF')
        ->and(config('hata.analytics.gtm'))->toBe('GTM-AB12CD3')
        ->and(config('hata.analytics.meta'))->toBe('1234567890123456');

    Livewire::test(AnalyticsSettingsPage::class)->set('data.analytics_google', '')->call('save')->assertHasNoErrors();

    expect(config('hata.analytics.google'))->toBeNull()
        ->and(Setting::query()->where('key', 'analytics_google')->exists())->toBeFalse();
});

it('refuses what is not a number of the service', function (string $field, string $value) {
    Livewire::test(AnalyticsSettingsPage::class)->set("data.{$field}", $value)->call('save')->assertHasErrors("data.{$field}");
})->with([
    ['analytics_google', 'UA-12345-1'],
    ['analytics_google', "G-ABCD12');alert(1)//"],
    ['analytics_gtm', 'G-AB12CD34EF'],
    ['analytics_gtm', '<script>'],
    ['analytics_meta', '12345abc'],
]);

it('stores a text and a privacy page per language, and keeps those of a language that is off', function () {
    app(SiteSettings::class)->put(['analytics_consent_text' => ['de' => 'Darf ich?']]);

    Livewire::test(AnalyticsSettingsPage::class)
        ->set('data.analytics_consent_text.uk', 'Можна?')
        ->set('data.analytics_privacy_link.en', '/privacy')
        ->call('save')->assertHasNoErrors();

    expect(config('hata.analytics.consent_text'))->toEqual(['de' => 'Darf ich?', 'uk' => 'Можна?'])
        ->and(config('hata.analytics.privacy_link'))->toEqual(['en' => '/privacy']);
});

it('refuses a privacy page that is no address', function (string $link) {
    Livewire::test(AnalyticsSettingsPage::class)->set('data.analytics_privacy_link.en', $link)->call('save')->assertHasErrors('data.analytics_privacy_link.en');
})->with(['javascript:alert(1)', '//evil.com', 'privacy']);

it('names the trackers added in code', function () {
    Hata::trackers()->add(Tracker::make('clarity')->label('Microsoft Clarity')->script('https://www.clarity.ms/tag/abc'));

    $this->get('/admin/settings/analytics')->assertOk()->assertSee('Microsoft Clarity');
});
