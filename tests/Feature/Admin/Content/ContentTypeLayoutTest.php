<?php

use App\Models\User;
use Hata\Content\BlockType;
use Hata\Content\ContentType;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Get;
use Hata\Forms\Schema;
use Hata\Forms\Set;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

/*
 * A content type lays its own fields out (sections, tabs, the side column, columns, visibility) as a resource does,
 * its fields still kept in the `fields`/`shared` JSON columns; the state hooks run on its save through SaveRecord.
 */

/**
 * A products type whose own fields sit in a section, tabs and an aside section, with a hook of each kind.
 */
function laidOutProductsType(): ProductsType
{
    return new class extends ProductsType
    {
        public function fields(): array
        {
            return [
                Section::make('Contact')->columns(2)->schema([
                    TextInput::make('phone')->live()->columnSpan(2)
                        ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $set('phone_copy', $state.'/'.$get('price'))),
                    TextInput::make('phone_copy'),
                    TextInput::make('email')
                        ->visibleJs(<<<'JS'
                            $get('phone') !== ''
                            JS)
                        ->afterStateUpdatedJs(<<<'JS'
                            $set('phone_copy', $state)
                            JS),
                ]),
                Tabs::make()->tabs([
                    Tab::make('Specs')->schema([
                        TextInput::make('code')->searchable()
                            ->formatStateUsing(fn (mixed $state): mixed => is_string($state) ? strtoupper($state) : $state)
                            ->afterStateHydrated(fn (?string $state, Set $set) => $set('note', 'hydrated:'.$state)),
                        TextInput::make('note'),
                    ]),
                    Tab::make('Saving')->schema([
                        TextInput::make('lower')->beforeStateDehydrated(fn (?string $state, Set $set) => $set('lower', strtolower((string) $state))),
                        TextInput::make('transient')->dehydrated(false),
                        TextInput::make('upper')->dehydrateStateUsing(fn (?string $state): string => strtoupper((string) $state)),
                        TextInput::make('later')->visible(fn (?Model $record): bool => $record !== null),
                    ]),
                ]),
                Section::make('Prices')->aside()->schema([TextInput::make('price')->numeric()->shared()]),
            ];
        }
    };
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)->register(laidOutProductsType());
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

function laidOutCreateForm(): Testable
{
    return Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'products']);
}

/**
 * The HTML without Blade's block markers.
 */
function laidOutHtml(Testable $form): string
{
    return (string) preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', $form->html());
}

it('places the type\'s own layout after the body and before SEO, its aside section in the side column, with no Hata cards of its own', function () {
    $html = laidOutHtml(laidOutCreateForm()->assertOk());

    preg_match('/data-test="form-main".*?data-test="form-side"/s', $html, $main);
    preg_match('/data-test="form-side".*/s', $html, $side);

    expect($main[0] ?? '')->toMatch('/data-test="field-title".*data-test="field-excerpt".*data-test="form-section-contact".*data-test="form-tabs-specs".*'.preg_quote(e(__('hata::content.form.seo.title')), '/').'/s')
        ->and($side[0] ?? '')->toContain('data-test="form-section-prices"')
        ->and($html)->not->toContain(e(__('hata::content.form.fields_card')))
        ->and($html)->not->toContain(e(__('hata::content.form.shared.title')))
        ->and($html)->toContain('wire:model="data.fields.phone"')
        ->and($html)->toContain('wire:model="data.shared.price"')
        ->and($html)->toContain('<div class="grid gap-6 grid-cols-1 lg:grid-cols-2">')
        ->and($html)->toMatch('/class="lg:col-span-2"\s+wire:key="field-fields.phone"/')
        // the hidden-on-create field is not drawn
        ->and($html)->not->toContain('data-test="field-fields.later"');
});

it('reads the type\'s own fields by their declared names in visibleJs() and afterStateUpdatedJs()', function () {
    $html = html_entity_decode(laidOutHtml(laidOutCreateForm()), ENT_QUOTES);

    expect($html)->toContain('const aliases = {"phone":"fields","phone_copy":"fields","email":"fields","code":"fields","note":"fields","lower":"fields","transient":"fields","upper":"fields","later":"fields","price":"shared"};')
        ->and($html)->toMatch('/data-test="field-fields\.email"[^>]*x-show="\(\(\$get\) => \(\$get\(\'phone\'\) !== \'\'\)\)\(\(path\) => \(\(path\) => \{ const keys/')
        ->and($html)->toContain("const \$set = (path, value) => \$wire.\$set('data.' + ((path) => { const keys");
});

it('saves the fields of its sections and tabs into fields and shared, and the search index finds a sectioned field', function () {
    laidOutCreateForm()
        ->set('data.title', 'Chair')
        ->set('address.slug', 'chair')
        ->set('data.fields.phone', '555')
        ->set('data.fields.code', 'XK-77')
        ->set('data.shared.price', '120')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('type', 'products')->sole();

    expect($entry->fields)->toMatchArray(['phone' => '555', 'code' => 'XK-77'])
        ->and($entry->shared)->toBe(['price' => 120])
        ->and(Entry::query()->where('type', 'products')->search('xk-77')->pluck('title')->all())->toBe(['Chair']);

    laidOutCreateForm()->set('data.title', 'Table')->set('address.slug', 'table')->set('data.shared.price', 'cheap')
        ->call('save')
        ->assertHasErrors('data.shared.price');
});

it('runs afterStateUpdated() with $get and $set by the type\'s own names', function () {
    laidOutCreateForm()
        ->set('data.shared.price', '9')
        ->set('data.fields.phone', '555')
        ->assertSet('data.fields.phone_copy', '555/9');
});

