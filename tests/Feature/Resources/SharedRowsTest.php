<?php

use App\Models\User;
use Hata\Actions\ReplicateAction;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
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
    Hata::recordActions('resources.crates')->add(ReplicateAction::make());

    Livewire::test('hata::admin.resources.index', ['resource' => 'crates'])
        ->callAction('replicate', record: $crate->id)
        ->assertHasNoErrors();

    $replica = Crate::query()->latest('id')->firstOrFail();

    expect(Crate::query()->count())->toBe(3)
        ->and($replica->translation_group)->not->toBe($crate->translation_group)
        ->and($replica->sizes()->orderBy('position')->pluck('label')->all())->toBe(['Small', 'Large'])
        ->and($crate->sizes()->count())->toBe(2);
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

it('refuses shared rows a group cannot hold', function (string $model, string $relation, bool $regroups, string $message) {
    expect(fn () => app(Resources::class)->register(crateLikeResource($model, $relation, $regroups)))
        ->toThrow(ResourceRegistrationException::class, $message);
})->with([
    'no translations' => [Machine::class, 'specs', false, 'has no translations'],
    'groups that change' => [Crate::class, 'sizes', true, 'return false from allowsTranslationRegrouping()'],
    'a relation keyed by the record' => [Crate::class, 'ownSizes', false, 'give hasMany() the group column [translation_group] as its local key'],
]);
