<?php

use App\Models\User;
use Hata\Actions\ReplicateAction;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;
use Tests\Fixtures\Resources\Tag;

/**
 * The machines with Replicate on in the rows and the edit page's header; a test sets how the action is configured.
 */
class ReplicateTestMachineResource extends MachineResource
{
    /**
     * @var (Closure(ReplicateAction): ReplicateAction)|null
     */
    public static ?Closure $configure = null;

    public function key(): string
    {
        return 'copy-machines';
    }

    public function recordActions(): array
    {
        return ['replicate' => fn (ReplicateAction $action) => self::$configure !== null ? (self::$configure)($action) : $action];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? ['replicate' => true] : [];
    }
}

/**
 * The machines without `power` in the form: a column outside it, copied through `$fixed`.
 */
class ReplicateTestPowerlessMachineResource extends ReplicateTestMachineResource
{
    public function key(): string
    {
        return 'powerless-machines';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('model'),
            Repeater::make('specs')->relationship()->schema([
                TextInput::make('name')->required(),
                TextInput::make('value')->required(),
            ])->orderColumn('position'),
        ];
    }
}

/**
 * The notes (with a trash) with Replicate on.
 */
class ReplicateTestNoteResource extends NoteResource
{
    public function key(): string
    {
        return 'copy-notes';
    }

    public function recordActions(): array
    {
        return ['replicate' => true];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? ['replicate' => true] : [];
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    ReplicateTestMachineResource::$configure = null;
    app(Resources::class)->register(new ReplicateTestMachineResource);
    app(Resources::class)->register(new ReplicateTestPowerlessMachineResource);
    app(Resources::class)->register(new ReplicateTestNoteResource);
    Cache::put('resources.prune_trash.copy-notes', true, now()->addHour());
});

function replicateMachine(): Machine
{
    return Model::unguarded(function (): Machine {
        $machine = Machine::query()->create(['name' => 'Press', 'model' => 'P-1', 'power' => 40, 'photo_id' => Media::factory()->image()->create()->id]);
        $machine->specs()->createMany([
            ['name' => 'Weight', 'value' => '900', 'unit' => 'kg', 'position' => 0],
            ['name' => 'Height', 'value' => '2', 'unit' => 'm', 'position' => 1],
        ]);

        return $machine;
    });
}

it('is named replicate, as Filament names it', function () {
    expect(ReplicateAction::make()->getName())->toBe('replicate');
});

it('is off by default in the rows and the edit page\'s header, and on with replicate => true', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $machine = replicateMachine();

    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
        ->mountAction('replicate', record: $machine->id)
        ->assertNotFound();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->assertDontSeeHtml('data-test="header-action-replicate"');

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-machines'])
        ->assertActionVisible('replicate', record: $machine->id);
    Livewire::test('hata::admin.resources.edit', ['resource' => 'copy-machines', 'record' => $machine->id])
        ->assertSeeHtml('data-test="header-action-replicate"');
});

it('copies a published page with translations, a slug and media into a draft of its own group', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    Hata::recordActions('content.pages')->add(ReplicateAction::make());
    $this->actingAs(User::factory()->withRole('editor')->create());

    $image = Media::factory()->image()->create();
    $source = Entry::factory()->published()->create(['title' => 'History', 'slug' => 'history', 'path' => 'history', 'body' => '<p>Long ago</p>', 'image_id' => $image->id]);
    MediaUsage::sync($source, 'image_id', [$image->id]);
    $translation = Entry::factory()->translationOf($source, 'uk')->published()->create(['title' => 'Історія', 'slug' => 'istoriia', 'path' => 'istoriia']);
    $before = $source->fresh()?->getAttributes();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->callAction('replicate', record: $source->id)
        ->assertHasNoErrors();

    $copy = Entry::query()->whereKeyNot([$source->id, $translation->id])->sole();

    $component->assertRedirect(app(Resources::class)->get('pages')->getUrl('edit', ['record' => $copy->id]));

    expect($copy->title)->toBe('History')
        ->and($copy->body)->toBe('<p>Long ago</p>')
        ->and($copy->locale)->toBe('en')
        ->and($copy->status)->toBe(EntryStatus::Draft)
        ->and($copy->published_at)->toBeNull()
        ->and($copy->slug)->toBe('history-2')
        ->and($copy->path)->toBe('history-2')
        ->and($copy->entry_group_id)->not->toBe($source->entry_group_id)
        ->and(Entry::query()->where('entry_group_id', $copy->entry_group_id)->count())->toBe(1)
        ->and($copy->image_id)->toBe($image->id)
        ->and(MediaUsage::query()->where('usable_type', $copy->getMorphClass())->where('usable_id', $copy->id)->pluck('media_id')->all())->toBe([$image->id])
        ->and(Media::query()->count())->toBe(1)
        ->and($source->fresh()?->getAttributes())->toBe($before);

    // deleting the copy for good leaves the library file and the original's usage
    $copy->delete();
    app(ForceDeleteRecord::class)->handle(auth()->user(), app(Resources::class)->get('pages'), $copy->fresh() ?? Entry::withTrashed()->findOrFail($copy->id));

    expect(Media::query()->find($image->id))->not->toBeNull()
        ->and(MediaUsage::query()->where('usable_id', $source->id)->where('media_id', $image->id)->exists())->toBeTrue();
});

