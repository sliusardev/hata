<?php

use App\Models\User;
use Hata\Actions\ReplicateAction;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\SaveRecord;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Exceptions\ProtectedActionException;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Crate;
use Tests\Fixtures\Resources\CrateResource;
use Tests\Fixtures\Resources\CrateSize;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\OpenCrate;

beforeEach(function () {
    seedRolesAndPermissions();
    crateLanguages(['en', 'uk']);
    app(Resources::class)->register(new CrateResource);
});

/**
 * @param  list<string>  $codes
 */
function crateLanguages(array $codes): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code): array => ['code' => $code, 'active' => true], $codes),
        'content_default_locale' => 'en',
    ]);
}

/**
 * @param  list<string>  $actions
 */
function crateUser(array $actions = ['view', 'create', 'edit', 'delete']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "crates.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * An English crate with two sizes.
 */
function crateWithSizes(string $name = 'Crate'): Crate
{
    /** @var Crate $crate */
    $crate = Crate::query()->create(['name' => $name, 'locale' => 'en']);
    $crate->sizes()->create(['label' => 'Small', 'price' => '10.00', 'position' => 0]);
    $crate->sizes()->create(['label' => 'Large', 'price' => '20.00', 'position' => 1]);

    return $crate;
}

function crateTranslation(Crate $crate): Crate
{
    /** @var Crate */
    return Crate::query()->create(['name' => 'Ящик', 'locale' => 'uk', 'translation_group' => $crate->translation_group]);
}

/**
 * Every stored size as `[id, label, price]`, in order.
 *
 * @return list<array{int, string, float}>
 */
function storedSizes(): array
{
    return CrateSize::query()->orderBy('position')->orderBy('id')->get()
        ->map(fn (CrateSize $size): array => [$size->id, $size->label, (float) $size->price])->all();
}

/**
 * @param  array<string, string>  $query
 */
function crateTranslationForm(Crate $crate, array $query = []): Testable
{
    return Livewire::withQueryParams(['from' => (string) $crate->id, 'locale' => 'uk', ...$query])
        ->test('hata::admin.resources.create', ['resource' => 'crates']);
}

it('opens a new translation, empty or a copy, with the group\'s rows, and saving it keeps them single', function (array $query) {
    $crate = crateWithSizes();
    crateUser();
    $stored = storedSizes();

    $form = crateTranslationForm($crate, $query)
        ->assertSeeHtml('data-test="has-many-sizes-shared"')
        ->set('data.name', 'Ящик');

    expect(array_column($form->get('children.sizes'), 'id'))->toBe(array_column($stored, 0));

    $form->set('children.sizes.1.price', '25')->call('save')->assertHasNoErrors();

    $translation = Crate::query()->where('locale', 'uk')->sole();

    expect($translation->translation_group)->toBe($crate->translation_group)
        ->and(storedSizes())->toBe([[$stored[0][0], 'Small', 10.0], [$stored[1][0], 'Large', 25.0]])
        ->and($crate->sizes()->count())->toBe(2);
})->with(['empty' => [[]], 'copy' => [['copy' => '1']]]);

it('edits the rows from any language', function () {
    $crate = crateWithSizes();
    $translation = crateTranslation($crate);
    [$small, $large] = storedSizes();

    app(SaveRecord::class)->handle(crateUser(), new CrateResource, $translation, ['name' => 'Ящик'], null, ['sizes' => [
        ['id' => $large[0], 'label' => 'Large', 'price' => '30'],
        ['id' => null, 'label' => 'Huge', 'price' => '40'],
    ]]);

    expect($crate->sizes()->orderBy('position')->pluck('label')->all())->toBe(['Large', 'Huge'])
        ->and(CrateSize::query()->find($small[0]))->toBeNull();
});

it('gives a new record without a source rows of its own group, and refuses another\'s ids', function () {
    $crate = crateWithSizes();
    $other = crateWithSizes('Other');
    $user = crateUser();
    $foreign = [['id' => $other->sizes()->value('id'), 'label' => 'Stolen', 'price' => '1']];

    $new = app(SaveRecord::class)->handle($user, new CrateResource, null, ['name' => 'New'], null, ['sizes' => [['id' => null, 'label' => 'Only', 'price' => '5']]]);

    expect($new->sizes()->pluck('label')->all())->toBe(['Only'])
        ->and(fn () => app(SaveRecord::class)->handle($user, new CrateResource, null, ['name' => 'New'], null, ['sizes' => $foreign]))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(SaveRecord::class)->handle($user, new CrateResource, null, ['name' => 'Ящик'], null, ['sizes' => $foreign], new NewTranslation('uk', $crate)))
        ->toThrow(ValidationException::class)
        ->and($other->sizes()->pluck('label')->all())->toBe(['Small', 'Large']);
});

