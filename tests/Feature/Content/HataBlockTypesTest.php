<?php

use App\Models\User;
use Hata\Content\BlockType;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Field;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\Role;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    app(ContentTypes::class)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
    $this->actingAs($this->admin);
});

/**
 * The create form of a block type, in English or as a Ukrainian translation of a record (a copy).
 */
function blockForm(string $type, ?Entry $from = null): Testable
{
    $query = $from === null ? ['locale' => 'en'] : ['locale' => 'uk', 'from' => (string) $from->id, 'copy' => '1'];

    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => $type]);
}

/**
 * The only record of a type in a language.
 */
function blockRecord(string $type, string $locale = 'en'): Entry
{
    return Entry::query()->where('type', $type)->where('locale', $locale)->sole();
}

it('ships the four block types in the default list, after the content types, without a clash', function () {
    $defaults = require dirname(__DIR__, 3).'/config/hata.php';
    $permissions = require dirname(__DIR__, 3).'/config/internal/permissions.php';

    config(['hata.content.types' => $defaults['content']['types'], 'hata.permissions.roles' => $permissions['roles']]);
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);
    $types = app(ContentTypes::class);
    seedRolesAndPermissions();

    $routable = array_map(fn ($type) => $type->key(), $types->routable());
    $blocks = array_map(fn ($type) => $type->key(), $types->blocks());

    expect(array_keys($types->all()))->toBe(['pages', 'posts', 'categories', 'tags', 'text', 'contacts', 'slider', 'menu'])
        ->and($blocks)->toBe(['text', 'contacts', 'slider', 'menu'])
        ->and(array_intersect($blocks, $routable))->toBe([])
        ->and(array_map(fn ($type) => $type instanceof BlockType, array_values(array_intersect_key($types->all(), array_flip($blocks)))))->each->toBeTrue();

    $registry = app(PermissionRegistry::class);
    $editor = Role::findByName(SystemRole::Editor->value);

    foreach ($blocks as $key) {
        expect($registry->groups()[$key])->toBe(["{$key}.view", "{$key}.create", "{$key}.edit", "{$key}.delete"])
            ->and($editor->hasAllPermissions($registry->groups()[$key]))->toBeTrue();

        foreach (['en', 'uk'] as $locale) {
            expect(Lang::hasForLocale($registry->groupLabelKey($key), $locale))->toBeTrue()
                ->and(Lang::hasForLocale("hata::content.types.{$key}.plural", $locale))->toBeTrue();
        }
    }

    expect(__('hata::content.types.menu.label', [], 'uk'))->toBe('Меню')
        ->and(__('hata::content.types.contacts.label', [], 'uk'))->toBe('Контакти');
});

it('keeps the body for the text block only, and drops the parts a block does not use', function () {
    $types = app(ContentTypes::class);

    expect($types->get('text')->supports('body'))->toBeTrue();

    foreach (['text', 'contacts', 'slider', 'menu'] as $key) {
        $type = $types->get($key);

        expect($type->supports('publication'))->toBeTrue()
            ->and($type->supports('image'))->toBeFalse()
            ->and($type->supports('excerpt'))->toBeFalse()
            ->and($type->supports('author'))->toBeFalse()
            ->and($type->supports('seo'))->toBeFalse();

        if ($key !== 'text') {
            expect($type->supports('body'))->toBeFalse();
        }
    }
});

it('saves a text block\'s body through its form, and a translation starts from a copy of it', function () {
    blockForm('text')
        ->set('data.title', 'Footer note')
        ->set('address.slug', 'footer-note')
        ->set('data.body', '<p>Made with care</p>')
        ->call('save')
        ->assertHasNoErrors();

    $text = blockRecord('text');

    expect($text->body)->toBe('<p>Made with care</p>');

    blockForm('text', $text)
        ->assertSet('data.body', '<p>Made with care</p>')
        ->set('data.body', '<p>Зроблено з турботою</p>')
        ->call('save')
        ->assertHasNoErrors();

    expect(blockRecord('text', 'uk')->body)->toBe('<p>Зроблено з турботою</p>')
        ->and($text->fresh()->body)->toBe('<p>Made with care</p>');
});

