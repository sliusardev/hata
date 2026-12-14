<?php

use App\Models\User;
use Hata\Actions\Settings\AddContentLocale;
use Hata\Actions\Settings\SetContentLocaleActive;
use Hata\Livewire\Admin\Settings\SiteSettingsPage;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Seo\SiteName;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function siteSettingsAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

function siteSettingsShareImage(int $width = 1200, int $height = 630): Media
{
    $media = Media::factory()->image($width, $height)->create(['name' => "share-{$width}.png", 'mime' => 'image/png']);
    Storage::disk($media->disk)->put($media->path, 'file');

    return $media;
}

it('is the first tab of the settings cluster, which /admin/settings opens', function () {
    $this->actingAs(siteSettingsAdmin());

    expect(route('admin.pages.site-settings', absolute: false))->toBe('/admin/settings/site');

    $this->get('/admin/settings')->assertRedirect('/admin/settings/site');
    $this->get('/admin/settings/site')->assertOk()
        ->assertSee(__('hata::site_settings.title'))
        ->assertSee('href="'.route('admin.pages.access-settings').'"', false)
        ->assertSee('href="'.route('admin.pages.mail-settings').'"', false);
});

it('saves only the site name and the timezone and reloads the page with a message', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_name.en', 'Hata')
        ->set('data.timezone', 'Europe/Kyiv')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.site-settings'));

    expect(Setting::query()->pluck('value', 'key')->sortKeys()->all())->toBe(['site_name' => 'Hata', 'site_names' => '{"en":"Hata"}', 'timezone' => 'Europe/Kyiv'])
        ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::site_settings.messages.saved'))
        ->and(config('app.name'))->toBe('Hata')
        ->and(config('hata.panel.timezone'))->toBe('Europe/Kyiv');
});

it('keeps an untouched site name following config', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.timezone', 'Europe/Kyiv')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->pluck('value', 'key')->all())->toBe(['timezone' => 'Europe/Kyiv']);
});

it('saving without changes stores nothing', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)->call('save')->assertHasNoErrors();

    expect(Setting::count())->toBe(0);
});

it('validates the site name and the timezone', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_name.en', '')
        ->set('data.timezone', 'Mars/Olympus')
        ->call('save')
        ->assertHasErrors(['data.site_name.en', 'data.timezone']);

    expect(Setting::count())->toBe(0);
});

it('is refused without the settings.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(SiteSettingsPage::class)->assertForbidden();
});

it('a successful save marks the form clean', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_name.en', 'Renamed')
        ->call('save')
        ->assertSet('loaded.site_name', ['en' => 'Renamed'])
        ->assertSet('finished', true);
});

test('saving a chosen page stores the home page', function () {
    $this->actingAs(siteSettingsAdmin());
    $page = Entry::factory()->published()->create(['title' => 'Welcome']);

    Livewire::test(SiteSettingsPage::class)->set('data.home_page', (string) $page->id)->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'home_page')->value('value'))->toBe($page->id)
        ->and(config('hata.content.home_page'))->toBe($page->id);
});

test('a trashed page or a post is refused as the home page', function (string $case) {
    $this->actingAs(siteSettingsAdmin());
    $id = $case === 'trashed'
        ? Entry::factory()->create(['deleted_at' => now()])->id
        : Entry::factory()->create(['type' => 'posts'])->id;

    $form = Livewire::test(SiteSettingsPage::class)->set('data.home_page', (string) $id)->call('save')->assertHasErrors('data.home_page');

    expect($form->errors()->first('data.home_page'))->toBe(__('hata::site_settings.home.unavailable'))
        ->and(Setting::count())->toBe(0);
})->with(['trashed', 'post']);

test('a home page trashed while the form was open is refused', function () {
    $this->actingAs(siteSettingsAdmin());
    $page = Entry::factory()->published()->create();

    $form = Livewire::test(SiteSettingsPage::class)->set('data.home_page', (string) $page->id);
    $page->delete();

    $form->call('save')->assertHasErrors(['data.home_page']);

    expect($form->errors()->first('data.home_page'))->toBe(__('hata::site_settings.home.unavailable'))
        ->and(Setting::count())->toBe(0);
});

