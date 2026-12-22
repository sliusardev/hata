<?php

use App\Models\User;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\GlobalFields\GlobalFieldValues;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\GlobalFieldsSettingsPage;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'pl', 'active' => true], ['code' => 'de', 'active' => false]],
        'content_default_locale' => 'uk',
    ]);
    $this->actingAs(User::factory()->withRole('admin')->create());
});

function contactFields(): void
{
    Hata::globalFields()->add('contacts', fn (): array => [
        Section::make('Contacts')->schema([
            Textarea::make('phones')->label('Phones')->translatable(),
            TextInput::make('hours')->label('Hours')->default('9-18'),
            Toggle::make('delivery')->label('Delivery')->default(true),
            MediaFile::make('map')->label('Map')->accept('image'),
            RichEditor::make('about')->label('About'),
            Repeater::make('offices')->label('Offices')->schema([TextInput::make('city'), TextInput::make('phone')]),
        ]),
    ]);
}

/**
 * The value as the next request reads it.
 */
function freshField(string $name, ?string $locale = null): mixed
{
    app()->forgetInstance(GlobalFieldValues::class);

    return app(GlobalFieldValues::class)->get($name, $locale);
}

it('is no tab and no page until the site declares a field', function () {
    $this->get('/admin/settings/site')->assertOk()->assertDontSee('/admin/settings/global-fields');
    $this->get('/admin/settings/global-fields')->assertNotFound();

    contactFields();

    $this->get('/admin/settings/site')->assertOk()->assertSee('/admin/settings/global-fields');
    $this->get('/admin/settings/global-fields')->assertOk()->assertSee('Contacts')->assertSee('Phones');
});

it('needs settings.edit', function () {
    contactFields();
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get('/admin/settings/global-fields')->assertForbidden();
});

it('stores a value per language and gives a theme the page\'s, else the default language\'s', function () {
    contactFields();
    app(GlobalFieldValues::class)->fields();
    app(SiteSettings::class)->put(['field.phones' => ['de' => '+49 30 1']]);

    Livewire::test(GlobalFieldsSettingsPage::class)
        ->set('data.phones.uk', "+380 44 1\n+380 44 2")
        ->call('save')->assertHasNoErrors();

    expect(freshField('phones', 'uk'))->toBe("+380 44 1\n+380 44 2")
        ->and(freshField('phones', 'pl'))->toBe("+380 44 1\n+380 44 2")
        ->and(freshField('phones', 'de'))->toBe('+49 30 1');

    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.phones.pl', '+48 22 1')->set('data.phones.uk', '')->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'field.phones')->sole()->value)->toEqual(['de' => '+49 30 1', 'pl' => '+48 22 1']);
});

it('shows a default until something is stored, and stores nothing left alone', function () {
    contactFields();

    Livewire::test(GlobalFieldsSettingsPage::class)
        ->assertSet('data.hours', '9-18')->assertSet('data.delivery', true)
        ->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'like', 'field.%')->exists())->toBeFalse()
        ->and(global_field('hours'))->toBe('9-18');

    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.delivery', false)->call('save')->assertHasNoErrors();

    expect(freshField('delivery'))->toBeFalse();
});

it('gives rich text, files and rows ready to print', function () {
    contactFields();
    $map = Media::factory()->image()->create();

    Livewire::test(GlobalFieldsSettingsPage::class)
        ->set('data.map', $map->id)
        ->set('data.about', '<p>We <strong>bake</strong><script>alert(1)</script></p>')
        ->set('data.offices', [['city' => 'Kyiv', 'phone' => '1'], ['city' => 'Lviv', 'phone' => '2']])
        ->call('save')->assertHasNoErrors();

    $about = freshField('about');

    expect($about)->toBeInstanceOf(HtmlString::class)
        ->and($about->toHtml())->toContain('<strong>bake</strong>')->not->toContain('script')
        ->and(global_field('map')->is($map))->toBeTrue()
        ->and(global_field('offices'))->toBe([['city' => 'Kyiv', 'phone' => '1'], ['city' => 'Lviv', 'phone' => '2']]);
});

it('records where a file is used and forgets a deleted one', function () {
    contactFields();
    $map = Media::factory()->image()->create();
    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.map', $map->id)->call('save')->assertHasNoErrors();

    $row = Setting::query()->where('key', 'field.map')->sole();
    expect(MediaUsage::query()->where('media_id', $map->id)->sole()->field)->toBe('field.map')
        ->and($row->mediaUsageLabel('field.map'))->toContain('Map')
        ->and($row->mediaUsageUrl('field.map', auth()->user()))->toBe(route('admin.pages.global-fields-settings'));

    $row->forgetMedia('field.map', $map->id);
    expect(freshField('map'))->toBeNull()->and(Setting::query()->where('key', 'field.map')->exists())->toBeFalse();

    $other = Media::factory()->image()->create();
    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.map', $other->id)->call('save');
    expect(MediaUsage::query()->where('media_id', $other->id)->exists())->toBeTrue();
    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.map', null)->call('save')->assertHasNoErrors();
    expect(MediaUsage::query()->where('media_id', $other->id)->exists())->toBeFalse();
});

