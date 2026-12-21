<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Content\CarouselsBlockType;

beforeEach(function () {
    app(ContentTypes::class)->register(new CarouselsBlockType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

/**
 * Stores a carousel with the given slides through the save action, as the admin form sends them.
 *
 * @param  array<int, mixed>  $slides
 */
function storeCarousel(User $actor, array $slides, string $locale = 'en'): Entry
{
    return saveEntry($actor, 'carousels', $locale, [
        'title' => 'Home slider', 'slug' => 'home-slider', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['slides' => $slides],
    ]);
}

/**
 * Validation errors of storing the slides, by key.
 *
 * @param  array<int, mixed>  $slides
 * @return array<string, list<string>>
 */
function carouselErrors(User $actor, array $slides): array
{
    try {
        storeCarousel($actor, $slides);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('stores the rows as a list of each sub-field\'s stored value, without the form\'s row keys', function () {
    $image = Media::factory()->image()->create();

    $entry = storeCarousel($this->admin, [
        ['_key' => 'a1', 'image' => (string) $image->id, 'title' => '  Roofs  ', 'text' => ''],
        ['_key' => 'c3', 'image' => null, 'title' => 'Windows', 'text' => 'Wooden ones'],
    ]);

    expect(keysSorted($entry->fresh()->fields['slides']))->toBe(keysSorted([
        ['image' => $image->id, 'title' => 'Roofs', 'text' => null],
        ['image' => null, 'title' => 'Windows', 'text' => 'Wooden ones'],
    ]));

    $form = app(ContentTypes::class)->get('carousels')->field('slides')->toForm($entry->fresh()->fields['slides']);

    expect($form)->toHaveCount(2)
        ->and($form[0])->toMatchArray(['image' => $image->id, 'title' => 'Roofs', 'text' => ''])
        ->and($form[0]['_key'])->toBeString()->not->toBe($form[1]['_key'])
        ->and(storeCarousel($this->admin, [], 'uk')->fields['slides'])->toBe([]);
});

it('validates every row with its sub-fields\' rules, and the number of rows', function () {
    $document = Media::factory()->document()->create();

    $errors = carouselErrors($this->admin, [
        ['title' => 'First', 'image' => null, 'text' => ''],
        ['title' => '', 'image' => $document->id, 'text' => ''],
    ]);

    expect(array_keys($errors))->toEqualCanonicalizing(['data.fields.slides.1.title', 'data.fields.slides.1.image']);

    $tooMany = array_fill(0, 4, ['title' => 'Slide', 'image' => null, 'text' => '']);
    expect(array_keys(carouselErrors($this->admin, $tooMany)))->toBe(['data.fields.slides'])
        ->and(array_keys(carouselErrors($this->admin, [1 => ['title' => 'Gap']])))->toBe(['data.fields.slides'])
        ->and(array_keys(carouselErrors($this->admin, ['not a row'])))->toContain('data.fields.slides.0');
});

it('records the images of the rows as usages, and a deleted file is emptied in every row', function () {
    [$a, $b] = Media::factory()->image()->count(2)->create()->all();

    $entry = storeCarousel($this->admin, [
        ['title' => 'One', 'image' => $a->id, 'text' => ''],
        ['title' => 'Two', 'image' => $b->id, 'text' => ''],
        ['title' => 'Three', 'image' => $a->id, 'text' => ''],
    ]);

    expect(MediaUsage::query()->where('usable_id', $entry->id)->orderBy('media_id')->pluck('field', 'media_id')->all())
        ->toBe([$a->id => 'fields.slides', $b->id => 'fields.slides']);

    MediaUsage::forgetAll([$a]);

    expect(keysSorted($entry->fresh()->fields['slides']))->toBe(keysSorted([
        ['image' => null, 'title' => 'One', 'text' => null],
        ['image' => $b->id, 'title' => 'Two', 'text' => null],
        ['image' => null, 'title' => 'Three', 'text' => null],
    ]));
});

it('copies the rows into a new translation as its own data', function () {
    $entry = storeCarousel($this->admin, [['title' => 'One', 'image' => null, 'text' => 'First']]);

    $copy = $entry->copyFor('uk')['fields']['slides'];

    expect($copy)->toHaveCount(1)->and($copy[0])->toMatchArray(['title' => 'One', 'text' => 'First', 'image' => null]);
});

/**
 * A flat type declaring the given fields.
 *
 * @param  list<Field>  $fields
 */
function typeWithFields(array $fields): ContentType
{
    return new class($fields) extends ContentType
    {
        /**
         * @param  list<Field>  $declared
         */
        public function __construct(private readonly array $declared) {}

        public function key(): string
        {
            return 'sliders';
        }

        public function modelLabel(): string
        {
            return 'Slider';
        }

        public function navigationIcon(): string
        {
            return 'photo';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'sliders';
        }

        public function fields(): array
        {
            return $this->declared;
        }
    };
}

it('refuses a shared repeater at registration, and sub-fields that cannot be in a row (rich text can)', function () {
    expect(fn () => app(ContentTypes::class)->register(typeWithFields([Repeater::make('slides')->schema([TextInput::make('title')])->shared()])))
        ->toThrow(InvalidArgumentException::class, 'The field [slides] of the content type [sliders] is shared');

    expect(fn () => Repeater::make('slides')->schema([TextInput::make('title')->shared()]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Repeater::make('slides')->schema([Repeater::make('inner')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Repeater::make('slides')->schema([TextInput::make('_key')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Repeater::make('slides')->schema([TextInput::make('title'), Gallery::make('title')]))->toThrow(InvalidArgumentException::class)
        ->and(Repeater::make('slides')->schema([RichEditor::make('body')])->holdsRichText())->toBeTrue();
});

it('adds, moves and removes rows in the form, and saves them in their order', function () {
    $this->actingAs($this->admin);
    $image = Media::factory()->image()->create();

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'carousels'])
        ->assertSeeHtml('data-test="repeater-fields.slides"')
        ->set('data.title', 'Home slider')
        ->set('address.slug', 'home-slider')
        ->rowAction('add', 'fields.slides')
        ->rowAction('add', 'fields.slides')
        ->rowAction('add', 'fields.slides')
        ->rowAction('add', 'fields.slides');

    expect($form->get('data.fields.slides'))->toHaveCount(3);

    $form->set('data.fields.slides.0.title', 'First')
        ->set('data.fields.slides.1.title', 'Second')
        ->set('data.fields.slides.1.image', $image->id)
        ->set('data.fields.slides.2.title', 'Third')
        ->assertSeeHtml('data-test="repeater-fields.slides-row-2"')
        ->rowAction('reorder', 'fields.slides', 1, ['position' => 0])
        ->rowAction('reorder', 'fields.slides', 0, ['position' => -1])
        ->rowAction('reorder', 'fields.slides', 2, ['position' => 3])
        ->rowAction('delete', 'fields.slides', 2)
        ->assertDontSeeHtml('data-test="repeater-fields.slides-row-2"')
        ->call('save')
        ->assertHasNoErrors();

    // an item the list does not hold, a field that is no list: refused
    $form->rowAction('delete', 'fields.slides', 7)->assertNotFound();
    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'carousels'])->rowAction('add', 'fields.title')->assertNotFound();

    expect(keysSorted(Entry::query()->where('type', 'carousels')->firstOrFail()->fields['slides']))->toBe(keysSorted([
        ['image' => $image->id, 'title' => 'Second', 'text' => null],
        ['image' => null, 'title' => 'First', 'text' => null],
    ]));
});

it('shows a row\'s errors under its sub-fields and leaves the rows alone in a read-only form', function () {
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'carousels'])
        ->set('data.title', 'Home slider')
        ->set('address.slug', 'home-slider')
        ->rowAction('add', 'fields.slides')
        ->call('save')
        ->assertHasErrors('data.fields.slides.0.title');

    $entry = storeCarousel($this->admin, [['title' => 'One', 'image' => null, 'text' => '']]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'carousels.view'])->create());

    $view = Livewire::test('hata::admin.resources.edit', ['resource' => 'carousels', 'record' => $entry->id])
        ->assertDontSeeHtml('data-test="repeater-fields.slides-add"');

    expect($view->get('data.fields.slides'))->toHaveCount(1);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'carousels', 'record' => $entry->id])->rowAction('add', 'fields.slides')->assertNotFound();
    $view->rowAction('delete', 'fields.slides', 0)->assertNotFound();
});