it('runs formatStateUsing() and afterStateHydrated() when the edit form fills', function () {
    $entry = Entry::factory()->create(['type' => 'products', 'title' => 'Chair', 'slug' => 'chair', 'fields' => ['code' => 'abc', 'later' => 'kept']]);

    $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $entry->id])
        ->assertSet('data.fields.code', 'ABC')
        ->assertSet('data.fields.note', 'hydrated:ABC')
        ->assertSet('data.fields.later', 'kept')
        ->html();

    expect($html)->toContain('data-test="field-fields.later"');
});

it('runs beforeStateDehydrated(), dehydrated() and dehydrateStateUsing() on save, and keeps a hidden field\'s value', function () {
    $entry = Entry::factory()->create(['type' => 'products', 'title' => 'Chair', 'slug' => 'chair', 'fields' => ['transient' => 'old']]);

    laidOutCreateForm()
        ->set('data.title', 'Table')
        ->set('address.slug', 'table')
        ->set('data.fields.lower', 'MiXeD')
        ->set('data.fields.transient', 'never')
        ->set('data.fields.upper', 'shout')
        ->call('save')
        ->assertHasNoErrors();

    $created = Entry::query()->where('slug', 'table')->sole();

    expect($created->fields)->toMatchArray(['lower' => 'mixed', 'upper' => 'SHOUT'])
        ->and($created->fields)->not->toHaveKey('transient')
        // hidden on create, so never written
        ->and($created->fields)->not->toHaveKey('later');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $entry->id])
        ->set('data.fields.transient', 'new')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->fresh()->fields['transient'] ?? null)->toBe('old');
});

it('keeps a type without containers in Hata\'s Fields and For all languages cards', function () {
    app(ContentTypes::class)->register(new class extends ProductsType
    {
        public function key(): string
        {
            return 'plain-products';
        }

        public function base(string $locale): ?string
        {
            return 'plain-products';
        }
    });
    seedRolesAndPermissions();

    $html = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'plain-products'])->html();

    expect($html)->toContain(e(__('hata::content.form.fields_card')))
        ->and($html)->toContain(e(__('hata::content.form.shared.title')))
        ->and($html)->not->toContain('const aliases');
});

it('sends a type\'s plain aside() field to the side column', function () {
    app(ContentTypes::class)->register(new class extends ProductsType
    {
        public function key(): string
        {
            return 'side-products';
        }

        public function base(string $locale): ?string
        {
            return 'side-products';
        }

        public function fields(): array
        {
            return [TextInput::make('subtitle'), TextInput::make('sku')->aside()];
        }
    });
    seedRolesAndPermissions();

    $html = laidOutHtml(Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'side-products']));

    preg_match('/data-test="form-side".*/s', $html, $side);

    expect($side[0] ?? '')->toContain('data-test="field-fields.sku"')
        ->and($side[0] ?? '')->not->toContain('data-test="field-fields.subtitle"')
        ->and($html)->not->toContain(e(__('hata::content.form.fields_card')));
});

it('lets a block type lay its fields out too', function () {
    app(ContentTypes::class)->register(new class extends BlockType
    {
        public function key(): string
        {
            return 'cards';
        }

        public function fields(): array
        {
            return [Section::make('Look')->columns(2)->schema([TextInput::make('tone')->columnSpan(1)->visibleJs('true')])];
        }
    });
    seedRolesAndPermissions();

    expect(app(ContentTypes::class)->get('cards')->valueFields())->toHaveCount(1)
        ->and(app(ContentTypes::class)->get('cards')->field('tone')?->name)->toBe('tone');
});

it('still refuses what a content type cannot keep, inside sections and tabs too', function (TextInput $field, string $message) {
    $type = new class extends ProductsType
    {
        public static ?TextInput $field = null;

        public function key(): string
        {
            return 'refused-products';
        }

        public function fields(): array
        {
            return [Tabs::make()->tabs([Tab::make('A')->schema([Section::make('S')->schema([self::$field])])])];
        }
    };
    $type::$field = $field;

    expect(fn () => app(ContentTypes::class)->register($type))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'disabled' => [fn () => TextInput::make('a')->disabled(), 'uses disabled()'],
    'translatable' => [fn () => TextInput::make('a')->translatable(), 'uses translatable()'],
    'unique' => [fn () => TextInput::make('a')->unique(), 'uses unique()'],
    'required closure' => [fn () => TextInput::make('a')->required(fn () => true), 'uses required() with a closure'],
    'password' => [fn () => TextInput::make('a')->password(), 'password()'],
    'named fields' => [fn () => TextInput::make('fields'), 'is named like the column that stores'],
    'named shared' => [fn () => TextInput::make('shared')->shared(), 'is named like the column that stores'],
    'named title' => [fn () => TextInput::make('title'), 'is named like a field of Hata\'s own content form'],
    'named published_at' => [fn () => TextInput::make('published_at')->shared(), 'is named like a field of Hata\'s own content form'],
    'named like terms' => [fn () => TextInput::make('terms_brands'), 'is named like a field of Hata\'s own content form'],
]);

it('names in FORM_KEYS every field of Hata\'s own content form', function () {
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType);
    $names = [];

    foreach (['pages', 'posts'] as $key) {
        foreach (Schema::fields(app(ContentTypes::class)->get($key)->form()) as $field) {
            $names[] = $field->name;
        }
    }

    $own = array_filter($names, fn (string $name): bool => ! str_starts_with($name, ContentType::TERMS_PREFIX) && ! str_starts_with($name, 'fields.') && ! str_starts_with($name, 'shared.'));

    expect(array_values(array_diff($own, ContentType::FORM_KEYS)))->toBe([])
        ->and($names)->toContain(ContentType::TERMS_PREFIX.'categories');
});