it('gives the fallback for an empty and for an unknown field', function () {
    contactFields();

    expect(global_field('phones', 'none'))->toBe('none')
        ->and(global_field('about', 'none'))->toBe('none')
        ->and(global_field('offices'))->toBe([])
        ->and(global_field('nope'))->toBeNull();
});

it('counts a value whose field changed its kind as not stored', function () {
    app(SiteSettings::class)->define('field.hours')->put(['field.hours' => ['uk' => '9-18']]);
    Hata::globalFields()->add('contacts', fn (): array => [TextInput::make('hours')]);

    expect(global_field('hours'))->toBeNull();
    Livewire::test(GlobalFieldsSettingsPage::class)->assertOk();
});

it('draws a group only for a user it allows', function () {
    contactFields();
    Hata::globalFields()->add('legal', fn (): array => [TextInput::make('edrpou')->label('Registry code')], permission: 'users.delete');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    $this->get('/admin/settings/global-fields')->assertOk()->assertSee('Phones')->assertDontSee('Registry code');
});

it('keeps a secret encrypted and out of the page', function () {
    Hata::globalFields()->add('maps', fn (): array => [TextInput::make('maps_key')->password()]);

    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.maps_key', 'secret-key')->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'field.maps_key')->sole()->value)->not->toContain('secret-key')
        ->and(freshField('maps_key'))->toBe('secret-key');
    $this->get('/admin/settings/global-fields')->assertOk()->assertDontSee('secret-key');
});

it('refuses a name two groups declare', function () {
    contactFields();
    Hata::globalFields()->add('shop', fn (): array => [TextInput::make('hours')]);

    expect(fn () => global_field('hours'))->toThrow(LogicException::class, 'The global field [hours] of the group [shop] is left out');
});

it('costs no query, and one for all the files', function () {
    contactFields();
    Hata::globalFields()->add('look', fn (): array => [MediaFile::make('banner')]);
    $files = Media::factory()->image()->count(2)->create();
    app(GlobalFieldValues::class)->fields();
    app(SiteSettings::class)->put(['field.hours' => '10-19', 'field.map' => $files[0]->id, 'field.banner' => $files[1]->id]);
    app(SiteSettings::class)->stored();
    app()->forgetInstance(GlobalFieldValues::class);
    DB::enableQueryLog();

    expect(global_field('hours'))->toBe('10-19')->and(DB::getQueryLog())->toBe([])
        ->and(global_field('map'))->not->toBeNull()->and(global_field('banner'))->not->toBeNull()
        ->and(DB::getQueryLog())->toHaveCount(1);
});

it('is listed by hata:admin', function () {
    contactFields();

    $this->artisan('hata:admin')->expectsOutputToContain('fields [phones, hours, delivery, map, about, offices]')->assertSuccessful();
});

it('refuses a value too large for the column, all languages together', function () {
    contactFields();
    app(GlobalFieldValues::class)->fields();
    app(SiteSettings::class)->put(['field.phones' => ['de' => str_repeat('ї', 4000)]]);

    Livewire::test(GlobalFieldsSettingsPage::class)
        ->set('data.phones.uk', str_repeat('ї', 4000))->set('data.phones.pl', str_repeat('ї', 4500))
        ->call('save')->assertHasErrors('data.phones.pl')->assertSee(__('hata::site_settings.global_fields.too_large'));

    expect(array_keys(Setting::query()->where('key', 'field.phones')->sole()->value))->toBe(['de']);
});

it('keeps what another administrator saved in another language meanwhile', function () {
    contactFields();
    app(GlobalFieldValues::class)->fields();
    app(SiteSettings::class)->put(['field.phones' => ['uk' => '1', 'pl' => '1']]);
    $first = Livewire::test(GlobalFieldsSettingsPage::class);
    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.phones.pl', '2')->call('save')->assertHasNoErrors();

    $first->set('data.phones.uk', '3')->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'field.phones')->sole()->value)->toEqual(['uk' => '3', 'pl' => '2']);
});

it('stores nothing a forged request sends for a group the user may not edit', function () {
    contactFields();
    Hata::globalFields()->add('legal', fn (): array => [TextInput::make('edrpou')], permission: 'users.delete');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    Livewire::test(GlobalFieldsSettingsPage::class)->set('data.edrpou', 'forged')->set('data.hours', '1-2')->call('save');

    expect(Setting::query()->where('key', 'like', 'field.%')->pluck('key')->all())->toBe(['field.hours']);
});

it('is no page for a user none of the groups allows', function () {
    Hata::globalFields()->add('legal', fn (): array => [TextInput::make('edrpou')], permission: 'users.delete');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    $this->get('/admin/settings/site')->assertOk()->assertDontSee('/admin/settings/global-fields');
    $this->get('/admin/settings/global-fields')->assertNotFound();
});