it('copies the form\'s rows and media, and the listed relations: has-many rows replicated, many-to-many re-attached with the pivot', function () {
    ReplicateTestMachineResource::$configure = fn (ReplicateAction $action) => $action->relationships(['parts', 'tags']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $machine = replicateMachine();
    $tag = Model::unguarded(function () use ($machine): Tag {
        $machine->parts()->createMany([['name' => 'Gear', 'sku' => 'G-1'], ['name' => 'Old belt']]);

        return Tag::query()->create(['name' => 'Heavy']);
    });
    $machine->parts()->where('name', 'Old belt')->firstOrFail()->delete();
    $machine->tags()->attach($tag->id, ['note' => 'Top pick']);
    $specIds = $machine->specs()->pluck('id')->all();

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-machines'])
        ->callAction('replicate', record: $machine->id)
        ->assertHasNoErrors();

    $copy = Machine::query()->whereKeyNot($machine->id)->sole();

    expect($copy->name)->toBe('Press')
        ->and($copy->power)->toBe(40)
        ->and($copy->photo_id)->toBe($machine->photo_id)
        ->and($copy->specs()->orderBy('position')->get(['id', 'name', 'value', 'unit'])->map(fn (Model $spec) => [$spec->getAttribute('name'), $spec->getAttribute('value'), $spec->getAttribute('unit')])->all())
        ->toBe([['Weight', '900', 'kg'], ['Height', '2', 'm']])
        ->and(array_intersect($copy->specs()->pluck('id')->all(), $specIds))->toBe([])
        ->and($copy->parts()->pluck('name')->all())->toBe(['Gear'])
        ->and($copy->parts()->value('sku'))->toBe('G-1')
        ->and(DB::table('fixture_machine_tag')->where('machine_id', $copy->id)->get(['tag_id', 'note'])->map(fn (object $row) => (array) $row)->all())
        ->toBe([['tag_id' => $tag->id, 'note' => 'Top pick']])
        // the original keeps its own
        ->and($machine->specs()->pluck('id')->all())->toBe($specIds)
        ->and($machine->parts()->count())->toBe(1)
        ->and($machine->tags()->count())->toBe(1);
});

it('refuses a relation the form already holds', function () {
    ReplicateTestMachineResource::$configure = fn (ReplicateAction $action) => $action->relationships(['specs']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $machine = replicateMachine();

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'copy-machines'])->callAction('replicate', record: $machine->id))
        ->toThrow(LogicException::class, 'specs');

    expect(Machine::query()->count())->toBe(1);
});

