<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\CarouselsBlockType;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    app(ContentTypes::class)->register(new CarouselsBlockType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

/**
 * A new record's form of the type with three rows titled A, B and C.
 */
function threeRowsForm(string $type): Testable
{
    return Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => $type])
        ->call('addRow', 'fields.slides')
        ->call('addRow', 'fields.slides')
        ->call('addRow', 'fields.slides')
        ->set('data.fields.slides.0.title', 'A')
        ->set('data.fields.slides.1.title', 'B')
        ->set('data.fields.slides.2.title', 'C');
}

/**
 * @return list<string>
 */
function rowTitles(Testable $form): array
{
    return array_map(fn (array $row): string => (string) $row['title'], $form->get('data.fields.slides'));
}

/**
 * A block type whose only field is the given list of slides.
 */
function slidesType(string $key, Field $slides): ContentType
{
    return new class($key, $slides) extends ContentType
    {
        public function __construct(private readonly string $typeKey, private readonly Field $slides) {}

        public function key(): string
        {
            return $this->typeKey;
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
            return $this->typeKey;
        }

        public function fields(): array
        {
            return [$this->slides];
        }
    };
}

it('moves a row to the place it was dropped, the rows between shifting, and ignores a place outside the list', function () {
    $this->actingAs($this->admin);

    $form = threeRowsForm('carousels')
        ->assertSeeHtml('data-test="repeater-fields.slides-handle-0"')
        ->assertSeeHtml("sortableRows({ action: 'moveRowTo', args: ['fields.slides'], byId: true })")
        ->call('moveRowTo', 'fields.slides', 2, 0);

    expect(rowTitles($form))->toBe(['C', 'A', 'B']);

    $form->call('moveRowTo', 'fields.slides', 0, 2);
    expect(rowTitles($form))->toBe(['A', 'B', 'C']);

    $form->call('moveRowTo', 'fields.slides', 0, 3)
        ->call('moveRowTo', 'fields.slides', -1, 1)
        ->call('moveRowTo', 'fields.slides', 1, 1)
        ->call('moveRowTo', 'nothing', 0, 1);
    expect(rowTitles($form))->toBe(['A', 'B', 'C']);

    // the buttons are one step of the same move
    $form->call('moveRow', 'fields.slides', 0, 1);
    expect(rowTitles($form))->toBe(['B', 'A', 'C']);
});

it('moves nothing and draws no handle in a read-only form', function () {
    $entry = saveEntry($this->admin, 'carousels', 'en', [
        'title' => 'Home slider', 'slug' => 'home-slider', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['slides' => [
            ['title' => 'A', 'image' => null, 'text' => ''],
            ['title' => 'B', 'image' => null, 'text' => ''],
        ]],
    ]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'carousels.view'])->create());

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'carousels', 'record' => $entry->id])
        ->assertDontSeeHtml('data-test="repeater-fields.slides-handle-0"')
        ->assertDontSeeHtml('sortableRows(')
        ->call('moveRowTo', 'fields.slides', 1, 0);

    expect(rowTitles($form))->toBe(['A', 'B']);
});

it('reorders nothing in a list that is not reorderable(), and draws neither the handle nor up and down', function () {
    expect(Repeater::make('slides')->isReorderable)->toBeTrue()
        ->and(Repeater::make('slides')->reorderable(false)->isReorderable)->toBeFalse();

    app(ContentTypes::class)->register(slidesType('fixed-slides', Repeater::make('slides')->schema([TextInput::make('title')])->reorderable(false)));
    $this->actingAs($this->admin);

    $form = threeRowsForm('fixed-slides')
        ->assertDontSeeHtml('data-test="repeater-fields.slides-handle-0"')
        ->assertDontSeeHtml('data-test="repeater-fields.slides-up-1"')
        ->assertDontSeeHtml('data-test="repeater-fields.slides-down-0"')
        ->assertDontSeeHtml('sortableRows(')
        ->assertSeeHtml('data-test="repeater-fields.slides-remove-0"')
        ->call('moveRowTo', 'fields.slides', 2, 0)
        ->call('moveRow', 'fields.slides', 0, 1);

    expect(rowTitles($form))->toBe(['A', 'B', 'C']);
});

it('reorders nothing in a relationship Repeater that is not reorderable(), and draws neither the handle nor up and down', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'fixed-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), Repeater::make('specs')->relationship()->schema([
                TextInput::make('name')->required(), TextInput::make('value'),
            ])->orderColumn('position')->reorderable(false)];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($resource);

    $machine = new Machine;
    $machine->forceFill(['name' => 'Press'])->save();
    $machine->specs()->forceCreate(['name' => 'Power', 'value' => '1500', 'position' => 0]);
    $machine->specs()->forceCreate(['name' => 'Weight', 'value' => '40', 'position' => 1]);

    $this->actingAs($this->admin);

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'fixed-machines', 'record' => $machine->id])
        ->assertDontSeeHtml('data-test="has-many-specs-handle-0"')
        ->assertDontSeeHtml('sortableRows(')
        ->assertSeeHtml('data-test="has-many-specs-remove-0"')
        ->call('moveChildRow', 'specs', 1, 0);

    expect(array_column($form->get('children.specs'), 'name'))->toBe(['Power', 'Weight'])
        ->and(Repeater::make('specs')->relationship())->toBeInstanceOf(HasManyRepeater::class)
        ->and(Repeater::make('specs')->relationship()->isReorderable)->toBeTrue();

    // the machines' own specs reorder: the handle drops through moveChildRow, as up and down
    Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->assertSeeHtml('data-test="has-many-specs-handle-0"')
        ->assertSeeHtml("sortableRows({ action: 'moveChildRow', args: ['specs'] })");
});

it('moves the row a drag names by its key, wherever it is now, and nothing for an unknown key', function () {
    $this->actingAs($this->admin);

    $form = threeRowsForm('carousels');
    $keyOfC = $form->get('data.fields.slides.2._key');

    $form->assertSeeHtml('data-id="'.$keyOfC.'"');

    // another action moved C before the drop arrived: the drop still moves C, not the row now at its old index
    $form->call('moveRow', 'fields.slides', 2, -1)
        ->call('moveRowTo', 'fields.slides', $keyOfC, 0);

    expect(rowTitles($form))->toBe(['C', 'A', 'B']);

    $form->call('moveRowTo', 'fields.slides', 'no-such-key', 2);

    expect(rowTitles($form))->toBe(['C', 'A', 'B']);
});

it('draws no handle, no up and down and no drag for a single row, and makes the list draggable once a second is added', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'carousels'])
        ->call('addRow', 'fields.slides')
        ->assertDontSeeHtml('data-test="repeater-fields.slides-handle-0"')
        ->assertDontSeeHtml('data-test="repeater-fields.slides-up-0"')
        ->assertDontSeeHtml('sortableRows(')
        ->assertSeeHtml('fields.slides-rows-still');

    $form->call('addRow', 'fields.slides')
        ->assertSeeHtml('data-test="repeater-fields.slides-handle-0"')
        ->assertSeeHtml('sortableRows(')
        ->assertSeeHtml('fields.slides-rows-sortable');
});