it('saves the contacts through the form, sharing the phones, the e-mail and the map across translations', function () {
    blockForm('contacts')
        ->assertSeeHtml('type="email"')
        ->assertSee(__('hata::blocks.fields.phones_help'))
        ->set('data.title', 'Office')
        ->set('address.slug', 'office')
        ->set('data.shared.phones', "+380 44 000 00 00\n+380 67 000 00 00")
        ->set('data.shared.email', 'hello@example.com')
        ->set('data.fields.address', 'Kyiv, 1 Main Street')
        ->set('data.fields.hours', 'Mon–Fri 9–18')
        ->set('data.shared.map_url', 'https://maps.example.com/?q=kyiv')
        ->call('save')
        ->assertHasNoErrors();

    $office = blockRecord('contacts');

    expect($office->fieldValue('phones'))->toBe("+380 44 000 00 00\n+380 67 000 00 00")
        ->and($office->fieldValue('email'))->toBe('hello@example.com')
        ->and($office->fieldValue('map_url'))->toBe('https://maps.example.com/?q=kyiv')
        ->and($office->fields)->toMatchArray(['address' => 'Kyiv, 1 Main Street', 'hours' => 'Mon–Fri 9–18'])
        ->and($office->fields)->not->toHaveKeys(['phones', 'email', 'map_url']);

    blockForm('contacts', $office)
        ->assertSet('data.fields.address', 'Kyiv, 1 Main Street')
        ->set('data.fields.address', 'Київ, вул. Головна, 1')
        ->set('data.fields.hours', 'Пн–Пт 9–18')
        ->call('save')
        ->assertHasNoErrors();

    $translation = blockRecord('contacts', 'uk');

    expect($translation->entry_group_id)->toBe($office->entry_group_id)
        ->and($translation->fieldValue('phones'))->toBe($office->fieldValue('phones'))
        ->and($translation->fieldValue('map_url'))->toBe('https://maps.example.com/?q=kyiv')
        ->and($translation->fieldValue('address'))->toBe('Київ, вул. Головна, 1')
        ->and($office->fresh()->fieldValue('address'))->toBe('Kyiv, 1 Main Street');
});

it('refuses an e-mail that is not one and a map address that is not http or https', function (string $mapUrl) {
    blockForm('contacts')
        ->set('data.title', 'Office')
        ->set('address.slug', 'office')
        ->set('data.shared.email', 'not an e-mail')
        ->set('data.shared.map_url', $mapUrl)
        ->call('save')
        ->assertHasErrors(['data.shared.email', 'data.shared.map_url']);

    expect(Entry::query()->where('type', 'contacts')->exists())->toBeFalse();
})->with(['javascript:alert(1)', ' JavaScript:alert(1)', 'mailto:a@example.com', '/contacts', '//evil.example.com', 'data:text/html,x']);