test('choosing the built-in home page stores nothing for it again', function () {
    $this->actingAs(siteSettingsAdmin());
    $page = Entry::factory()->published()->create();
    app(SiteSettings::class)->put(['home_page' => $page->id]);

    Livewire::test(SiteSettingsPage::class)
        ->assertSet('data.home_page', (string) $page->id)
        ->set('data.home_page', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'home_page')->exists())->toBeFalse()
        ->and(config('hata.content.home_page'))->toBeNull();
});

test('the home page search finds live pages of the default language by title or slug, at most 20, in one query', function () {
    $this->actingAs(siteSettingsAdmin());
    $about = Entry::factory()->published()->inLocale('uk')->create(['title' => 'Про нас', 'slug' => 'about', 'path' => 'about']);
    $contacts = Entry::factory()->published()->inLocale('uk')->create(['title' => 'Контакти', 'slug' => 'contacts', 'path' => 'contacts']);
    config(['hata.content.default_locale' => 'uk', 'hata.content.locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]]]);
    Entry::factory()->published()->create(['title' => 'Про English']);
    Entry::factory()->inLocale('uk')->create(['type' => 'posts', 'title' => 'Про пост']);
    Entry::factory()->inLocale('uk')->create(['title' => 'Про видалену', 'deleted_at' => now()]);

    $form = Livewire::test(SiteSettingsPage::class);

    DB::enableQueryLog();
    $found = $form->instance()->searchFormSelect('home_page', 'про');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($found)->toBe([['value' => (string) $about->id, 'label' => 'Про нас — /about']])
        ->and($queries)->toBe(1)
        ->and(array_column($form->instance()->searchFormSelect('home_page', ''), 'value'))->toBe([(string) $about->id, (string) $contacts->id])
        ->and(array_column($form->instance()->searchFormSelect('home_page', 'contacts'), 'value'))->toBe([(string) $contacts->id]);

    Entry::factory()->published()->inLocale('uk')->count(25)->create();

    expect($form->instance()->searchFormSelect('home_page', ''))->toHaveCount(20);
});

test('the page holds only the chosen home page as an option, and a stored one gone stays marked', function () {
    $this->actingAs(siteSettingsAdmin());
    $chosen = Entry::factory()->published()->create(['title' => 'Welcome', 'slug' => 'welcome']);
    $other = Entry::factory()->published()->create(['title' => 'Other page', 'slug' => 'other']);
    config(['hata.content.home_page' => $chosen->id]);

    Livewire::test(SiteSettingsPage::class)
        ->assertSet('data.home_page', (string) $chosen->id)
        ->assertSeeHtml('Welcome — /welcome')
        ->assertDontSeeHtml('Other page')
        ->assertSeeHtml("search: 'home_page'");

    $chosen->delete();

    Livewire::test(SiteSettingsPage::class)
        ->assertSet('data.home_page', (string) $chosen->id)
        ->assertSee(__('hata::site_settings.home.missing'));
});

test('a value that is no page id is refused by the form', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)->set('data.home_page', 'about')->call('save')->assertHasErrors(['data.home_page']);

    expect(Setting::count())->toBe(0);
});

test('the description shows a counter of the recommended 160 characters', function () {
    $this->actingAs(siteSettingsAdmin());
    config(['hata.seo.description' => ['en' => 'A site']]);

    Livewire::test(SiteSettingsPage::class)
        ->assertSeeHtml('data-test="recommended-length"')
        ->assertSeeHtml('>6</span> / 160');
});

test('descriptions are stored by active language, blanks removed and off languages kept', function () {
    $this->actingAs(siteSettingsAdmin());
    config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'fr', 'active' => false]]]);
    app(SiteSettings::class)->put(['site_description' => ['fr' => 'Bonjour', 'uk' => 'Старий']]);

    Livewire::test(SiteSettingsPage::class)
        ->assertSet('data.site_description', ['en' => '', 'uk' => 'Старий'])
        ->assertDontSeeHtml('data-test="field-site_description-fr"')
        ->set('data.site_description.uk', 'Опис')
        ->call('save')
        ->assertHasNoErrors();

    expect(json_decode(Setting::query()->where('key', 'site_description')->firstOrFail()->value, true))->toBe(['fr' => 'Bonjour', 'uk' => 'Опис']);

    Livewire::test(SiteSettingsPage::class)->set('data.site_description.uk', '')->set('data.site_description.en', 'Hello')->call('save');
    expect(json_decode(Setting::query()->where('key', 'site_description')->firstOrFail()->value, true))->toBe(['fr' => 'Bonjour', 'en' => 'Hello']);
});