it('applies excludeAttributes() and beforeReplicaSaved() to the copy', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $machine = replicateMachine();

    // `power` is outside this form: it comes through the replica
    app(Resources::class)->register(new class extends ReplicateTestPowerlessMachineResource
    {
        public function key(): string
        {
            return 'hooked-machines';
        }

        public function recordActions(): array
        {
            return ['replicate' => fn (ReplicateAction $action) => $action
                ->excludeAttributes(['model'])
                ->beforeReplicaSaved(function (Model $replica, array $data): array {
                    $replica->setAttribute('power', 99);

                    return [...$data, 'name' => $data['name'].' (copy)'];
                })];
        }
    });

    Livewire::test('hata::admin.resources.index', ['resource' => 'hooked-machines'])
        ->callAction('replicate', record: $machine->id)
        ->assertHasNoErrors();

    $copy = Machine::query()->whereKeyNot($machine->id)->sole();

    expect($copy->name)->toBe('Press (copy)')
        ->and($copy->model)->toBeNull()
        ->and($copy->power)->toBe(99)
        ->and($copy->specs()->count())->toBe(2);

    // without the hook a column outside the form is copied as it is
    Livewire::test('hata::admin.resources.index', ['resource' => 'powerless-machines'])
        ->callAction('replicate', record: $machine->id);

    expect(Machine::query()->whereKeyNot([$machine->id, $copy->id])->sole()->power)->toBe(40);
});

it('takes the values of its schema() before the copy, filled with the original\'s', function () {
    ReplicateTestMachineResource::$configure = fn (ReplicateAction $action) => $action->schema([TextInput::make('name')->required()]);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $machine = replicateMachine();

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-machines'])
        ->mountAction('replicate', record: $machine->id)
        ->assertActionDataSet(['name' => 'Press'])
        ->setActionData(['name' => 'Press II'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(Machine::query()->whereKeyNot($machine->id)->sole()->name)->toBe('Press II');
});

it('is refused to a user who may not create, and never offered in the trash', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'copy-machines.view', 'copy-machines.edit'])->create());
    $machine = replicateMachine();

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-machines'])
        ->assertActionHidden('replicate', record: $machine->id)
        ->mountAction('replicate', record: $machine->id)
        ->assertForbidden();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'copy-machines', 'record' => $machine->id])
        ->assertDontSeeHtml('data-test="header-action-replicate"')
        ->call('mountAction', 'replicate', [], ['placement' => 'header'])
        ->assertForbidden();

    expect(Machine::query()->count())->toBe(1);

    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'Gone']);
    $note->delete();

    Livewire::withQueryParams(['tab' => 'trash'])->test('hata::admin.resources.index', ['resource' => 'copy-notes'])
        ->assertActionHidden('replicate', record: $note->id);
    Livewire::test('hata::admin.resources.edit', ['resource' => 'copy-notes', 'record' => $note->id])
        ->assertDontSeeHtml('data-test="header-action-replicate"')
        ->call('mountAction', 'replicate', [], ['placement' => 'header'])
        ->assertForbidden();

    expect(Note::withTrashed()->count())->toBe(1);
});

it('copies from the edit page\'s header and opens the copy\'s edit page', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'Plan', 'body' => 'Steps']);

    $component = Livewire::test('hata::admin.resources.edit', ['resource' => 'copy-notes', 'record' => $note->id])
        ->callAction('replicate');

    $copy = Note::query()->whereKeyNot($note->id)->sole();

    $component->assertRedirect(app(Resources::class)->get('copy-notes')->getUrl('edit', ['record' => $copy->id]));
    expect([$copy->title, $copy->body])->toBe(['Plan', 'Steps']);
});

/**
 * The machines whose `model` is disabled, `power` hidden on create and `featured` shown only to a user who may
 * delete: none of them taken from a new record's form.
 */
class ReplicateTestLockedMachineResource extends ReplicateTestMachineResource
{
    public function key(): string
    {
        return 'locked-machines';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('model')->disabled(),
            TextInput::make('power')->numeric()->hidden(fn (string $operation): bool => $operation === 'create'),
            Toggle::make('featured')->visible(fn (?FormContext $context): bool => (bool) $context?->actor?->can('locked-machines.delete')),
        ];
    }
}

/**
 * A gadget with a JSON column of values: `specs.color` disabled, `specs.size` written by the form.
 *
 * @property int $id
 * @property string $name
 * @property array<string, mixed>|null $specs
 * @property array<string, mixed>|null $meta
 */
class ReplicateTestGadget extends Model
{
    protected $table = 'replicate_gadgets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['specs' => 'array', 'meta' => 'array'];
    }
}

class ReplicateTestGadgetResource extends Resource
{
    public static string $model = ReplicateTestGadget::class;

    public function key(): string
    {
        return 'copy-gadgets';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('specs.color')->disabled(),
            TextInput::make('specs.size'),
            TextInput::make('meta.code')->hidden(),
        ];
    }

    public function table(): array
    {
        return [];
    }

    public function recordActions(): array
    {
        return ['replicate' => true];
    }
}