it('saves a slider\'s slides through the form, and a translation gets its own copy of them', function () {
    $image = Media::factory()->image()->create();
    $document = Media::factory()->document()->create();

    blockForm('slider')
        ->set('data.title', 'Home slider')
        ->set('address.slug', 'home-slider')
        ->call('addRepeaterRow', 'fields.slides')
        ->set('data.fields.slides.0.image', $document->id)
        ->call('save')
        ->assertHasErrors('data.fields.slides.0.image');

    blockForm('slider')
        ->set('data.title', 'Home slider')
        ->set('address.slug', 'home-slider')
        ->call('addRepeaterRow', 'fields.slides')
        ->set('data.fields.slides.0.image', $image->id)
        ->set('data.fields.slides.0.title', 'Roofs')
        ->set('data.fields.slides.0.text', 'Built to last')
        ->set('data.fields.slides.0.link.kind', 'url')
        ->set('data.fields.slides.0.link.url', 'https://example.com/roofs')
        ->call('save')
        ->assertHasNoErrors();

    $slider = blockRecord('slider');

    expect(keysSorted($slider->fields['slides']))->toBe(keysSorted([
        ['image' => $image->id, 'title' => 'Roofs', 'text' => 'Built to last', 'link' => ['kind' => 'url', 'url' => 'https://example.com/roofs']],
    ]));

    blockForm('slider', $slider)
        ->assertSet('data.fields.slides.0.title', 'Roofs')
        ->set('data.fields.slides.0.title', 'Дахи')
        ->call('save')
        ->assertHasNoErrors();

    expect(blockRecord('slider', 'uk')->fields['slides'][0]['title'])->toBe('Дахи')
        ->and($slider->fresh()->fields['slides'][0]['title'])->toBe('Roofs');
});

it('opens a slider\'s form in as many queries with five slide images as with one', function () {
    /**
     * Queries of opening the edit form of a slider with this many slides, each with its own image.
     */
    $openWith = function (int $count): int {
        $images = Media::factory()->image()->count($count)->create();
        $slider = Entry::factory()->published()->create(['type' => 'slider', 'title' => "Slider {$count}", 'slug' => "slider-{$count}", 'path' => "slider-{$count}", 'fields' => [
            'slides' => $images->map(fn (Media $image): array => ['image' => $image->id, 'title' => 'T', 'text' => null, 'link' => null])->all(),
        ]]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'slider', 'record' => $slider->id])->html();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        expect(substr_count($html, 'data-test="media-picker-chosen"'))->toBe($count);

        return count($queries);
    };

    // the first form opened in the test pays the process's one-off reads (permissions, settings)
    $openWith(2);
    $one = $openWith(1);
    $five = $openWith(5);

    // the group, the placement, the translations and one read of every slide's file
    expect($five)->toBe($one)->and($one)->toBe(4);
});

it('limits a slider to twenty slides', function () {
    $form = blockForm('slider')->set('data.title', 'Home slider')->set('address.slug', 'home-slider');

    foreach (range(1, 21) as $ignored) {
        $form->call('addRepeaterRow', 'fields.slides');
    }

    expect($form->get('data.fields.slides'))->toHaveCount(20);
});

it('saves a menu\'s items through the form, and a translation gets its own copy of them', function () {
    blockForm('menu')
        ->set('data.title', 'Main menu')
        ->set('address.slug', 'main')
        ->call('addMenuItem', 'items')
        ->set('data.fields.items.0.label', 'Home')
        ->set('data.fields.items.0.link.kind', 'home')
        ->call('save')
        ->assertHasNoErrors();

    $menu = blockRecord('menu');

    expect($menu->fields['items'])->toHaveCount(1)
        ->and($menu->fields['items'][0]['label'])->toBe('Home')
        ->and($menu->fields['items'][0]['link'])->toBe(['kind' => 'home']);

    blockForm('menu', $menu)
        ->assertSet('data.fields.items.0.label', 'Home')
        ->set('data.fields.items.0.label', 'Головна')
        ->call('save')
        ->assertHasNoErrors();

    expect(blockRecord('menu', 'uk')->fields['items'][0]['label'])->toBe('Головна')
        ->and($menu->fresh()->fields['items'][0]['label'])->toBe('Home');
});

it('draws a site\'s own field that uses the text view, which has no format of its own', function () {
    $field = new class('code') extends Field
    {
        public function view(): string
        {
            return 'text';
        }
    };

    $html = view('hata::partials.admin.content.fields.text', ['field' => $field, 'model' => 'data.fields.code', 'readOnly' => false])->render();

    expect($html)->toContain('type="text"')->toContain('wire:model="data.fields.code"');
});