test('a description over 300 characters is an error', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_description.en', str_repeat('a', 301))
        ->call('save')
        ->assertHasErrors('data.site_description.en');

    expect(Setting::count())->toBe(0);
});

test('saving only the site name stores nothing for the other fields', function () {
    $this->actingAs(siteSettingsAdmin());

    Livewire::test(SiteSettingsPage::class)->set('data.site_name.en', 'Renamed')->call('save')->assertHasNoErrors();

    expect(Setting::query()->pluck('key')->sort()->values()->all())->toBe(['site_name', 'site_names']);
});

test('the share image is stored with its usage and warns when it is small', function () {
    $this->actingAs(siteSettingsAdmin());
    $big = siteSettingsShareImage();
    $small = siteSettingsShareImage(500, 300);

    Livewire::test(SiteSettingsPage::class)
        ->set('data.og_image', $small->id)
        ->assertSeeHtml('data-test="share-image-small"')
        ->set('data.og_image', $big->id)
        ->assertDontSeeHtml('data-test="share-image-small"')
        ->assertSeeHtml('data-test="share-image-preview"')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata.seo.image'))->toBe($big->id)
        ->and(MediaUsage::query()->where('field', 'og_image')->count())->toBe(1);

    Livewire::test(SiteSettingsPage::class)->assertSet('data.og_image', $big->id)->set('data.og_image', null)->call('save');
    expect(Setting::query()->where('key', 'og_image')->exists())->toBeFalse();
});

test('a failing share image rolls back a changed site name', function () {
    $this->actingAs(siteSettingsAdmin());
    $svg = Media::factory()->image()->create(['name' => 'a.svg', 'mime' => 'image/svg+xml']);

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_name.en', 'Renamed')
        ->set('data.og_image', $svg->id)
        ->call('save')
        ->assertHasErrors('data.og_image');

    expect(Setting::count())->toBe(0)->and(config('app.name'))->not->toBe('Renamed');
});

test('without media.view a new share image is refused and the stored one kept', function () {
    $stored = siteSettingsShareImage();
    $other = siteSettingsShareImage(1300, 700);
    app(SiteSettings::class)->put(['og_image' => $stored->id]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    Livewire::test(SiteSettingsPage::class)
        ->set('data.site_name.en', 'Renamed')
        ->set('data.og_image', $other->id)
        ->call('save')
        ->assertHasErrors('data.og_image');

    expect(config('hata.seo.image'))->toBe($stored->id)->and(config('app.name'))->not->toBe('Renamed');
});

it('names the site per content language, the default one as app.name, and keeps an off language\'s name', function () {
    $this->actingAs(siteSettingsAdmin());
    app(AddContentLocale::class)->handle(siteSettingsAdmin(), 'uk');
    app(SetContentLocaleActive::class)->handle(siteSettingsAdmin(), 'uk', true);
    app(SiteSettings::class)->put(['site_names' => ['de' => 'Hata DE']]);

    Livewire::test(SiteSettingsPage::class)
        ->assertSet('data.site_name', ['en' => config('app.name'), 'uk' => ''])
        ->assertSeeHtml('wire:model="data.site_name.uk"')
        ->set('data.site_name.en', 'Hata')
        ->set('data.site_name.uk', 'Хата')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('app.name'))->toBe('Hata')
        ->and(config('hata.seo.site_names'))->toBe(['de' => 'Hata DE', 'en' => 'Hata', 'uk' => 'Хата'])
        ->and(SiteName::for('uk'))->toBe('Хата')
        ->and(SiteName::for('en'))->toBe('Hata')
        ->and(SiteName::for('pl'))->toBe('Hata');
});
