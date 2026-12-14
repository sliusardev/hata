<?php

use App\Models\User;
use Dom\HTMLDocument;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\FormPlace;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Office;

/**
 * The select field's view for a `Select` of `$count` options (or the given field), as a form draws it.
 */
function searchableSelectHtml(?Select $field = null, int $count = 8): string
{
    $field ??= Select::make('size')->options(array_combine(
        array_map(fn (int $i): string => "o{$i}", range(1, $count)),
        array_map(fn (int $i): string => "Option {$i}", range(1, $count)),
    ));

    return view('hata::partials.admin.content.fields.select', [
        'field' => $field,
        'model' => 'data.size',
        'readOnly' => false,
        'errors' => new ViewErrorBag,
    ])->render();
}

/**
 * A content type (`search-notes`) with the given fields.
 *
 * @param  list<Field>  $fields
 */
function searchableNotesType(array $fields): ContentType
{
    $type = new class extends ContentType
    {
        /** @var list<Field> */
        public array $declared = [];

        public function key(): string
        {
            return 'search-notes';
        }

        public function modelLabel(): string
        {
            return 'Note';
        }

        public function navigationIcon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'search-notes';
        }

        public function fields(): array
        {
            return $this->declared;
        }
    };
    $type->declared = $fields;

    return $type;
}

it('enhances a select with more than seven options', function () {
    $html = searchableSelectHtml(count: 8);

    expect($html)->toContain('data-searchable="auto"')
        ->and($html)->toContain('x-data="searchableSelect(');
});

it('leaves a select of seven options native', function () {
    $html = searchableSelectHtml(count: 7);

    // The wrapper is drawn either way; the count is decided in the browser, against the threshold it is given.
    expect($html)->toContain('data-searchable="auto"')
        ->and($html)->toContain('searchable: null, threshold: 7,')
        ->and($html)->not->toContain('data-searchable="on"')
        ->and(Select::SEARCH_THRESHOLD)->toBe(7);
});

it('forces the search on and off', function () {
    $on = searchableSelectHtml(Select::make('size')->options(['s' => 'Small', 'l' => 'Large'])->searchable());
    $twenty = array_combine(array_map(fn (int $i): string => "o{$i}", range(1, 20)), array_map(fn (int $i): string => "Option {$i}", range(1, 20)));
    $off = searchableSelectHtml(Select::make('size')->options($twenty)->searchable(false));

    expect($on)->toContain('data-searchable="on"')
        ->and($on)->toContain('searchable: true,')
        ->and($off)->toContain('data-searchable="off"')
        ->and($off)->not->toContain('searchableSelect(');
});

it('keeps a select\'s value in the search index only with searchableInList', function () {
    $types = app(ContentTypes::class);
    $types->register(searchableNotesType([
        Select::make('size')->options(['s' => 'Small'])->searchable(),
        Select::make('color')->options(['r' => 'Red'])->searchableInList(),
    ]));

    $names = array_map(fn (Field $field): string => $field->name, $types->find('search-notes')->searchableFields());

    expect($names)->toBe(['color']);

    $resource = new class extends Resource
    {
        public static string $model = Office::class;

        public function key(): string
        {
            return 'search-in-list-offices';
        }

        public function form(): array
        {
            return [TextInput::make('name'), Select::make('city')->options(['k' => 'Kyiv'])->searchableInList()];
        }

        public function table(): array
        {
            return [];
        }
    };

    // Office has no Searchable trait.
    expect(fn () => app(Resources::class)->register($resource))->toThrow(ResourceRegistrationException::class, 'Searchable');
});

it('names searchableInList when a select may not be searched', function () {
    expect(Select::make('size')->searchableInList()->problemIn(FormPlace::Page))
        ->toBe("uses searchableInList(): only a resource's or a content type's field is searched (a page form has no search index). Remove searchableInList().")
        ->and(Select::make('size')->searchable()->problemIn(FormPlace::Page))->toBeNull()
        ->and(Select::make('size')->searchable()->problemIn(FormPlace::ThemeSettings))->toBeNull();
});

it('carries searchable onto a relationship select', function () {
    $field = Select::make('maker_id')->searchable(false)->relationship('maker');

    expect($field)->toBeInstanceOf(BelongsToSelect::class)
        ->and($field->searchableOptions)->toBeFalse()
        ->and($field->isSearchable)->toBeFalse()
        ->and(Select::make('maker_id')->relationship('maker')->searchableOptions)->toBeNull();
});

it('keeps wire:model on the native select', function () {
    $html = searchableSelectHtml();

    expect($html)->toMatch('~<select[^>]*wire:model="data\.size"~');
});

/**
 * The `data-searchable` mode of the wrapper around the select marked `data-test="<test>"`, or null when that select
 * is not the one select of a searchable wrapper.
 */
function searchableModeAround(string $html, string $test): ?string
{
    $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
    $select = $document->querySelector('select[data-test="'.$test.'"]');
    $wrapper = $select?->closest('[data-searchable]');

    if ($wrapper === null || $wrapper->querySelectorAll('select')->length !== 1) {
        return null;
    }

    return $wrapper->getAttribute('data-searchable');
}

it('wraps the long selects of the admin', function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());

    $entry = Livewire::test('hata::admin.resources.create', ['resource' => 'pages'])->html();
    $list = Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])->html();

    expect(searchableModeAround($entry, 'belongs-to-select'))->toBe('auto')
        ->and(searchableModeAround($list, 'list-filter-maker'))->toBe('auto')
        ->and(searchableModeAround($list, 'list-filter-featured'))->toBe('auto');
});