it('gives the file of a default', function () {
    $file = Media::factory()->image()->create();
    Hata::globalFields()->add('look', fn (): array => [MediaFile::make('banner')->default($file->id)]);

    expect(global_field('banner')?->is($file))->toBeTrue();
});

it('refuses a password that is translatable or a number', function (TextInput $field) {
    Hata::globalFields()->add('maps', fn (): array => [$field]);

    expect(fn () => global_field('maps_key'))->toThrow(LogicException::class, 'cannot be translatable() or numeric()');
})->with([
    'translatable' => fn () => TextInput::make('maps_key')->password()->translatable(),
    'numeric' => fn () => TextInput::make('maps_key')->password()->numeric(),
]);

it('answers with a value written in the same request', function () {
    contactFields();
    expect(global_field('hours'))->toBe('9-18');

    app(SiteSettings::class)->put(['field.hours' => '10-19']);

    expect(global_field('hours'))->toBe('10-19');
});

it('names a file\'s use by the label the page gives the field', function () {
    Lang::addLines(['hata_pages.global-fields-settings.fields.banner' => 'The banner'], 'en');
    app()->setLocale('en');
    Hata::globalFields()->add('look', fn (): array => [MediaFile::make('banner'), MediaFile::make('bare')]);

    expect(app(GlobalFieldValues::class)->usageLabel('field.banner'))->toBe('Global field: The banner')
        ->and(app(GlobalFieldValues::class)->usageLabel('field.bare'))->toBe('Global field: bare')
        ->and(app(GlobalFieldValues::class)->usageLabel('field.gone'))->toBe('Global field: gone');
});

it('takes a deleted file out of galleries, rows and languages that are off', function () {
    Hata::globalFields()->add('look', fn (): array => [
        Gallery::make('photos'),
        Repeater::make('team')->schema([TextInput::make('name'), MediaFile::make('photo')]),
        MediaFile::make('price')->translatable(),
    ]);
    [$gone, $kept] = Media::factory()->image()->count(2)->create()->all();
    app(GlobalFieldValues::class)->fields();
    app(SiteSettings::class)->put([
        'field.photos' => [$gone->id, $kept->id],
        'field.team' => [['name' => 'A', 'photo' => $gone->id]],
        'field.price' => ['uk' => $kept->id, 'de' => $gone->id],
    ]);

    foreach (['photos', 'team', 'price'] as $name) {
        Setting::query()->where('key', "field.{$name}")->sole()->forgetMedia("field.{$name}", $gone->id);
    }

    expect(array_map(fn (Media $photo): int => $photo->id, [...freshField('photos')]))->toBe([$kept->id])
        ->and(global_field('team')[0]['name'])->toBe('A')
        ->and(global_field('team')[0]['photo'] ?? null)->toBeNull()
        ->and(Setting::query()->where('key', 'field.price')->sole()->value)->toBe(['uk' => $kept->id]);
});

it('is listed by hata:admin with its mistakes too', function () {
    contactFields();
    Hata::globalFields()->add('shop', fn (): array => [TextInput::make('hours')])->add('Bad key', fn (): array => []);

    $this->artisan('hata:admin')->expectsOutputToContain('fields [hours]')->assertSuccessful();
});

it('lays the fields out in tabs and saves them all with one Save', function () {
    Hata::globalFields()->add('company', fn (): array => [
        Tabs::make()->tabs([
            Tab::make('Company')->id('company')->schema([TextInput::make('legal_name')]),
            Tab::make('Phones')->id('phones')->schema([Textarea::make('phones')->translatable(), TextInput::make('hours')->required()]),
        ]),
    ]);

    $page = Livewire::test(GlobalFieldsSettingsPage::class)->assertSee('Company')->assertSee('Phones');
    $page->set('data.legal_name', 'Hata LLC')->set('data.hours', '')->call('save')->assertHasErrors('data.hours');
    $page->set('data.hours', '9-18')->set('data.phones.uk', '044')->call('save')->assertHasNoErrors();

    expect(freshField('legal_name'))->toBe('Hata LLC')
        ->and(freshField('hours'))->toBe('9-18')
        ->and(freshField('phones', 'uk'))->toBe('044');
});

it('comes back to the open tab after Save', function (string $from, string $to) {
    contactFields();

    // Livewire's test client sends no headers with an update
    $forget = \Livewire\on('call', fn () => request()->headers->set('referer', url($from)));

    try {
        Livewire::test(GlobalFieldsSettingsPage::class)->set('data.hours', '10-19')->call('save')->assertRedirect(url($to));
    } finally {
        $forget();
    }
})->with([
    ['/admin/settings/global-fields?tab=phones', '/admin/settings/global-fields?tab=phones'],
    ['/admin/settings/global-fields', '/admin/settings/global-fields'],
    ['/elsewhere?tab=phones', '/admin/settings/global-fields'],
]);
