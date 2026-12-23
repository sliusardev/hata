<?php

use App\Models\User;
use Hata\Content\BlockType;
use Hata\Content\ContentType;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Themes\ThemeRepository;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    FieldPlacesPage::$fields = [];
});

/**
 * A resource of machines (`place-machines`) whose form holds the given fields.
 *
 * @param  list<mixed>  $form
 */
function placesResource(array $form): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'place-machines';
        }

        public function form(): array
        {
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource->declared = $form;

    return $resource;
}

/**
 * A content type (`place-notes`) with the given fields.
 *
 * @param  list<Field>  $fields
 */
function placesType(array $fields): ContentType
{
    $type = new class extends ContentType
    {
        /** @var list<Field> */
        public array $declared = [];

        public function key(): string
        {
            return 'place-notes';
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
            return 'notes';
        }

        public function fields(): array
        {
            return $this->declared;
        }
    };
    $type->declared = $fields;

    return $type;
}

/**
 * A page whose form holds the fields in `$fields`.
 */
class FieldPlacesPage extends Page
{
    /** @var list<mixed> */
    public static array $fields = [];

    public function key(): string
    {
        return 'company';
    }

    public function form(): array
    {
        return self::$fields;
    }

    public function save(): void {}
}

it('refuses shared on a resource field whose model has no translations', function () {
    expect(fn () => app(Resources::class)->register(placesResource([TextInput::make('name')->shared()])))
        ->toThrow(ResourceRegistrationException::class, 'The field [name] of the resource [place-machines] is shared(), but its model ['.Machine::class.'] has no translations: add the Translatable trait and $table->translatable(), or remove shared().');
});

it('refuses translatable on a resource field', function () {
    expect(fn () => app(Resources::class)->register(placesResource([TextInput::make('name')->translatable()])))
        ->toThrow(ResourceRegistrationException::class, 'The field [name] of the resource [place-machines] uses translatable(): only a theme setting or a page form may (a value per content language). Remove translatable().');
});

it('accepts aside on a content type field', function () {
    expect(app(ContentTypes::class)->register(placesType([TextInput::make('code')->aside()]))->get('place-notes')->ownsLayout())->toBeTrue();
});

it('refuses unique on a content type field', function () {
    expect(fn () => app(ContentTypes::class)->register(placesType([TextInput::make('code')->unique()])))
        ->toThrow(InvalidArgumentException::class, "The field [code] of the content type [place-notes] uses unique(): only a resource's field may (it checks the resource's table). Remove unique().");
});

it('refuses disabled on a content type field', function () {
    expect(fn () => app(ContentTypes::class)->register(placesType([TextInput::make('code')->disabled()])))
        ->toThrow(InvalidArgumentException::class, "The field [code] of the content type [place-notes] uses disabled(): only a resource's or a page's field may (a content type has no rule yet for keeping a disabled field's stored value). Remove disabled().");
});

it('refuses translatable on a content type field', function () {
    expect(fn () => app(ContentTypes::class)->register(placesType([TextInput::make('code')->translatable()])))
        ->toThrow(InvalidArgumentException::class, 'The field [code] of the content type [place-notes] uses translatable(): only a theme setting or a page form may (a record is already one per language). Remove translatable().');
});

it('takes unique in the rows of a relationship only', function () {
    $sub = TextInput::make('title')->unique();

    expect(fn () => Repeater::make('slides')->schema([$sub]))
        ->toThrow(InvalidArgumentException::class, 'uses unique() (only a resource\'s own field and the rows of a relationship() check their table). Remove unique()')
        ->and(Repeater::make('specs')->relationship()->schema([$sub])->problemWithSubFields())->toBeNull()
        ->and($sub->isUnique)->toBeTrue();
});

it('refuses aside, disabled and the search index on a repeater\'s sub-field', function (Field $sub, string $problem) {
    expect(fn () => Repeater::make('slides')->schema([$sub]))
        ->toThrow(InvalidArgumentException::class, "The sub-field [title] of the repeater [slides] {$problem}.")
        ->and(Repeater::make('specs')->relationship()->schema([$sub])->problemWithSubFields())
        ->toBe("The sub-field [title] {$problem}");
})->with([
    'aside' => [fn () => TextInput::make('title')->aside(), 'uses aside() (a row has no side column). Remove aside()'],
    'disabled' => [fn () => TextInput::make('title')->disabled(), 'uses disabled() (a row\'s fields are always editable). Remove disabled()'],
    'searchable' => [fn () => TextInput::make('title')->searchable(), 'uses searchable() (a row\'s fields are not searched). Remove searchable()'],
    'a select\'s searchableInList' => [fn () => Select::make('title')->options(['a' => 'A'])->searchableInList(), 'uses searchableInList() (a row\'s fields are not searched). Remove searchableInList()'],
]);