/**
 * The products (a slug unique in its language, a record per language) with Replicate on; a test sets its `schema()`.
 */
class ReplicateTestProductResource extends ProductResource
{
    /**
     * @var list<mixed>|null
     */
    public static ?array $schema = null;

    public function key(): string
    {
        return 'copy-products';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('slug')->required()->unique(),
        ];
    }

    public function recordActions(): array
    {
        return ['replicate' => fn (ReplicateAction $action) => self::$schema !== null ? $action->schema(self::$schema) : $action];
    }
}

/**
 * The site's users as a plain resource with Replicate on: the hook gives the copy its own email and password.
 */
class ReplicateTestStaffResource extends Resource
{
    public static string $model = User::class;

    public function key(): string
    {
        return 'copy-staff';
    }

    public function form(): array
    {
        return [TextInput::make('name')->required(), TextInput::make('email')->required()];
    }

    public function table(): array
    {
        return [];
    }

    public function recordActions(): array
    {
        return ['replicate' => fn (ReplicateAction $action) => $action->beforeReplicaSaved(function (Model $replica, array $data): array {
            $replica->setAttribute('password', 'another-secret');

            return [...$data, 'email' => 'copy@example.test'];
        })];
    }
}

it('copies the original\'s values of the fields a new record\'s form does not take: disabled, hidden on create, or not for this user', function () {
    app(Resources::class)->register(new ReplicateTestLockedMachineResource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'locked-machines.view', 'locked-machines.create'])->create());
    $machine = Model::unguarded(fn (): Machine => Machine::query()->create(['name' => 'Press', 'model' => 'P-1', 'power' => 40, 'featured' => true]));

    Livewire::test('hata::admin.resources.index', ['resource' => 'locked-machines'])
        ->callAction('replicate', record: $machine->id)
        ->assertHasNoErrors();

    $copy = Machine::query()->whereKeyNot($machine->id)->sole();

    expect([$copy->name, $copy->model, $copy->power, $copy->featured])->toBe(['Press', 'P-1', 40, true]);
});

it('copies a disabled or hidden field of a JSON column: its key in a column the form writes, the column whole otherwise', function () {
    Schema::create('replicate_gadgets', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->json('specs')->nullable();
        $table->json('meta')->nullable();
        $table->timestamps();
    });
    app(Resources::class)->register(new ReplicateTestGadgetResource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $gadget = ReplicateTestGadget::query()->create(['name' => 'Lamp', 'specs' => ['color' => 'red', 'size' => 'L'], 'meta' => ['code' => 'X-1', 'note' => 'kept']]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-gadgets'])
        ->callAction('replicate', record: $gadget->id)
        ->assertHasNoErrors();

    $copy = ReplicateTestGadget::query()->whereKeyNot($gadget->id)->sole();

    expect($copy->specs)->toEqualCanonicalizing(['color' => 'red', 'size' => 'L'])
        ->and($copy->meta)->toEqualCanonicalizing(['code' => 'X-1', 'note' => 'kept']);
});

it('names the user who copies as the copy\'s author', function () {
    Hata::recordActions('content.pages')->add(ReplicateAction::make());
    $writer = User::factory()->withRole('editor')->create();
    $source = Entry::factory()->create(['title' => 'Notes', 'author_id' => $writer->id]);
    $actor = User::factory()->withRole('editor')->create();
    $this->actingAs($actor);

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->callAction('replicate', record: $source->id)
        ->assertHasNoErrors();

    expect(Entry::query()->whereKeyNot($source->id)->sole()->author_id)->toBe($actor->id)
        ->and($source->fresh()?->author_id)->toBe($writer->id);
});

it('never copies the model\'s hidden attributes: the password hash, the remember token, the 2FA secret', function () {
    app(Resources::class)->register(new ReplicateTestStaffResource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $original = User::factory()->withTwoFactor()->create(['name' => 'Olena', 'email' => 'olena@example.test']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-staff'])
        ->callAction('replicate', record: $original->id)
        ->assertHasNoErrors();

    $copy = User::query()->where('email', 'copy@example.test')->sole();

    expect($copy->name)->toBe('Olena')
        ->and($copy->getAttributes()['remember_token'] ?? null)->toBeNull()
        ->and($copy->getAttributes()['two_factor_secret'] ?? null)->toBeNull()
        ->and($copy->getAttributes()['password'])->not->toBe($original->getAttributes()['password'])
        ->and(Hash::check('another-secret', $copy->getAttributes()['password']))->toBeTrue();
});

/**
 * Two languages switched on; a product in `$locale`.
 */
function replicateProduct(string $locale = 'en'): Product
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    ReplicateTestProductResource::$schema = null;
    app(Resources::class)->register(new ReplicateTestProductResource);
    test()->actingAs(User::factory()->withRole('super-admin')->create());

    return Product::query()->create(['name' => 'Drill', 'slug' => 'drill', 'search_index' => 'drill', 'locale' => $locale]);
}

it('says why a copy is refused, without schema(): a unique field the copy repeats, a language switched off', function () {
    $product = replicateProduct();
    $danger = fn (string $text) => fn (array $notification): bool => ($notification['status'] ?? null) === 'danger' && str_contains((string) ($notification['title'] ?? ''), $text);

    // the unique slug, a field the dialog does not ask for (the label is the fixture's untranslated key)
    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-products'])
        ->callAction('replicate', record: $product->id)
        ->assertNotified($danger('fields.slug'))
        ->assertSet('mountedActions', []);

    $other = Product::query()->create(['name' => 'Saw', 'slug' => 'saw', 'search_index' => 'saw', 'locale' => 'uk']);
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => false]]]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-products'])
        ->callAction('replicate', record: $other->id)
        ->assertNotified($danger((string) __('hata::resources.translations.inactive')));

    expect(Product::query()->count())->toBe(2);
});

