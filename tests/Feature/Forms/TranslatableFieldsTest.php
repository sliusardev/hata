<?php

use App\Models\User;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;
use Tests\Fixtures\Pages\TabbedFormPage;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
    TabbedFormPage::$configure = null;
    TabbedFormPage::$components = [
        Tabs::make()->tabs([
            Tab::make('Main')->schema([
                TextInput::make('slogan')->label('Slogan')->translatable()->required()->rules(['max:5'])->default('Hi'),
            ]),
        ]),
    ];
    Hata::pages()->add(TabbedFormPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'tabbed-form.view'])->create());
});

afterEach(function () {
    TabbedFormPage::$components = null;
});

function sloganForm(): Form
{
    return Form::make([TextInput::make('slogan')->label('Slogan')->translatable()->required()->rules(['max:5'])->default('Hi')]);
}

it('draws one input per content language', function () {
    $html = Livewire::test(TabbedFormPage::class)->assertOk()->html();

    expect($html)->toContain('wire:model="data.slogan.uk"')
        ->toContain('wire:model="data.slogan.en"')
        ->toContain('Slogan · Українська')
        ->toContain('Slogan · English');
});

it('switches the languages by tabs under one label, opening the first language with an error', function () {
    $html = Livewire::test(TabbedFormPage::class)->html();

    expect($html)->toContain('data-test="field-slogan-languages"')
        ->toContain('data-test="field-slogan-tab-uk"')
        ->toContain('data-test="field-slogan-tab-en"')
        ->toContain('x-data="{ language: \'uk\' }"')
        ->toContain('aria-label="Slogan · English"');

    $failed = Livewire::test(TabbedFormPage::class)
        ->set('data.slogan', ['uk' => 'Так', 'en' => 'Too long'])
        ->call('save')
        ->html();

    expect($failed)->toContain('x-data="{ language: \'en\' }"')
        ->toContain('data-test="field-slogan-tab-error-en"')
        ->not->toContain('data-test="field-slogan-tab-error-uk"')
        // the message itself, though the input under the tabs has no label of its own
        ->toMatch('/data-flux-error[^>]*>(?:(?!<\/div>).)*\(English\)/s');
});

it('validates each language, the required rule in the default language only', function () {
    Livewire::test(TabbedFormPage::class)
        ->set('data.slogan', ['uk' => '', 'en' => ''])
        ->call('save')
        ->assertHasErrors(['data.slogan.uk' => 'required'])
        ->assertHasNoErrors('data.slogan.en');

    $page = Livewire::test(TabbedFormPage::class)
        ->set('data.slogan', ['uk' => 'Так', 'en' => 'Too long'])
        ->call('save')
        ->assertHasErrors(['data.slogan.en' => 'max'])
        ->assertHasNoErrors('data.slogan.uk');

    expect($page->errors()->first('data.slogan.en'))->toContain('Slogan (English)');
});

it('keeps only the default language required when the field also has an exclude rule', function () {
    $form = Form::make([TextInput::make('slogan')->translatable()->required()->rules(['exclude_if:data.off,1'])]);

    expect($form->rules())->toBe([
        'data.slogan.uk' => ['exclude_if:data.off,1', 'required', 'string', 'max:255'],
        'data.slogan.en' => ['exclude_if:data.off,1', 'nullable', 'string', 'max:255'],
    ]);
});

it('gives rules and labels per language', function () {
    $form = sloganForm();

    expect($form->rules())->toBe([
        'data.slogan.uk' => ['required', 'string', 'max:255', 'max:5'],
        'data.slogan.en' => ['nullable', 'string', 'max:255', 'max:5'],
    ])->and($form->attributeLabels())->toBe([
        'data.slogan.uk' => 'Slogan (Українська)',
        'data.slogan.en' => 'Slogan (English)',
    ]);
});

it('fills and returns the map, the default in the default language only while nothing is stored', function () {
    // a language the stored map lacks (added since) stays empty and falls back to the default language when read
    expect(sloganForm()->stateFor(['slogan' => ['uk' => 'А']]))->toBe(['slogan' => ['uk' => 'А', 'en' => '']])
        ->and(sloganForm()->stateFor(['slogan' => ['en' => 'B']]))->toBe(['slogan' => ['uk' => '', 'en' => 'B']])
        ->and(sloganForm()->stateFor(null))->toBe(['slogan' => ['uk' => 'Hi', 'en' => '']])
        ->and(sloganForm()->stateFor(['slogan' => 'plain']))->toBe(['slogan' => ['uk' => 'Hi', 'en' => '']]);

    $page = Livewire::test(TabbedFormPage::class);
    $page->instance()->form->fill(['slogan' => ['uk' => 'А']]);

    expect($page->instance()->data)->toBe(['slogan' => ['uk' => 'А', 'en' => '']])
        ->and($page->instance()->form->getState())->toBe(['slogan' => ['uk' => 'А', 'en' => null]]);
});

it('walks the map for media and editor images', function () {
    $form = Form::make([
        MediaFile::make('hero')->translatable(),
        RichEditor::make('intro')->translatable(),
    ]);

    $state = [
        'hero' => ['uk' => 3, 'en' => 4],
        'intro' => ['uk' => '<p><img src="/x" data-media-id="7"></p>', 'en' => '<p>no image</p>'],
    ];

    expect($form->mediaIds($state))->toBe([3, 4])
        ->and($form->editorImageIds($state))->toBe([7])
        ->and($form->richTextNames())->toBe(['intro']);
});

it('still refuses translatable() in a resource and a content type', function () {
    $field = TextInput::make('name')->translatable();

    expect($field->problemIn(FormPlace::Resource))->toBe('uses translatable(): only a theme setting or a page form may (a value per content language). Remove translatable().')
        ->and($field->problemIn(FormPlace::ContentType))->toBe('uses translatable(): only a theme setting or a page form may (a record is already one per language). Remove translatable().')
        ->and($field->problemIn(FormPlace::Page))->toBeNull()
        ->and($field->problemIn(FormPlace::ThemeSettings))->toBeNull();
});

it('refuses translatable() on a field holding rows in a page form and a theme setting', function () {
    $reason = static fn (string $kind): string => "uses translatable() on a field holding rows ({$kind}): its row actions work on the one value at data.<name>, not on a value per language. Remove translatable().";

    expect(Repeater::make('slides')->schema([TextInput::make('title')])->translatable()->problemIn(FormPlace::Page))->toBe($reason('Repeater'))
        ->and(Repeater::make('slides')->schema([TextInput::make('title')])->translatable()->problemIn(FormPlace::ThemeSettings))->toBe($reason('Repeater'))
        ->and(MenuItems::make('menu')->translatable()->problemIn(FormPlace::ThemeSettings))->toBe($reason('MenuItems'))
        ->and(Gallery::make('photos')->translatable()->problemIn(FormPlace::Page))->toBeNull();
});

it('names more than three languages by their address prefix, the full name on hover', function () {
    app(SiteSettings::class)->put(['content_locales' => [
        ['code' => 'uk', 'active' => true, 'prefix' => 'ua'],
        ['code' => 'en', 'active' => true],
        ['code' => 'pl', 'active' => true],
        ['code' => 'de', 'active' => true],
    ], 'content_default_locale' => 'uk']);

    $html = Livewire::test(TabbedFormPage::class)->html();

    expect($html)->toMatch('/data-test="field-slogan-tab-uk"\s*>\s*UA\s/')
        ->toMatch('/title="Polski"[^>]*>\s*PL\s/');
});
