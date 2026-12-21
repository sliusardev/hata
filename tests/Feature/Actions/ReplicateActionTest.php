<?php

use App\Models\User;
use Hata\Actions\ReplicateAction;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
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