it('says why a copy is refused, with schema(): an error of its own field on it, any other as a toast, the dialog open', function () {
    $product = replicateProduct();
    ReplicateTestProductResource::$schema = [TextInput::make('name')->required()];

    $page = Livewire::test('hata::admin.resources.index', ['resource' => 'copy-products'])
        ->mountAction('replicate', record: $product->id)
        ->setActionData(['name' => 'Drill II'])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertNotified(fn (array $notification): bool => ($notification['status'] ?? null) === 'danger' && str_contains((string) ($notification['title'] ?? ''), 'fields.slug'));

    expect($page->get('mountedActions'))->not->toBe([]);

    // the slug asked for in the dialog: its error stands under it, no toast
    ReplicateTestProductResource::$schema = [TextInput::make('slug')->required()];

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-products'])
        ->mountAction('replicate', record: $product->id)
        ->callMountedAction()
        ->assertHasActionErrors(['slug'])
        ->assertNotNotified();

    // a language switched off: no field of the dialog, a toast
    $other = Product::query()->create(['name' => 'Saw', 'slug' => 'saw', 'search_index' => 'saw', 'locale' => 'uk']);
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => false]]]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'copy-products'])
        ->mountAction('replicate', record: $other->id)
        ->setActionData(['slug' => 'saw-2'])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertNotified(fn (array $notification): bool => ($notification['status'] ?? null) === 'danger' && ($notification['title'] ?? null) === __('hata::resources.translations.inactive'));

    expect(Product::query()->count())->toBe(2);
});

it('copies a block into a group of its own, without the original\'s placement', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    Hata::headerActions('content.banners', page: 'edit')->add(ReplicateAction::make());
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $banner = Entry::factory()->create(['type' => 'banners', 'title' => 'Sale', 'fields' => ['caption' => 'Up to 50%']]);
    BlockPlacement::query()->create(['entry_group_id' => $banner->entry_group_id, 'position' => 'footer', 'visibility' => 'all', 'targets' => []]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'banners', 'record' => $banner->id])
        ->callAction('replicate')
        ->assertHasNoErrors();

    $copy = Entry::query()->where('type', 'banners')->whereKeyNot($banner->id)->sole();

    expect($copy->title)->toBe('Sale')
        ->and($copy->fields['caption'] ?? null)->toBe('Up to 50%')
        ->and($copy->entry_group_id)->not->toBe($banner->entry_group_id)
        ->and(BlockPlacement::query()->where('entry_group_id', $copy->entry_group_id)->exists())->toBeFalse()
        ->and(BlockPlacement::query()->count())->toBe(1);
});
