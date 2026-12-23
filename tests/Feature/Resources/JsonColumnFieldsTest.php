<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * A site's model with a JSON column of values (`specs`), a record per language.
 *
 * @property int $id
 * @property string $name
 * @property array<string, mixed>|null $specs
 * @property string $locale
 * @property string $translation_group
 */
class JsonGadget extends Model
{
    use Translatable;

    protected $table = 'json_gadgets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['specs' => 'array'];
    }
}

class JsonGadgetResource extends Resource
{
    public static string $model = JsonGadget::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('specs.color')->required(),
        ];
    }

    public function table(): array
    {
        return [];
    }
}

/**
 * The same gadgets with the color shared by the group: the whole `specs` column is the group's.
 */
class SharedJsonGadgetResource extends JsonGadgetResource
{
    public function key(): string
    {
        return 'json-gadgets';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('specs.color')->shared(),
        ];
    }
}

/**
 * A column that would hold a shared color and a size of each translation.
 */
class MixedJsonGadgetResource extends JsonGadgetResource
{
    public function key(): string
    {
        return 'mixed-json-gadgets';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('specs.color')->shared(),
            TextInput::make('specs.size'),
        ];
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    Schema::create('json_gadgets', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->json('specs')->nullable();
        $table->translatable();
        $table->timestamps();
    });
});

/**
 * @param  list<string>  $actions
 */
function gadgetUser(array $actions = ['view', 'create', 'edit']): User
{
    return User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "json-gadgets.{$action}", $actions)])->create();
}

/**
 * @param  array<string, mixed>  $specs
 */
function storedGadget(string $name, array $specs, string $locale = 'en', ?string $group = null): JsonGadget
{
    /** @var JsonGadget */
    return JsonGadget::query()->create(['name' => $name, 'specs' => $specs, 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : [])]);
}

it('names a field in a JSON column by its column and key, and fills the form from the nested value', function () {
    $gadget = storedGadget('Lamp', ['color' => 'red', 'legacy' => 'x']);
    $form = ResourceForm::for(new JsonGadgetResource);

    expect($form->stateFor($gadget))->toBe(['name' => 'Lamp', 'specs' => ['color' => 'red']])
        ->and(ResourceForm::storageColumn($form->field('specs.color')))->toBe('specs')
        ->and(ResourceForm::storageColumn($form->field('name')))->toBe('name');
});

it('saves the declared keys into the column and keeps the keys the form does not declare', function () {
    $gadget = storedGadget('Lamp', ['color' => 'red', 'legacy' => 'x']);

    app(SaveRecord::class)->handle(gadgetUser(), new JsonGadgetResource, $gadget, ['name' => 'Lamp', 'specs' => ['color' => 'blue']]);

    expect($gadget->fresh()?->specs)->toBe(['color' => 'blue', 'legacy' => 'x']);

    $new = app(SaveRecord::class)->handle(gadgetUser(), new JsonGadgetResource, null, ['name' => 'Desk', 'specs' => ['color' => 'oak']]);

    expect($new->fresh()?->getAttribute('specs'))->toBe(['color' => 'oak']);
});

it('keys a JSON field\'s errors by its place in the state', function () {
    $gadget = storedGadget('Lamp', ['color' => 'red']);

    try {
        app(SaveRecord::class)->handle(gadgetUser(), new JsonGadgetResource, $gadget, ['name' => 'Lamp', 'specs' => ['color' => '']]);
        $errors = [];
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect(array_keys($errors))->toBe(['data.specs.color']);
});

it('syncs a column that holds a shared field whole to the group\'s other records', function () {
    $en = storedGadget('Lamp', ['color' => 'red', 'legacy' => 'x']);
    $uk = storedGadget('Лампа', ['color' => 'red', 'legacy' => 'old'], 'uk', $en->translation_group);

    app(SaveRecord::class)->handle(gadgetUser(), new SharedJsonGadgetResource, $en, ['name' => 'Lamp', 'specs' => ['color' => 'blue']]);

    expect($en->fresh()?->specs)->toBe(['color' => 'blue', 'legacy' => 'x'])
        ->and($uk->fresh()?->specs)->toBe(['color' => 'blue', 'legacy' => 'x']);
});

it('keeps a key the form no longer declares when a translator without edit creates a translation', function () {
    $en = storedGadget('Lamp', ['color' => 'red', 'gallery' => [4, 5]]);

    $uk = app(SaveRecord::class)->handle(gadgetUser(['view', 'create']), new SharedJsonGadgetResource, null, ['name' => 'Лампа', 'specs' => ['color' => 'green']], translation: new NewTranslation('uk', $en));

    expect($uk->fresh()?->getAttribute('specs'))->toBe(['color' => 'red', 'gallery' => [4, 5]])
        ->and($en->fresh()?->specs)->toBe(['color' => 'red', 'gallery' => [4, 5]]);
});

it('keeps the source\'s undeclared keys on every record when an editor creates a translation', function () {
    $en = storedGadget('Lamp', ['color' => 'red', 'legacy' => 'x']);

    $uk = app(SaveRecord::class)->handle(gadgetUser(), new SharedJsonGadgetResource, null, ['name' => 'Лампа', 'specs' => ['color' => 'green']], translation: new NewTranslation('uk', $en));

    expect($uk->fresh()?->getAttribute('specs'))->toBe(['color' => 'green', 'legacy' => 'x'])
        ->and($en->fresh()?->specs)->toBe(['color' => 'green', 'legacy' => 'x']);
});

it('keeps the group\'s key of a disabled shared field in a JSON column on a new translation, never its default', function () {
    $en = storedGadget('Lamp', ['color' => 'red', 'legacy' => 'x']);
    $resource = new class extends SharedJsonGadgetResource
    {
        public function form(): array
        {
            return [TextInput::make('name')->required(), TextInput::make('specs.color')->shared()->disabled()->default('white')];
        }
    };

    $uk = app(SaveRecord::class)->handle(gadgetUser(), $resource, null, ['name' => 'Лампа', 'specs' => ['color' => 'green']], translation: new NewTranslation('uk', $en));

    expect($uk->fresh()?->getAttribute('specs'))->toBe(['color' => 'red', 'legacy' => 'x'])
        ->and($en->fresh()?->specs)->toBe(['color' => 'red', 'legacy' => 'x']);
});

it('refuses a JSON column that holds both a shared field and a field of each translation', function () {
    expect(fn () => app(Resources::class)->register(new MixedJsonGadgetResource))
        ->toThrow(ResourceRegistrationException::class, 'The JSON column [specs] of the resource [mixed-json-gadgets] holds both shared() fields and fields of each translation.');
});