it('accepts a select\'s dropdown search in a repeater\'s row', function () {
    $sub = Select::make('size')->options(['s' => 'Small'])->searchable();

    expect(Repeater::make('slides')->schema([$sub])->subFields)->toBe([$sub])
        ->and(Repeater::make('specs')->relationship()->schema([$sub])->problemWithSubFields())->toBeNull();
});

it('marks a theme broken for aside, unique, shared, searchable or disabled', function (string $field, string $reason) {
    useThemesFolder(['places' => "<?php return ['settings' => [{$field}]];"]);

    $theme = app(ThemeRepository::class)->find('places');

    expect($theme->isBroken())->toBeTrue()
        ->and($theme->broken)->toBe("settings: the field \"phone\" {$reason}")
        ->and($theme->settings)->toBe([]);
})->with([
    'aside' => ['Hata\Forms\Components\TextInput::make("phone")->aside()', "uses aside(): only a resource's, a content type's or a page's form has a side column. Remove aside()."],
    'unique' => ['Hata\Forms\Components\TextInput::make("phone")->unique()', "uses unique(): only a resource's field may (it checks the resource's table). Remove unique()."],
    'shared' => ['Hata\Forms\Components\TextInput::make("phone")->shared()', "uses shared(): only a content type's or a translatable resource's field may (one value for every language). Remove shared()."],
    'searchable' => ['Hata\Forms\Components\TextInput::make("phone")->searchable()', "uses searchable(): only a resource's or a content type's field is searched (a theme setting has no search index). Remove searchable()."],
    'disabled' => ['Hata\Forms\Components\TextInput::make("phone")->disabled()', "uses disabled(): only a resource's or a page's field may (a theme setting has no rule yet for keeping a disabled field's stored value). Remove disabled()."],
]);

it('refuses shared, unique, searchable, a relationship field, a link field or translatable rows in a page form', function (Closure $field, string $reason) {
    expect(fn () => Form::make([$field()], FormPlace::Page, 'the page [company]'))
        ->toThrow(InvalidArgumentException::class, $reason);
})->with([
    'shared' => [fn () => TextInput::make('name')->shared(), "The field [name] of the page [company] uses shared(): only a content type's or a translatable resource's field may (one value for every language). Remove shared()."],
    'unique' => [fn () => TextInput::make('name')->unique(), "The field [name] of the page [company] uses unique(): only a resource's field may (it checks the resource's table). Remove unique()."],
    'searchable' => [fn () => TextInput::make('name')->searchable(), "The field [name] of the page [company] uses searchable(): only a resource's or a content type's field is searched (a page form has no search index). Remove searchable()."],
    'a relationship Select' => [fn () => Select::make('maker_id')->relationship('maker', 'name'), "The field [maker_id] of the page [company] is a relationship field (BelongsToSelect): Select::relationship(), Repeater::relationship() and CheckboxList::relationship() read a resource's model, so only a resource's form may hold one. Use a Select with options()."],
    'a relationship Repeater' => [fn () => Repeater::make('specs')->relationship()->schema([TextInput::make('name')]), 'The field [specs] of the page [company] is a relationship field (HasManyRepeater)'],
    'a link' => [fn () => Link::make('cta'), "The field [cta] of the page [company] links to content records (Link, MenuItems), which only a content type's form supports. Remove the field."],
    'a repeater with a link' => [fn () => Repeater::make('slides')->schema([Link::make('cta')]), 'The field [slides] of the page [company] links to content records'],
    'a translatable repeater' => [fn () => Repeater::make('slides')->schema([TextInput::make('title')])->translatable(), 'The field [slides] of the page [company] uses translatable() on a field holding rows (Repeater): its row actions work on the one value at data.<name>, not on a value per language. Remove translatable().'],
]);

it('refuses a page form\'s field when the page builds its form, naming the page', function () {
    seedRolesAndPermissions();
    FieldPlacesPage::$fields = [TextInput::make('name')->unique()];
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    expect(fn () => Livewire::test(FieldPlacesPage::class))
        ->toThrow('The field [name] of the page [company] uses unique()');
});

it('accepts every method where it applies', function () {
    useThemesFolder(['places' => '<?php return ["settings" => [Hata\Forms\Components\TextInput::make("phone")->translatable()->default("+380")->placeholder("Phone")->helperText("Shown in the header")]];']);

    app(Resources::class)->register(placesResource([
        TextInput::make('name')->unique()->aside()->disabled(fn ($record): bool => $record !== null)->default('x')->placeholder('Name')->helperText('Hint'),
    ]));
    app(ContentTypes::class)->register(placesType([
        TextInput::make('code')->shared()->searchable()->default('c')->placeholder('Code')->helperText('Hint'),
        Repeater::make('rows')->schema([TextInput::make('title')->default('t')->placeholder('Title'), Link::make('cta')]),
    ]));
    $page = Form::make([TextInput::make('name')->aside()->disabled()->default('n')->placeholder('Name'), Toggle::make('on')->default(true)], FormPlace::Page, 'the page [company]');

    expect(app(ThemeRepository::class)->find('places')->isBroken())->toBeFalse()
        ->and(app(Resources::class)->find('place-machines'))->not->toBeNull()
        ->and(app(ContentTypes::class)->find('place-notes'))->not->toBeNull()
        ->and($page->fields())->toHaveCount(2);
});