it('locks the rows for a translator who may not edit the source, and ignores a forged change', function () {
    $crate = crateWithSizes();
    crateUser(['view', 'create']);
    $stored = storedSizes();

    crateTranslationForm($crate)
        ->assertSeeHtml('data-test="shared-locked"')
        ->assertDontSeeHtml('data-test="has-many-sizes-add"')
        ->assertDontSeeHtml('data-test="has-many-sizes-remove-0"')
        ->set('data.name', 'Ящик')
        ->set('children.sizes', [['id' => $stored[0][0], 'label' => 'Forged', 'price' => '0']])
        ->call('save')
        ->assertHasNoErrors();

    expect(Crate::query()->where('locale', 'uk')->exists())->toBeTrue()
        ->and(storedSizes())->toBe($stored);
});

it('replicates the rows into the copy\'s own group', function () {
    $crate = crateWithSizes();
    crateTranslation($crate);
    crateUser();
    $crate->sizes()->where('label', 'Small')->update(['sku' => 'S-1']);
    Hata::recordActions('resources.crates')->add(ReplicateAction::make());

    Livewire::test('hata::admin.resources.index', ['resource' => 'crates'])
        ->callAction('replicate', record: $crate->id)
        ->assertHasNoErrors();

    $replica = Crate::query()->latest('id')->firstOrFail();

    expect(Crate::query()->count())->toBe(3)
        ->and($replica->translation_group)->not->toBe($crate->translation_group)
        ->and($replica->sizes()->orderBy('position')->pluck('label')->all())->toBe(['Small', 'Large'])
        ->and($replica->sizes()->whereNotNull('sku')->exists())->toBeFalse()
        ->and($crate->sizes()->where('sku', 'S-1')->count())->toBe(1);
});

it('deletes the rows with the last record of the group only', function (bool $purge) {
    $crate = crateWithSizes();
    $translation = crateTranslation($crate);
    $other = crateWithSizes('Other');
    $user = crateUser();
    $resource = new CrateResource;
    $forGood = fn (Crate $record) => $purge
        ? app(ForceDeleteRecord::class)->purge($record, [$record->id], resource: $resource)
        : app(ForceDeleteRecord::class)->handle($user, $resource, $record);

    app(DeleteRecord::class)->handle($user, $resource, $crate);
    app(DeleteRecord::class)->handle($user, $resource, $translation);
    expect(CrateSize::query()->count())->toBe(4);

    // the other translation is still in the trash
    $forGood($crate);
    expect(CrateSize::query()->count())->toBe(4);

    $forGood($translation);
    expect(CrateSize::query()->count())->toBe(2)
        ->and($other->sizes()->count())->toBe(2);
})->with(['one record' => false, 'the purge' => true]);

it('says nothing of other languages on a site with one', function () {
    crateLanguages(['en']);
    $crate = crateWithSizes();
    crateUser();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'crates', 'record' => $crate->id])
        ->assertSeeHtml('data-test="has-many-sizes-rows"')
        ->assertDontSeeHtml('data-test="has-many-sizes-shared"');
});

/**
 * @param  class-string  $model
 */
function crateLikeResource(string $model, string $relation, bool $regroups): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Crate::class;

        public string $relation = '';

        public bool $regroups = false;

        public function key(): string
        {
            return 'crate-likes';
        }

        public function form(): array
        {
            return [Repeater::make('sizes')->relationship($this->relation)->sharedByTranslations()->schema([TextInput::make('label')])];
        }

        public function table(): array
        {
            return [];
        }

        public function allowsTranslationRegrouping(): bool
        {
            return $this->regroups;
        }
    };
    $resource::$model = $model;
    $resource->relation = $relation;
    $resource->regroups = $regroups;

    return $resource;
}

it('deletes the rows with the last record of a model without a trash', function () {
    $crate = crateWithSizes();
    $translation = crateTranslation($crate);
    $resource = crateLikeResource(OpenCrate::class, 'sizes', false);
    app(Resources::class)->register($resource);
    $user = User::factory()->withRole('super-admin')->create();

    app(DeleteRecord::class)->handle($user, $resource, OpenCrate::query()->findOrFail($crate->id));
    expect(CrateSize::query()->count())->toBe(2);

    app(DeleteRecord::class)->handle($user, $resource, OpenCrate::query()->findOrFail($translation->id));
    expect(CrateSize::query()->count())->toBe(0);
});

it('never puts old rows back from a page opened earlier', function () {
    $crate = crateWithSizes();
    $translation = crateTranslation($crate);
    crateUser();
    $edit = fn (Crate $record) => Livewire::test('hata::admin.resources.edit', ['resource' => 'crates', 'record' => $record->id]);
    $english = $edit($crate);
    $changing = $edit($crate);

    $edit($translation)->set('children.sizes.0.price', '15')->call('save')->assertHasNoErrors()
        ->set('children.sizes.0.price', '16')->call('save')->assertHasNoErrors();

    // the rows left alone: only the name is saved
    $english->set('data.name', 'Renamed')->call('save')->assertHasNoErrors();
    expect($crate->refresh()->name)->toBe('Renamed')
        ->and(array_column(storedSizes(), 2))->toBe([16.0, 20.0]);

    // the rows changed on both pages
    $changing->set('children.sizes.1.price', '99')->call('save')->assertHasErrors('children.sizes');
    expect(array_column(storedSizes(), 2))->toBe([16.0, 20.0]);
});

it('guards the rows from another resource over the same records', function () {
    $crate = crateWithSizes();
    $translation = crateTranslation($crate);
    $plain = new class extends Resource
    {
        public static string $model = Crate::class;

        public function key(): string
        {
            return 'plain-crates';
        }

        public function form(): array
        {
            return [TextInput::make('name')];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($plain);
    $user = User::factory()->withRole('super-admin')->create();

    expect(fn () => app(UnlinkTranslation::class)->handle($user, $plain, $translation))->toThrow(ProtectedActionException::class);

    $crate->delete();
    $translation->delete();
    app(ForceDeleteRecord::class)->purge($crate, [$crate->id, $translation->id], resource: $plain);

    expect(CrateSize::query()->count())->toBe(0);
});

it('refuses a new translation whose source was deleted meanwhile', function () {
    $crate = crateWithSizes();
    $resource = new class extends CrateResource
    {
        public function key(): string
        {
            return 'crates';
        }

        public function beforeCreate(Model $record, array $data): void
        {
            Crate::query()->where('locale', 'en')->forceDelete();
        }
    };

    expect(fn () => app(SaveRecord::class)->handle(crateUser(['view', 'create']), $resource, null, ['name' => 'Ящик'], null, [], new NewTranslation('uk', $crate)))
        ->toThrow(ValidationException::class)
        ->and(Crate::query()->where('locale', 'uk')->exists())->toBeFalse();
});

it('checks a unique field of the rows over the whole table', function () {
    $crate = crateWithSizes();
    $other = crateWithSizes('Other');
    [$small, $large] = $crate->sizes()->orderBy('position')->get()->all();
    $small->update(['sku' => 'S-1']);
    $large->update(['sku' => 'L-1']);
    $other->sizes()->where('label', 'Small')->update(['sku' => 'O-1']);
    $user = crateUser();
    $row = fn (?CrateSize $size, string $sku): array => ['id' => $size?->id, 'label' => 'Any', 'price' => '1', 'sku' => $sku];
    $save = fn (array $rows) => app(SaveRecord::class)->handle($user, new CrateResource, $crate->fresh(), ['name' => 'Crate'], null, ['sizes' => $rows]);
    $errors = function (array $rows) use ($save): array {
        try {
            $save($rows);
        } catch (ValidationException $exception) {
            return array_keys($exception->errors());
        }

        return [];
    };

    expect($errors([$row($small, 'S-1'), $row($large, 'O-1')]))->toBe(['children.sizes.1.sku'])
        ->and($errors([$row($small, 'N-1'), $row($large, 'n-1')]))->toBe(['children.sizes.1.sku'])
        ->and($errors([$row($small, 'L-1'), $row($large, 'S-1')]))->toBe(['children.sizes.0.sku', 'children.sizes.1.sku'])
        ->and($errors([$row($small, 'S-1'), $row($large, '')]))->toBe([])
        // a new row takes the value of the one removed in the same save
        ->and($errors([$row(null, 'S-1'), $row(null, '')]))->toBe([])
        ->and($crate->sizes()->orderBy('position')->pluck('sku')->all())->toBe(['S-1', null]);
});

it('refuses shared rows a group cannot hold', function (string $model, string $relation, bool $regroups, string $message) {
    expect(fn () => app(Resources::class)->register(crateLikeResource($model, $relation, $regroups)))
        ->toThrow(ResourceRegistrationException::class, $message);
})->with([
    'no translations' => [Machine::class, 'specs', false, 'has no translations'],
    'groups that change' => [Crate::class, 'sizes', true, 'return false from allowsTranslationRegrouping()'],
    'a relation keyed by the record' => [Crate::class, 'ownSizes', false, 'give hasMany() the group column [translation_group] as its local key'],
]);

it('lets a translator who may not edit the source save a translation of a record that needs a row', function () {
    app(Resources::class)->register($resource = new class extends CrateResource
    {
        public function key(): string
        {
            return 'full-crates';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Repeater::make('sizes')->relationship()->sharedByTranslations()->minItems(1)->orderColumn('position')->schema([
                    TextInput::make('label')->required(),
                    TextInput::make('price')->required()->numeric(),
                ]),
            ];
        }
    });
    $crate = crateWithSizes();
    $user = User::factory()->withPermissions(['admin.access', 'full-crates.view', 'full-crates.create'])->create();

    app(SaveRecord::class)->handle($user, $resource, null, ['name' => 'Ящик'], null, [], new NewTranslation('uk', $crate));

    expect(Crate::query()->where('locale', 'uk')->exists())->toBeTrue()
        ->and(storedSizes())->toHaveCount(2);
});