it('refuses disableOptionWhen() on a content type field and a theme setting, where values are stored as they are', function () {
    $list = fn () => CheckboxList::make('colors')->options(['red' => 'Red', 'blue' => 'Blue'])->disableOptionWhen(fn (string $value): bool => $value === 'red');

    expect(fn () => app(ContentTypes::class)->register(placesType([$list()])))
        ->toThrow(InvalidArgumentException::class, "The field [colors] of the content type [place-notes] uses disableOptionWhen(): only a resource's or a page's field may (a content type has no rule yet for keeping a disabled option's stored state). Remove disableOptionWhen().")
        ->and($list()->problemIn(FormPlace::ThemeSettings))->toBe("uses disableOptionWhen(): only a resource's or a page's field may (a theme setting has no rule yet for keeping a disabled option's stored state). Remove disableOptionWhen().")
        ->and($list()->problemIn(FormPlace::Resource))->toBeNull()
        ->and($list()->problemIn(FormPlace::Page))->toBeNull();
});

/**
 * A builder `content` of one kind, `hero` (a title and what `$hero` adds), whose list `rows` holds what `$rows` gives.
 *
 * @param  list<Field>  $hero
 * @param  list<Field>  $rows
 */
function placesBuilder(array $hero = [], array $rows = []): Builder
{
    return Builder::make('content')->blocks([
        Block::make('hero')->schema([TextInput::make('title'), ...$hero, ...($rows === [] ? [] : [Repeater::make('rows')->schema($rows)])]),
    ]);
}

it('accepts a builder in a content type, a block type, a resource and a page form', function () {
    $blockType = new class extends BlockType
    {
        public function key(): string
        {
            return 'place-bands';
        }

        public function navigationIcon(): string
        {
            return 'photo';
        }

        public function fields(): array
        {
            return [placesBuilder([Link::make('cta')])];
        }
    };

    app(ContentTypes::class)->register(placesType([placesBuilder([Link::make('cta')], [Link::make('more')])]));
    app(ContentTypes::class)->register($blockType);
    app(Resources::class)->register(placesResource([placesBuilder()]));

    expect(app(ContentTypes::class)->find('place-notes'))->not->toBeNull()
        ->and(app(ContentTypes::class)->find('place-bands'))->not->toBeNull()
        ->and(app(Resources::class)->find('place-machines'))->not->toBeNull()
        ->and(Form::make([placesBuilder()], FormPlace::Page, 'the page [company]')->fields())->toHaveCount(1);
});

it('refuses a builder in theme settings, shared or translatable', function () {
    useThemesFolder(['places' => '<?php return ["settings" => [Hata\Forms\Components\Builder::make("content")]];']);

    expect(app(ThemeRepository::class)->find('places')->broken)->toBe('settings: the field "content" cannot be a theme setting (Builder holds rows, links or no value, which the settings page cannot edit).')
        ->and(fn () => app(ContentTypes::class)->register(placesType([placesBuilder()->shared()])))
        ->toThrow(InvalidArgumentException::class, 'The field [content] of the content type [place-notes] is shared, but its values belong to each translation: it cannot be shared.')
        ->and(fn () => app(ContentTypes::class)->register(placesType([placesBuilder()->translatable()])))
        ->toThrow(InvalidArgumentException::class, 'The field [content] of the content type [place-notes] uses translatable()')
        ->and(fn () => Form::make([placesBuilder()->translatable()], FormPlace::Page, 'the page [company]'))
        ->toThrow(InvalidArgumentException::class, 'The field [content] of the page [company] uses translatable() on a field holding rows (Builder)');
});

it('refuses a block holding a link in a resource and a page form, naming the block', function (array $hero, array $rows) {
    $problem = "links to content records (Link, MenuItems) in its block [hero], which only a content type's form supports. Remove the link from the block.";

    expect(fn () => app(Resources::class)->register(placesResource([placesBuilder($hero, $rows)])))
        ->toThrow(ResourceRegistrationException::class, "The field [content] of the resource [place-machines] {$problem}")
        ->and(fn () => Form::make([placesBuilder($hero, $rows)], FormPlace::Page, 'the page [company]'))
        ->toThrow(InvalidArgumentException::class, "The field [content] of the page [company] {$problem}");
})->with([
    'a link in the block' => [[Link::make('cta')], []],
    'a link in the block\'s rows' => [[], [Link::make('cta')]],
]);
